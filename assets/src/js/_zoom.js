/**
 * Brings the map closer: buttons, two fingers, a double click and the wheel
 * with Ctrl. Only the part of the drawing in view changes, so pins, labels
 * and borders keep their size on the screen. The page scrolls as usual while
 * the whole map is in view.
 */
const MOST = 12;
const STEP = 1.8;
/** A pointer that moves less than this many pixels clicks. */
const DRAG_FROM = 5;

const clamp = (value, low, high) => Math.min(Math.max(value, low), high);

/**
 * @param {Object}                       parts
 * @param {SVGSVGElement}                parts.drawing  The map.
 * @param {HTMLElement}                  parts.stage    Its box, gets the class is-zoomed.
 * @param {HTMLElement}                  parts.bar      Buttons with data-zoom: in, out, all.
 * @param {(isSettled: boolean) => void} parts.onChange Runs after every step, gets true when the map settled.
 * @param {(event: Event) => boolean}    parts.isTaken  Tells whether a pointerdown belongs to something else.
 */
export function startZoom({
    drawing,
    stage,
    bar,
    onChange,
    isTaken = () => false,
}) {
    const { width, height } = drawing.viewBox.baseVal;
    const lines = Array.from(
        drawing.querySelectorAll('[stroke-width]'),
        (node) => ({
            node,
            width: Number(node.getAttribute('stroke-width')),
        })
    ).filter(({ node }) => !node.closest('.fluko-maps-map__pin'));
    const buttons = Object.fromEntries(
        Array.from(bar.querySelectorAll('[data-zoom]'), (button) => [
            button.dataset.zoom,
            button,
        ])
    );
    const pointers = new Map();
    let zoom = 1;
    let left = 0;
    let top = 0;
    let timer = 0;
    let drag = null;
    let wasDragged = false;

    const draw = () => {
        left = clamp(left, 0, width - width / zoom);
        top = clamp(top, 0, height - height / zoom);
        drawing.setAttribute(
            'viewBox',
            [left, top, width / zoom, height / zoom]
                .map((value) => Number(value.toFixed(3)))
                .join(' ')
        );
        drawing.style.setProperty('--fluko-maps-zoom', zoom.toFixed(3));
        lines.forEach((line) =>
            line.node.setAttribute('stroke-width', line.width / zoom)
        );
        stage.classList.toggle('is-zoomed', zoom > 1);
        // A button that is about to go must not take the focus with it.
        if (zoom === 1 && bar.contains(bar.ownerDocument.activeElement)) {
            buttons.in.focus();
        }
        buttons.out.hidden = zoom === 1;
        buttons.all.hidden = zoom === 1;
        buttons.in.disabled = zoom >= MOST;
        onChange(false);
        window.clearTimeout(timer);
        timer = window.setTimeout(() => onChange(true), 120);
    };

    const pointAt = (x, y) =>
        new window.DOMPoint(x, y).matrixTransform(
            drawing.getScreenCTM().inverse()
        );

    // The place under the pointer stays under it.
    const zoomTo = (value, x, y) => {
        const next = clamp(value, 1, MOST);
        const at = pointAt(x, y);
        left = at.x - ((at.x - left) * zoom) / next;
        top = at.y - ((at.y - top) * zoom) / next;
        zoom = next < 1.02 ? 1 : next;
        draw();
    };
    const fromCenter = (value) => {
        const box = drawing.getBoundingClientRect();
        zoomTo(value, box.left + box.width / 2, box.top + box.height / 2);
    };

    buttons.in.addEventListener('click', () => fromCenter(zoom * STEP));
    buttons.out.addEventListener('click', () => fromCenter(zoom / STEP));
    buttons.all.addEventListener('click', () => fromCenter(1));
    bar.hidden = false;

    drawing.addEventListener(
        'wheel',
        (event) => {
            // Ctrl is also what a touchpad sends with two fingers.
            if (event.ctrlKey || event.metaKey) {
                event.preventDefault();
                const shift = clamp(event.deltaY, -60, 60);
                zoomTo(
                    zoom * Math.exp(-shift / 120),
                    event.clientX,
                    event.clientY
                );
            }
        },
        { passive: false }
    );
    drawing.addEventListener('dblclick', (event) => {
        if (!isTaken(event)) {
            event.preventDefault();
            zoomTo(zoom * STEP, event.clientX, event.clientY);
        }
    });

    const spread = () => {
        const [a, b] = Array.from(pointers.values());
        return {
            gap: Math.hypot(a.x - b.x, a.y - b.y),
            x: (a.x + b.x) / 2,
            y: (a.y + b.y) / 2,
        };
    };
    const panTo = (x, y) => {
        const scale = drawing.getScreenCTM().a;
        left -= (x - drag.x) / scale;
        top -= (y - drag.y) / scale;
        drag.x = x;
        drag.y = y;
    };
    const begin = () => {
        if (pointers.size === 2) {
            const { gap, x, y } = spread();
            drag = { x, y, gap, zoom, isMoving: true };
        } else {
            const [point] = pointers.values();
            drag = point && { ...point, from: { ...point }, isMoving: false };
        }
    };

    drawing.addEventListener('pointerdown', (event) => {
        wasDragged = false;
        if (event.button !== 0 || isTaken(event)) {
            return;
        }
        pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
        begin();
    });
    drawing.addEventListener('pointermove', (event) => {
        if (!pointers.has(event.pointerId) || !drag) {
            return;
        }
        pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
        if (pointers.size === 2) {
            const { gap, x, y } = spread();
            wasDragged = true;
            panTo(x, y);
            if (drag.gap > 0) {
                zoomTo((drag.zoom * gap) / drag.gap, x, y);
            }
            return;
        }
        if (zoom === 1) {
            return;
        }
        const { clientX: x, clientY: y } = event;
        if (
            !drag.isMoving &&
            Math.hypot(x - drag.from.x, y - drag.from.y) >= DRAG_FROM
        ) {
            drag.isMoving = true;
            wasDragged = true;
            // Capturing earlier would take the click away from the region. A
            // finger is captured by the browser itself.
            if (event.pointerType !== 'touch') {
                drawing.setPointerCapture(event.pointerId);
            }
            stage.classList.add('is-dragged');
        }
        if (drag.isMoving) {
            panTo(x, y);
            draw();
        }
    });
    const end = (event) => {
        if (pointers.delete(event.pointerId)) {
            stage.classList.remove('is-dragged');
            begin();
        }
    };
    window.addEventListener('pointerup', end);
    window.addEventListener('pointercancel', end);
    // The end of a drag is not a click on what happens to be there.
    drawing.addEventListener(
        'click',
        (event) => {
            if (wasDragged) {
                event.preventDefault();
                event.stopPropagation();
                wasDragged = false;
            }
        },
        true
    );
    drawing.addEventListener('dragstart', (event) => event.preventDefault());

    return {
        /**
         * Moves a part of the map into view, for the keyboard.
         *
         * @param {Element} node Region or marker.
         */
        reveal: (node) => {
            if (zoom === 1) {
                return;
            }
            const box = node.getBoundingClientRect();
            const view = stage.getBoundingClientRect();
            const isIn =
                box.left >= view.left &&
                box.right <= view.right &&
                box.top >= view.top &&
                box.bottom <= view.bottom;
            if (!isIn) {
                const at = pointAt(
                    box.left + box.width / 2,
                    box.top + box.height / 2
                );
                left = at.x - width / zoom / 2;
                top = at.y - height / zoom / 2;
                draw();
            }
        },
    };
}
