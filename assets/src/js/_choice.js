/**
 * Search among the maps of a new map: there are more than a hundred.
 */
import { searchKey } from './_values.mjs';

/**
 * @param {HTMLElement} box Holds the search field and the tiles.
 */
export function startChoice(box) {
    const field = box.querySelector('[data-choice-search]');
    const nothing = box.querySelector('[data-choice-nothing]');
    const tiles = Array.from(box.querySelectorAll('.fluko-tile'), (tile) => ({
        tile,
        input: tile.querySelector('input'),
        key: searchKey(tile.textContent),
    }));
    const found = () => {
        const text = searchKey(field.value);
        return tiles.filter(
            ({ key, input }) => key.includes(text) || input.value === text
        );
    };

    field.addEventListener('input', () => {
        const list = found();
        tiles.forEach((item) => {
            item.tile.hidden = !list.includes(item);
        });
        nothing.hidden = list.length > 0;
    });
    field.addEventListener('keydown', (event) => {
        // Enter takes the first match instead of sending the form.
        if (event.key === 'Enter') {
            event.preventDefault();
            const [first] = found();
            if (first) {
                first.input.checked = true;
                first.input.focus();
            }
        }
    });
}
