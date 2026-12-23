/**
 * Fits labels into their regions. The server gives every label the roomiest
 * place of its region; here the text gets a size that is readable on this
 * screen, breaks into two lines when that helps, and hides when there is no
 * room. The names stay in the hints and in the list.
 */
const SVG = 'http://www.w3.org/2000/svg';
/** Sizes on the screen in pixels, tried in turn. */
const SIZES = [13, 12, 11, 10, 9];
const LINE = 1.1;
/** The room is an oval this much flatter than wide, see tools/maps/place.mjs. */
const FLAT = 1.7;
/** A label may touch the border a little. */
const EASE = 1.03;

// Splits near the middle: "North Carolina" and "Baden-Württemberg".
const inTwo = (text) => {
    const breaks = Array.from(text.matchAll(/[\s-]/g), ({ index }) => index);
    if (breaks.length === 0) {
        return null;
    }
    const middle = text.length / 2;
    const at = breaks.reduce((best, index) =>
        Math.abs(index - middle) < Math.abs(best - middle) ? index : best
    );
    return [text.slice(0, at + 1).trim(), text.slice(at + 1)];
};

/**
 * @param {SVGSVGElement} drawing The map, --fluko-maps-px is already set.
 */
export function fitLabels(drawing) {
    const labels = drawing.querySelectorAll('[data-room]');
    if (labels.length === 0) {
        return;
    }
    const { width, height } = drawing.viewBox.baseVal;
    const box = drawing.getBoundingClientRect();
    const scale = Math.min(box.width / width, box.height / height);
    if (!scale) {
        return;
    }
    const pen = document.createElement('canvas').getContext('2d');
    const style = window.getComputedStyle(labels[0]);
    pen.font = `${style.fontWeight} 100px ${style.fontFamily}`;
    const widthOf = (text) => pen.measureText(text).width / 100;

    labels.forEach((label) => {
        // From the page, not from the server: a translation plugin changes the
        // text. Kept, because two lines lose the space between them.
        label.dataset.text ??= label.textContent;
        const { text } = label.dataset;
        const room = Number(label.dataset.room) * scale * EASE;
        const ways = [[text], inTwo(text)].filter(Boolean).map((lines) => ({
            lines,
            wide: Math.max(...lines.map(widthOf)) / 2,
            tall: (lines.length * LINE * FLAT) / 2,
        }));
        const fits = ({ wide, tall }, size) =>
            Math.hypot(wide * size, tall * size) <= room;
        let found = null;
        for (const size of SIZES) {
            const way = ways.find((one) => fits(one, size));
            if (way) {
                found = { size, ...way };
                break;
            }
        }
        label.style.display = found ? 'inline' : 'none';
        if (!found) {
            return;
        }
        label.style.fontSize = `${(found.size / scale).toFixed(2)}px`;
        const x = label.getAttribute('x');
        label.replaceChildren(
            ...found.lines.map((line, i) => {
                const part = document.createElementNS(SVG, 'tspan');
                part.setAttribute('x', x);
                part.setAttribute(
                    'dy',
                    `${i ? LINE : 0.35 - ((found.lines.length - 1) * LINE) / 2}em`
                );
                part.textContent = line;
                return part;
            })
        );
    });
}
