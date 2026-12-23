/**
 * Map editor. `settings` holds the whole map; every change goes through
 * change(), which redraws the page and asks the server for the colours and
 * the legend, the same ones the site will show.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { element } from './_dom.js';
import { startGroups } from './_groups.js';
import { startHint } from './_hint.js';
import { fitLabels } from './_labels.js';
import { startMarkers } from './_markers.js';
import { download, problemBox, showReport, startUpload } from './_upload.js';
import { parseLink, parseNumber, parseSheet, searchKey } from './_values.mjs';

const BLANK = {
    value: null,
    group: '',
    color: '',
    text: '',
    link: '',
    image: 0,
};
const PREVIEW_DELAY = 200;

export function startEditor(root) {
    const state = JSON.parse(root.dataset.state);
    const { settings, names } = state;
    const nameOf = new Map(names);
    const chosen = new Set();
    const find = (selector) => root.querySelector(selector);
    const findAll = (selector) => Array.from(root.querySelectorAll(selector));
    const shapes = new Map(
        findAll('[data-drawing] [data-region]').map((shape) => [
            shape.dataset.region,
            shape,
        ])
    );
    const savebar = find('[data-savebar]');
    const status = find('[data-status]');
    const errorBox = find('[data-error]');
    const fields = Object.fromEntries(
        findAll('[data-field]').map((field) => [field.dataset.field, field])
    );
    const problem = find('[data-field-problem]');
    // An empty map arrives as a list, keys would be lost on it.
    settings.regions = { ...settings.regions };

    let colors = state.colors;
    let edits = 0;
    let view = 'regions';
    let isDirty = false;
    let isSaving = false;
    let previewTimer = 0;
    let previewRequest = null;

    const post = async (path, body, signal) => {
        // Answers in the language of the person, not of the site. Without
        // pretty links the address already has a query.
        const mark = state.api.includes('?') ? '&' : '?';
        const url = `${state.api}${path}${mark}_locale=user`;
        const response = await window.fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': state.nonce,
            },
            body: JSON.stringify({ settings, ...body }),
            signal,
        });
        const data = await response.json().catch(() => null);

        if (!response.ok || !data) {
            const error = new Error(
                data?.message ||
                    __(
                        'The site did not answer. Check the connection and try again.',
                        'fluko-region-maps'
                    )
            );
            error.code = data?.code;
            throw error;
        }

        return data;
    };

    const showError = (text) => {
        errorBox.hidden = !text;
        errorBox.firstElementChild.textContent = text;
    };

    // ---- Drawing -----------------------------------------------------------

    const colorOf = (code) => colors[code] || settings.empty_color;

    const paint = () => {
        const drawing = find('[data-drawing]');
        drawing.setAttribute('stroke', settings.border_color);
        shapes.forEach((shape, code) => {
            shape.setAttribute('fill', colorOf(code));
            shape.classList.toggle('is-chosen', chosen.has(code));
        });
        findAll('[data-list] [data-code]').forEach((row) => {
            const { code } = row.dataset;
            row.querySelector('input').checked = chosen.has(code);
            row.querySelector('.fluko-maps-dot').style.background =
                colorOf(code);
        });
        markers.draw();
    };

    const paintLegend = (legend) => {
        find('[data-legend]').replaceChildren(
            ...legend.map(({ color, label, isMarkers }) => {
                const dot = element('span', {
                    className: `fluko-maps-dot${isMarkers ? ' fluko-maps-dot--round' : ''}`,
                });
                dot.style.background = color;
                return element('li', {}, dot, label);
            })
        );
    };

    const paintLabels = (labels) => {
        const drawing = find('[data-drawing]');
        find('[data-labels]').replaceChildren(
            ...labels.map(({ text, color, x, y, room }) => {
                const label = document.createElementNS(
                    'http://www.w3.org/2000/svg',
                    'text'
                );
                Object.assign(label.dataset, { text, room });
                label.setAttribute('x', x);
                label.setAttribute('y', y);
                label.setAttribute('fill', color);
                return label;
            })
        );
        fitLabels(drawing);
    };

    const preview = () => {
        window.clearTimeout(previewTimer);
        previewRequest?.abort();
        previewTimer = window.setTimeout(async () => {
            previewRequest = new AbortController();
            try {
                const look = await post('/preview', {}, previewRequest.signal);
                colors = look.colors;
                paint();
                paintLegend(look.legend);
                paintLabels(look.labels);
                showError('');
            } catch (error) {
                if (error.name !== 'AbortError') {
                    showError(error.message);
                }
            }
        }, PREVIEW_DELAY);
    };

    const setDirty = (value) => {
        isDirty = value;
        savebar.dataset.flukoState = value ? 'dirty' : 'clean';
        status.className = `fluko-status fluko-status--${value ? 'warning' : 'ok'}`;
        status.textContent = value
            ? __('There are unsaved changes', 'fluko-region-maps')
            : __('All changes saved', 'fluko-region-maps');
    };

    const changed = () => {
        edits += 1;
        setDirty(true);
        preview();
    };

    /**
     * Writes data to regions; null takes a region off the map.
     *
     * @param {string[]}    codes Regions to change.
     * @param {Object|null} patch Fields to write.
     */
    const change = (codes, patch) => {
        codes.forEach((code) => {
            if (patch === null) {
                delete settings.regions[code];
                delete colors[code];
            } else {
                const row = { ...BLANK, ...settings.regions[code], ...patch };
                settings.regions[code] = row;
                // The exact colour of a value comes from the server.
                colors[code] =
                    row.color ||
                    groups.colorOf(row.group) ||
                    colors[code] ||
                    settings.region_color;
            }
        });
        paint();
        changed();
    };

    const groups = startGroups({
        root,
        state,
        settings,
        changed,
        refresh: () => {
            Object.entries(settings.regions).forEach(([code, row]) => {
                colors[code] =
                    row.color || groups.colorOf(row.group) || colors[code];
            });
            paint();
        },
    });
    const markers = startMarkers({
        root,
        images: state.images,
        map: state.map,
        settings,
        changed,
        groups,
    });

    /**
     * Takes over what a file or a sheet gave.
     *
     * @param {Object} reading Answer of the server.
     */
    const accept = (reading) => {
        groups.reset(reading.groups);
        Object.assign(state.images, reading.images);
        if (reading.regions) {
            settings.regions = { ...reading.regions };
            colors = { ...reading.colors };
        }
        if (reading.markers) {
            settings.markers = reading.markers;
        }
        markers.reset();
        paint();
        changed();
    };

    // ---- Choosing regions ---------------------------------------------------

    /**
     * The value all chosen regions share, undefined when they differ.
     *
     * @param {string} key Field name.
     */
    const shared = (key) => {
        const values = new Set(
            Array.from(chosen, (code) => (settings.regions[code] || BLANK)[key])
        );
        return values.size === 1 ? values.values().next().value : undefined;
    };

    const setProblem = (field, text) => {
        field?.setAttribute('aria-invalid', text ? 'true' : 'false');
        problem.hidden = !text;
        problem.textContent = text;
    };

    const heading = (codes) => {
        if (codes.length === 0) {
            return __('No region chosen', 'fluko-region-maps');
        }
        return codes.length === 1
            ? nameOf.get(codes[0])
            : sprintf(
                  /* translators: %d: number of regions. */
                  _n(
                      '%d region chosen',
                      '%d regions chosen',
                      codes.length,
                      'fluko-region-maps'
                  ),
                  codes.length
              );
    };

    const fillForm = () => {
        const codes = Array.from(chosen);
        const shown = codes.filter((code) => settings.regions[code]).length;
        const isEmpty = codes.length === 0;
        find('[data-region-fields]').hidden = isEmpty;
        find('[data-region-actions]').hidden = shown === 0;
        find('[data-region-hint]').hidden = !isEmpty;
        find('[data-unselect]').hidden = isEmpty;
        find('[data-chosen]').textContent = heading(codes);
        ['value', 'text', 'link'].forEach((key) => {
            const value = shared(key);
            fields[key].value = value ?? '';
            fields[key].placeholder = key === 'link' ? 'https://' : '';
            if (value === undefined) {
                fields[key].placeholder = __('Different', 'fluko-region-maps');
            }
            setProblem(fields[key], '');
        });
        const color = shared('color');
        fields.show.checked = shown === codes.length;
        fields.show.indeterminate = shown > 0 && shown < codes.length;
        fields['own-color'].checked = Boolean(color);
        fields['own-color'].indeterminate = color === undefined;
        fields.color.hidden = color === '';
        fields.color.value = color || colorOf(codes[0]) || '#000000';
        hint.show(shared('image'));
        groups.picks(find('[data-region-group]'), shared('group'), (group) => {
            // The group brings its colour, an own one would hide it.
            change(
                Array.from(chosen),
                group ? { group, color: '' } : { group }
            );
            fillForm();
        });
    };

    const hint = startHint({
        box: find('[data-region-fields] [data-hint-box]'),
        images: state.images,
        pick: (patch) => change(Array.from(chosen), patch),
    });

    const choose = (code, isMany) => {
        const wasChosen = chosen.has(code);
        const wasOnly = wasChosen && chosen.size === 1;
        if (!isMany) {
            chosen.clear();
        }
        if (isMany ? wasChosen : wasOnly) {
            chosen.delete(code);
        } else {
            chosen.add(code);
            // On top of the neighbours, or they cover its outline.
            shapes.get(code).parentElement.append(shapes.get(code));
        }
        paint();
        fillForm();
    };

    const scrollTo = (code) => {
        const list = find('[data-list]');
        const row = list.querySelector(`[data-code="${code}"]`);
        if (row && !row.hidden) {
            list.scrollTop =
                row.offsetTop - (list.clientHeight - row.offsetHeight) / 2;
        }
    };

    find('[data-list]').append(
        ...names.map(([code, name]) =>
            element(
                'label',
                {
                    className: 'fluko-maps-editor__item',
                    data: { code, key: searchKey(name + code) },
                },
                element('input', {
                    type: 'checkbox',
                    className: 'fluko-check__input',
                    autocomplete: 'off',
                }),
                element('span', { className: 'fluko-maps-dot' }),
                element('span', {}, name)
            )
        )
    );

    find('[data-drawing]').addEventListener('click', (event) => {
        const code = event.target.closest('[data-region]')?.dataset.region;
        if (code && view !== 'markers') {
            choose(code, event.ctrlKey || event.metaKey || event.shiftKey);
            scrollTo(code);
        }
    });

    const tip = element('div', { className: 'fluko-maps-editor__hint' });
    tip.hidden = true;
    find('[data-drawing]').parentElement.append(tip);
    find('[data-drawing]').addEventListener('pointermove', (event) => {
        const code = event.target.closest('[data-region]')?.dataset.region;
        const text = nameOf.get(code) || markers.hintAt(event.target);
        tip.hidden = !text || event.pointerType === 'touch';
        if (text) {
            const box = tip.parentElement.getBoundingClientRect();
            tip.textContent = text;
            tip.style.left = `${Math.min(event.clientX - box.left + 14, box.width - tip.offsetWidth - 8)}px`;
            tip.style.top = `${event.clientY - box.top + 18}px`;
        }
    });
    find('[data-drawing]').addEventListener('pointerleave', () => {
        tip.hidden = true;
    });

    // The list is made of checkboxes, so it always adds to the choice.
    find('[data-list]').addEventListener('change', (event) => {
        choose(event.target.closest('[data-code]').dataset.code, true);
    });

    find('[data-find]').addEventListener('input', (event) => {
        const query = searchKey(event.target.value);
        let count = 0;
        findAll('[data-list] [data-code]').forEach((row) => {
            row.hidden = !row.dataset.key.includes(query);
            count += row.hidden ? 0 : 1;
        });
        find('[data-nothing]').hidden = count > 0;
    });

    find('[data-unselect]').addEventListener('click', () => {
        chosen.clear();
        paint();
        fillForm();
        find('[data-find]').focus();
    });

    // ---- Data of the chosen regions -----------------------------------------

    const numberProblem = () =>
        __('Enter a number, for example 12.5.', 'fluko-region-maps');
    const linkProblem = () =>
        __('A link starts with https:// or /.', 'fluko-region-maps');

    fields.show.addEventListener('change', () => {
        change(Array.from(chosen), fields.show.checked ? {} : null);
        fillForm();
    });
    fields.value.addEventListener('input', () => {
        const value = parseNumber(fields.value.value);
        setProblem(fields.value, value === undefined ? numberProblem() : '');
        if (value !== undefined) {
            change(Array.from(chosen), { value });
            fields.show.checked = true;
            fields.show.indeterminate = false;
        }
    });
    fields.text.addEventListener('input', () => {
        change(Array.from(chosen), { text: fields.text.value });
        fields.show.checked = true;
        fields.show.indeterminate = false;
    });
    // On leaving the field: a link is not a link until it is typed to the end.
    fields.link.addEventListener('change', () => {
        const link = parseLink(fields.link.value);
        setProblem(fields.link, link === undefined ? linkProblem() : '');
        if (link !== undefined) {
            change(Array.from(chosen), { link });
            fillForm();
        }
    });
    fields['own-color'].addEventListener('change', () => {
        const color = fields['own-color'].checked ? fields.color.value : '';
        change(Array.from(chosen), { color });
        fillForm();
    });
    fields.color.addEventListener('input', () => {
        change(Array.from(chosen), { color: fields.color.value });
        fields['own-color'].checked = true;
        fields['own-color'].indeterminate = false;
        fields.show.checked = true;
    });
    find('[data-clear]').addEventListener('click', () => {
        change(Array.from(chosen), null);
        fillForm();
        fields.show.focus();
    });

    // ---- Table ---------------------------------------------------------------

    const cell = (label, field, key, name) => {
        field.className = 'fluko-field fluko-field--sm';
        field.dataset.column = key;
        field.autocomplete = 'off';
        field.setAttribute('aria-label', `${name}: ${label}`);
        return element('td', { data: { label } }, field);
    };

    const fillTable = () => {
        const query = searchKey(find('[data-table-find]').value);
        const isFilled = find('[data-table-filled]').checked;
        const rows = names.filter(
            ([code, name]) =>
                searchKey(name + code).includes(query) &&
                (!isFilled || settings.regions[code])
        );
        const input = (value, props = {}) =>
            element('input', { type: 'text', value, ...props });

        const listed = (field) => {
            field.setAttribute('list', 'fluko-maps-group-names');
            return field;
        };

        find('[data-table]').replaceChildren(
            ...rows.map(([code, name]) => {
                const row = settings.regions[code] || BLANK;
                const box = element('input', {
                    type: 'checkbox',
                    className: 'fluko-check__input',
                    checked: Boolean(settings.regions[code]),
                    autocomplete: 'off',
                    data: { column: 'show' },
                });
                return element(
                    'tr',
                    { data: { code } },
                    element(
                        'td',
                        {},
                        element(
                            'label',
                            { className: 'fluko-check' },
                            box,
                            element('span', {}, name)
                        )
                    ),
                    cell(
                        __('Value', 'fluko-region-maps'),
                        input(row.value ?? '', { inputMode: 'decimal' }),
                        'value',
                        name
                    ),
                    cell(
                        __('Group', 'fluko-region-maps'),
                        listed(input(row.group, { maxLength: 80 })),
                        'group',
                        name
                    ),
                    cell(
                        __('Color', 'fluko-region-maps'),
                        input(row.color, {
                            maxLength: 7,
                            placeholder: '#',
                        }),
                        'color',
                        name
                    ),
                    cell(
                        __('Text of the hint', 'fluko-region-maps'),
                        element('textarea', {
                            value: row.text,
                            rows: 1,
                            maxLength: 600,
                        }),
                        'text',
                        name
                    ),
                    cell(
                        __('Link', 'fluko-region-maps'),
                        input(row.link, { inputMode: 'url' }),
                        'link',
                        name
                    )
                );
            })
        );
        if (rows.length === 0) {
            find('[data-table]').append(
                element(
                    'tr',
                    {},
                    element(
                        'td',
                        { colSpan: 6 },
                        __('Nothing to show here.', 'fluko-region-maps')
                    )
                )
            );
        }
    };

    const parseColor = (text) => {
        const color = text.trim() && `#${text.trim().replace(/^#/, '')}`;
        return /^(#([0-9a-f]{3}){1,2})?$/i.test(color) ? color : undefined;
    };

    find('[data-table]').addEventListener('change', (event) => {
        const field = event.target;
        const { code } = field.closest('[data-code]').dataset;
        const key = field.dataset.column;

        if (key === 'show') {
            change([code], field.checked ? {} : null);
            field
                .closest('tr')
                .querySelectorAll('input[type="text"], textarea')
                .forEach((input) => {
                    input.value = '';
                    input.removeAttribute('aria-invalid');
                });
            return;
        }

        const parse = {
            value: parseNumber,
            group: groups.ensure,
            color: parseColor,
            link: parseLink,
            text: (text) => text.trim(),
        }[key];
        const value = parse(field.value);
        field.setAttribute('aria-invalid', String(value === undefined));

        if (value !== undefined) {
            change([code], { [key]: value });
            field.value = value ?? '';
            field.closest('tr').querySelector('[data-column="show"]').checked =
                true;
        }
        field.title =
            value !== undefined
                ? ''
                : {
                      value: numberProblem(),
                      group: __(
                          'There are too many groups.',
                          'fluko-region-maps'
                      ),
                      color: __(
                          'A color looks like #ff8800.',
                          'fluko-region-maps'
                      ),
                      link: linkProblem(),
                  }[key];
    });
    find('[data-table-find]').addEventListener('input', fillTable);
    find('[data-table-filled]').addEventListener('change', fillTable);

    const saveFile = async (path, name) => {
        try {
            const { csv } = await post(path, {});
            download(csv, `${name}-${state.id}.csv`);
            showError('');
        } catch (error) {
            showError(error.message);
        }
    };
    find('[data-download]').addEventListener('click', () =>
        saveFile('/table/write', 'fluko-map')
    );
    find('[data-download-markers]').addEventListener('click', () =>
        saveFile('/markers/write', 'fluko-map-markers')
    );

    // ---- Upload ----------------------------------------------------------------

    startUpload(
        document.getElementById('fluko-maps-upload'),
        (body, signal) => post('/table/read', body, signal),
        (reading) => {
            accept(reading);
            fillForm();
            fillTable();
        }
    );
    startUpload(
        document.getElementById('fluko-maps-upload-markers'),
        (body, signal) => post('/markers/read', body, signal),
        accept
    );

    // ---- Google Sheets ------------------------------------------------------

    const sheetFields = findAll('[data-sheet]');
    const sheetReport = find('[data-sheets-report]');
    const sheetButton = find('[data-sheets-read]');

    sheetFields.forEach((field) => {
        // On leaving the field, as with any link.
        field.addEventListener('change', () => {
            const link = parseSheet(field.value);
            const note = find('[data-sheet-problem]');
            field.setAttribute('aria-invalid', String(link === undefined));
            note.hidden = link !== undefined;
            note.textContent =
                link === undefined
                    ? __(
                          'Paste the address of a Google sheet, it starts with https://docs.google.com/spreadsheets/.',
                          'fluko-region-maps'
                      )
                    : '';
            if (link !== undefined) {
                field.value = link;
                settings[field.dataset.sheet] = link;
                sheetReport.replaceChildren();
                changed();
            }
        });
    });
    sheetButton.addEventListener('click', async () => {
        sheetButton.disabled = true;
        sheetReport.textContent = __('Asking Google', 'fluko-region-maps');
        try {
            const reading = await post('/sheets/read', {});
            showReport(sheetReport, reading);
            if (reading.found > 0) {
                accept(reading);
                paintLabels(reading.labels);
                paintLegend(reading.legend);
            }
        } catch (error) {
            sheetReport.replaceChildren(problemBox(error.message));
        } finally {
            sheetButton.disabled = false;
        }
    });

    // ---- Appearance --------------------------------------------------------------

    findAll('[data-setting]').forEach((field) => {
        const key = field.dataset.setting;
        const read = () => {
            if (field.type === 'checkbox') {
                return field.checked;
            }
            if (key === 'equal_count') {
                return field.value === '1';
            }
            return ['steps', 'max_width'].includes(key)
                ? Number(field.value) || 0
                : field.value;
        };
        field.addEventListener(
            field.tagName === 'SELECT' ? 'change' : 'input',
            () => {
                settings[key] = read();
                paint();
                changed();
            }
        );
    });

    // ---- Views, saving -------------------------------------------------------------

    const showView = (name) => {
        view = name;
        findAll('[data-view]').forEach((part) => {
            part.hidden = !part.dataset.view.split(' ').includes(view);
        });
        markers.setActive(view === 'markers');
        if (view === 'table') {
            fillTable();
        } else {
            fillForm();
        }
    };

    findAll('input[name="view"]').forEach((radio) =>
        radio.addEventListener('change', () => showView(radio.value))
    );
    find('[data-title]').addEventListener('input', () => {
        edits += 1;
        setDirty(true);
    });

    const save = async (overwrite) => {
        if (isSaving) {
            return;
        }

        const title = find('[data-title]');

        if (title.value.trim() === '') {
            title.setAttribute('aria-invalid', 'true');
            title.focus();
            showError(__('Enter a name.', 'fluko-region-maps'));
            return;
        }
        title.removeAttribute('aria-invalid');

        const invalid = root.querySelector(
            '[aria-invalid="true"]:not([hidden] *)'
        );
        if (invalid) {
            invalid.focus();
            return;
        }

        const started = edits;
        isSaving = true;
        status.textContent = __('Saving', 'fluko-region-maps');
        try {
            const saved = await post(`/maps/${state.id}`, {
                title: title.value,
                version: state.version,
                overwrite,
            });
            state.version = saved.version;
            showError('');
            // Something typed while the request was on its way is not saved yet.
            setDirty(edits !== started);
        } catch (error) {
            setDirty(true);
            if (
                error.code === 'fluko_maps_conflict' &&
                // eslint-disable-next-line no-alert -- the other window's work is about to be lost.
                window.confirm(error.message)
            ) {
                isSaving = false;
                await save(true);
                return;
            }
            showError(error.message);
        } finally {
            isSaving = false;
        }
    };

    root.addEventListener('submit', (event) => {
        event.preventDefault();
        save(false);
    });
    window.addEventListener('beforeunload', (event) => {
        if (isDirty) {
            event.preventDefault();
        }
    });

    paint();
    paintLegend(state.legend);
    paintLabels(state.labels);
    showView('regions');
}
