/**
 * Dialog of own outlines: reads a GeoJSON file, shows the map it gives and
 * saves it. The next page has the new outlines chosen.
 */
import { __, sprintf } from '@wordpress/i18n';
import { element } from './_dom.js';
import { buildOutlines, readOutlines } from './_outlines.mjs';
import { problemBox, showReport } from './_upload.js';

const SVG = 'http://www.w3.org/2000/svg';
const FILE_LIMIT = 60;

const textOf = (code) =>
    ({
        json: __('This is not a GeoJSON file.', 'fluko-region-maps'),
        topojson: __(
            'This is a TopoJSON file. Convert it to GeoJSON first.',
            'fluko-region-maps'
        ),
        shapes: __(
            'The file has no regions: polygons are needed, not points or lines.',
            'fluko-region-maps'
        ),
        projected: __(
            'The file uses other coordinates. Export it again with longitude and latitude (WGS 84, EPSG:4326).',
            'fluko-region-maps'
        ),
        many: __(
            'The file has more than 1000 regions. Leave only the part you need.',
            'fluko-region-maps'
        ),
        large: __(
            'The outlines are too detailed for a page. Simplify them or leave fewer regions.',
            'fluko-region-maps'
        ),
    })[code] ?? __('The file could not be read.', 'fluko-region-maps');

const drawingOf = (map) => {
    const svg = document.createElementNS(SVG, 'svg');
    svg.setAttribute('viewBox', `0 0 ${map.w} ${map.h}`);
    svg.setAttribute('stroke-width', String(map.w / 500));
    svg.setAttribute('aria-hidden', 'true');
    for (const { d } of Object.values(map.regions)) {
        const path = document.createElementNS(SVG, 'path');
        path.setAttribute('d', d);
        svg.append(path);
    }
    return svg;
};

/**
 * @param {HTMLDialogElement} dialog The dialog.
 */
export function startOwn(dialog) {
    const find = (name) => dialog.querySelector(`[data-own-${name}]`);
    const [file, fields, title, name, code] = [
        'file',
        'fields',
        'title',
        'name',
        'code',
    ].map(find);
    const [report, preview, save] = ['report', 'preview', 'save'].map(find);
    const near = find('near');
    const nearBox = near.closest('label');
    let reading = null;
    let map = null;
    // Which file or choice of fields is the latest: older answers are dropped.
    let turn = 0;

    const clear = () => {
        map = null;
        save.disabled = true;
        preview.hidden = true;
        preview.replaceChildren();
    };
    const fail = (error) =>
        report.replaceChildren(problemBox(textOf(error.code)));
    // Lets the browser paint the text before a long calculation.
    const say = (text) => {
        report.replaceChildren(element('p', {}, text));
        return new Promise((resolve) => window.setTimeout(resolve, 30));
    };

    const show = async () => {
        const mine = ++turn;
        clear();
        await say(__('Drawing the map', 'fluko-region-maps'));
        try {
            const built = await buildOutlines(reading, {
                name: name.value,
                code: code.value,
                near: near.checked,
            });
            if (mine !== turn) {
                return;
            }
            map = built.map;
            nearBox.hidden = built.remote === 0;
        } catch (error) {
            if (mine === turn) {
                fail(error);
            }
            return;
        }
        const names = Object.entries(map.regions).map(
            ([id, { n }]) => `${n.en} (${id})`
        );
        showReport(report, {
            facts: [
                {
                    label: __('Regions', 'fluko-region-maps'),
                    value: String(names.length),
                },
                {
                    label: __('For example', 'fluko-region-maps'),
                    value: names.slice(0, 3).join(', '),
                },
            ],
            problems: reading.skipped
                ? [
                      sprintf(
                          /* translators: %d: number of objects in a file. */
                          __(
                              'Objects without an area, left out: %d',
                              'fluko-region-maps'
                          ),
                          reading.skipped
                      ),
                  ]
                : [],
            found: names.length,
        });
        preview.replaceChildren(drawingOf(map));
        preview.hidden = false;
        save.disabled = false;
    };

    const fill = (select, chosen, empty) => {
        select.replaceChildren(
            new window.Option(empty, ''),
            ...reading.fields.map(
                (field) =>
                    new window.Option(
                        `${field.name}: ${field.sample.slice(0, 40)}`,
                        field.name
                    )
            )
        );
        select.value = chosen;
    };

    file.addEventListener('change', async () => {
        const mine = ++turn;
        clear();
        fields.hidden = true;
        report.replaceChildren();
        const [chosen] = file.files;
        if (!chosen) {
            return;
        }
        if (chosen.size > FILE_LIMIT * 1024 * 1024) {
            report.replaceChildren(
                problemBox(
                    sprintf(
                        /* translators: %d: number of megabytes. */
                        __(
                            'The file is larger than %d MB. Simplify it first.',
                            'fluko-region-maps'
                        ),
                        FILE_LIMIT
                    )
                )
            );
            return;
        }
        await say(__('Reading the file', 'fluko-region-maps'));
        try {
            const text = await chosen.text();
            if (mine !== turn) {
                return;
            }
            reading = readOutlines(text);
        } catch (error) {
            fail(error);
            return;
        }
        near.checked = false;
        nearBox.hidden = true;
        title.value = chosen.name.replace(/\.(geo)?json$/i, '');
        fill(name, reading.name, __('No names', 'fluko-region-maps'));
        fill(code, reading.code, __('Number them', 'fluko-region-maps'));
        fields.hidden = false;
        await show();
    });
    name.addEventListener('change', show);
    code.addEventListener('change', show);
    near.addEventListener('change', show);

    // The address of the next page, or an error with words for people.
    const send = async () => {
        const mark = dialog.dataset.api.includes('?') ? '&' : '?';
        const response = await window
            .fetch(`${dialog.dataset.api}${mark}_locale=user`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': dialog.dataset.nonce,
                },
                body: JSON.stringify({ title: title.value, outlines: map }),
            })
            .catch(() => null);
        const data = await response?.json().catch(() => null);

        if (!response?.ok || !data) {
            throw new Error(
                data?.message ||
                    __(
                        'The site did not answer. Check the connection and try again.',
                        'fluko-region-maps'
                    )
            );
        }

        return `${dialog.dataset.next}&choice=${data.map}`;
    };

    save.addEventListener('click', async () => {
        if (title.value.trim() === '') {
            title.focus();
            return;
        }
        save.disabled = true;
        report.querySelector('[data-own-error]')?.remove();
        try {
            window.location.assign(await send());
        } catch (error) {
            const box = problemBox(error.message);
            box.dataset.ownError = '';
            report.append(box);
            save.disabled = false;
        }
    });

    dialog.addEventListener('close', () => {
        turn++;
        file.value = '';
        fields.hidden = true;
        report.replaceChildren();
        clear();
    });
}
