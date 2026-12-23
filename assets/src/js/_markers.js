/**
 * Markers of the map in the editor: a list, a form and pins that can be
 * dragged. The place is kept as latitude and longitude, never as a point of
 * the drawing, so it survives any change of the outlines.
 */
import { __ } from '@wordpress/i18n';
import { element, trackPixel } from './_dom.js';
import { startHint } from './_hint.js';
import { startZoom } from './_zoom.js';
import { toPlace, toPoint } from './_geo.mjs';
import { parseLink, parsePlace, searchKey } from './_values.mjs';

const NEW = {
    title: '',
    text: '',
    link: '',
    color: '',
    group: '',
    image: 0,
    lat: null,
    lon: null,
};
const SVG = 'http://www.w3.org/2000/svg';
/** The same drawing as in templates/map.php. */
const PIN = 'M0 0C-1.6-5.4-9-9.6-9-16.6a9 9 0 1 1 18 0C9-9.6 1.6-5.4 0 0z';
/** A shorter movement is a shaky click, not a drag. */
const DRAG_FROM = 4;

const svg = (tag, attributes, ...children) => {
    const node = document.createElementNS(SVG, tag);
    Object.entries(attributes).forEach(([name, value]) =>
        node.setAttribute(name, value)
    );
    node.append(...children);
    return node;
};

export function startMarkers({ root, map, settings, changed, groups, images }) {
    const find = (selector) => root.querySelector(selector);
    const drawing = find('[data-drawing]');
    const layer = find('[data-markers]');
    const list = find('[data-marker-list]');
    const form = find('[data-marker-fields]');
    const problem = find('[data-marker-problem]');
    const fields = Object.fromEntries(
        Array.from(form.querySelectorAll('[data-marker]'), (field) => [
            field.dataset.marker,
            field,
        ])
    );
    let current = null;
    let isActive = false;

    const pointOf = ({ lat, lon }) =>
        lat === null || lon === null ? null : toPoint(map, lat, lon);
    const colorOf = ({ color, group }) =>
        color || groups.colorOf(group) || settings.marker_color;
    const nameOf = ({ title, text }) =>
        title || text || __('Without a name', 'fluko-region-maps');

    const pin = (marker, index) => {
        const [x, y] = pointOf(marker);
        const isDot = settings.marker_shape === 'dot';
        return svg(
            'g',
            {
                transform: `translate(${x} ${y})`,
                'data-index': index,
                class: marker === current ? 'is-current' : '',
            },
            svg(
                'g',
                {
                    class: 'fluko-maps-editor__pin',
                    fill: colorOf(marker),
                },
                ...(isDot
                    ? [
                          svg('circle', { r: 12, class: 'is-target' }),
                          svg('circle', { r: 6.5 }),
                      ]
                    : [
                          svg('circle', { cy: -14, r: 13, class: 'is-target' }),
                          svg('path', { d: PIN }),
                          svg('circle', {
                              cy: -16.6,
                              r: 3.2,
                              class: 'is-hole',
                          }),
                      ])
            )
        );
    };

    const draw = () => {
        const shown = settings.markers
            .map((marker, index) => ({ marker, index, point: pointOf(marker) }))
            .filter(({ point }) => point)
            .sort((a, b) =>
                a.marker === current || b.marker === current
                    ? (a.marker === current) - (b.marker === current)
                    : a.point[1] - b.point[1]
            );
        layer.replaceChildren(
            ...shown.map(({ marker, index }) => pin(marker, index))
        );
    };

    const noteOf = (marker) => {
        if (marker.lat === null) {
            return __('No place yet', 'fluko-region-maps');
        }
        return pointOf(marker)
            ? ''
            : __('Outside the map', 'fluko-region-maps');
    };

    const fillList = () => {
        const query = searchKey(find('[data-marker-find]').value);
        const rows = settings.markers
            .map((marker, index) => ({ marker, index }))
            .filter(({ marker }) =>
                searchKey(marker.title + marker.text).includes(query)
            );
        const dot = (marker) => {
            const node = element('span', {
                className: 'fluko-maps-dot fluko-maps-dot--round',
            });
            node.style.background = colorOf(marker);
            return node;
        };
        list.replaceChildren(
            ...rows.map(({ marker, index }) =>
                element(
                    'button',
                    {
                        type: 'button',
                        className: 'fluko-maps-editor__item',
                        data: { index },
                        aria: { pressed: String(marker === current) },
                    },
                    dot(marker),
                    element('span', {}, nameOf(marker)),
                    element(
                        'span',
                        { className: 'fluko-maps-editor__note' },
                        noteOf(marker)
                    )
                )
            )
        );
        find('[data-marker-filter]').hidden = settings.markers.length < 8;
        find('[data-marker-empty]').hidden = settings.markers.length > 0;
        find('[data-marker-nothing]').hidden =
            rows.length > 0 || settings.markers.length === 0;
        find('[data-marker-count]').textContent = settings.markers.length || '';
    };

    const setProblem = (field, text) => {
        field.setAttribute('aria-invalid', text ? 'true' : 'false');
        problem.hidden = !text;
        problem.textContent = text;
    };

    const fillForm = () => {
        find('[data-marker-form]').hidden = !current;
        if (!current) {
            return;
        }
        find('[data-marker-name]').textContent = nameOf(current);
        ['title', 'text', 'link'].forEach((key) => {
            fields[key].value = current[key];
        });
        fields.place.value =
            current.lat === null ? '' : `${current.lat}, ${current.lon}`;
        fields['own-color'].checked = Boolean(current.color);
        fields.color.hidden = !current.color;
        fields.color.value = colorOf(current);
        hint.show(current.image);
        groups.picks(find('[data-marker-group]'), current.group, (group) => {
            patch(group ? { group, color: '' } : { group });
            fillForm();
        });
        [fields.place, fields.link].forEach((field) => setProblem(field, ''));
        find('[data-marker-outside]').hidden =
            noteOf(current) !== __('Outside the map', 'fluko-region-maps');
    };

    const refresh = () => {
        draw();
        fillList();
        fillForm();
    };

    const select = (marker) => {
        current = marker;
        refresh();
        const row = list.querySelector('[aria-pressed="true"]');
        if (row) {
            list.scrollTop =
                row.offsetTop - (list.clientHeight - row.offsetHeight) / 2;
        }
    };

    const add = (place = {}) => {
        const marker = { ...NEW, ...place };
        settings.markers.push(marker);
        find('[data-marker-find]').value = '';
        select(marker);
        changed();
        fields.title.focus();
    };

    const patch = (data) => {
        Object.assign(current, data);
        draw();
        fillList();
        find('[data-marker-name]').textContent = nameOf(current);
        changed();
    };

    const hint = startHint({
        box: form.querySelector('[data-hint-box]'),
        images,
        pick: patch,
    });

    // ---- Map -----------------------------------------------------------------

    const placeAt = (event) => {
        const { x, y } = new window.DOMPoint(
            event.clientX,
            event.clientY
        ).matrixTransform(drawing.getScreenCTM().inverse());
        const place = toPlace(map, [x, y]);
        return place && { lat: place[0], lon: place[1] };
    };

    let drag = null;
    layer.addEventListener('pointerdown', (event) => {
        const node = event.target.closest('[data-index]');
        if (!isActive || !node || event.button !== 0) {
            return;
        }
        event.preventDefault();
        const marker = settings.markers[node.dataset.index];
        if (marker !== current) {
            select(marker);
        }
        drag = {
            marker,
            from: [event.clientX, event.clientY],
            isMoving: false,
        };
        // The layer stays while its pins are drawn again.
        layer.setPointerCapture(event.pointerId);
    });
    layer.addEventListener('pointermove', (event) => {
        if (!drag) {
            return;
        }
        const shift = Math.hypot(
            event.clientX - drag.from[0],
            event.clientY - drag.from[1]
        );
        drag.isMoving = drag.isMoving || shift >= DRAG_FROM;
        const place = drag.isMoving && placeAt(event);
        if (place) {
            Object.assign(drag.marker, place);
            draw();
            fields.place.value = `${place.lat}, ${place.lon}`;
        }
    });
    const drop = () => {
        const wasMoving = drag?.isMoving;
        drag = null;
        if (wasMoving) {
            refresh();
            changed();
        }
    };
    layer.addEventListener('pointerup', drop);
    layer.addEventListener('pointercancel', drop);

    drawing.addEventListener('click', (event) => {
        if (!isActive || event.target.closest('[data-markers]')) {
            return;
        }
        const place = placeAt(event);
        if (!place) {
            return;
        }
        if (current && current.lat === null) {
            patch(place);
            fillForm();
        } else {
            add(place);
        }
    });

    // ---- List and form ---------------------------------------------------------

    find('[data-marker-find]').addEventListener('input', fillList);
    find('[data-marker-add]').addEventListener('click', () => add());
    list.addEventListener('click', (event) => {
        const row = event.target.closest('[data-index]');
        if (row) {
            select(settings.markers[row.dataset.index]);
            list.querySelector('[aria-pressed="true"]')?.focus();
        }
    });

    ['title', 'text'].forEach((key) =>
        fields[key].addEventListener('input', () =>
            patch({ [key]: fields[key].value })
        )
    );
    fields.place.addEventListener('change', () => {
        const text = fields.place.value.trim();
        const place = parsePlace(text);
        if (text === '') {
            patch({ lat: null, lon: null });
            fillForm();
        } else if (place) {
            patch(place);
            fillForm();
        } else {
            setProblem(
                fields.place,
                __(
                    'Enter latitude and longitude, for example 50.4501, 30.5234.',
                    'fluko-region-maps'
                )
            );
        }
    });
    fields.link.addEventListener('change', () => {
        const link = parseLink(fields.link.value);
        if (link === undefined) {
            setProblem(
                fields.link,
                __('A link starts with https:// or /.', 'fluko-region-maps')
            );
            return;
        }
        patch({ link });
        fillForm();
    });
    fields['own-color'].addEventListener('change', () => {
        patch({
            color: fields['own-color'].checked ? colorOf(current) : '',
        });
        fillForm();
    });
    fields.color.addEventListener('input', () =>
        patch({ color: fields.color.value })
    );
    find('[data-marker-delete]').addEventListener('click', () => {
        const index = settings.markers.indexOf(current);
        settings.markers.splice(index, 1);
        select(null);
        changed();
        (
            list.children[Math.min(index, list.children.length - 1)] ||
            find('[data-marker-add]')
        ).focus();
    });

    const stage = find('[data-stage]');
    startZoom({
        drawing,
        stage,
        bar: stage.querySelector('[data-zoom-bar]'),
        onChange: trackPixel(drawing),
        // Pins are dragged themselves, a second click chooses or adds.
        isTaken: ({ type, target }) =>
            type === 'dblclick' ||
            (isActive && target.closest('[data-markers]')),
    });

    return {
        draw,
        /** After the markers were replaced from outside. */
        reset: () => select(null),
        setActive: (value) => {
            isActive = value;
            drawing.classList.toggle('is-placing', value);
            refresh();
        },
        hintAt: (target) => {
            const index = target.closest('[data-index]')?.dataset.index;
            return index === undefined ? '' : nameOf(settings.markers[index]);
        },
    };
}
