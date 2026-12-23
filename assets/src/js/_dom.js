/**
 * Small helpers shared by the map and its editor.
 */
import { fitLabels } from './_labels.js';

export const element = (tag, props = {}, ...children) => {
    const node = document.createElement(tag);
    const { data = {}, aria = {}, ...rest } = props;
    Object.assign(node, rest);
    Object.assign(node.dataset, data);
    Object.entries(aria).forEach(([name, value]) =>
        node.setAttribute(`aria-${name}`, value)
    );
    node.append(...children);
    return node;
};

/**
 * Keeps --fluko-maps-px of a drawing equal to one pixel of the screen, so
 * pins do not grow and shrink with the map, and fits the labels again.
 *
 * @param {SVGSVGElement} drawing The map.
 * @return {(isSettled: boolean) => void} Does the same after a zoom. The labels take a while and wait for its end: pass true then.
 */
export function trackPixel(drawing) {
    const measure = (isSettled = true) => {
        const { width, height } = drawing.viewBox.baseVal;
        const box = drawing.getBoundingClientRect();
        const scale = Math.min(box.width / width, box.height / height);
        // A phone gets slightly smaller pins, or they cover the map.
        const size = box.width < 480 ? 0.8 : 1;
        if (scale > 0) {
            drawing.style.setProperty(
                '--fluko-maps-px',
                (size / scale).toFixed(3)
            );
            if (isSettled) {
                fitLabels(drawing);
            }
        }
    };
    new window.ResizeObserver(() => measure()).observe(drawing);
    measure();
    return measure;
}
