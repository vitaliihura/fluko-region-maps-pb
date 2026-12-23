/**
 * Narrows the map down: buttons leave markers of one group, the fields above
 * long lists find an item by any part of its text. Both need this script, so
 * the page keeps them hidden until it runs.
 */
import { searchKey } from './_values.mjs';

/**
 * @param {HTMLElement} map    The whole map.
 * @param {() => void}  onPick Runs when another group is chosen.
 */
export function startFilters(map, onPick) {
    let group = null;
    const isInGroup = (node) =>
        group === null || !('group' in node.dataset)
            ? true
            : node.dataset.group === group;

    const lists = Array.from(
        map.querySelectorAll('.fluko-maps-map__details'),
        (box) => {
            const field = box.querySelector('.fluko-maps-map__find');
            const nothing = box.querySelector('.fluko-maps-map__nothing');
            const items = Array.from(box.querySelectorAll('li'), (item) => ({
                item,
                key: searchKey(item.textContent),
            }));
            const apply = () => {
                const query = field ? searchKey(field.value) : '';
                let shown = 0;
                items.forEach(({ item, key }) => {
                    item.hidden = !isInGroup(item) || !key.includes(query);
                    shown += item.hidden ? 0 : 1;
                });
                if (nothing) {
                    nothing.hidden = shown > 0;
                }
            };
            if (field) {
                field.hidden = false;
                field.addEventListener('input', apply);
            }
            return apply;
        }
    );

    const startButtons = (bar) => {
        bar.hidden = false;
        // The buttons name these colours already.
        const legend = map.querySelector('.fluko-maps-map__legend');
        legend
            ?.querySelectorAll('[data-markers]')
            .forEach((item) => item.remove());
        if (legend?.children.length === 0) {
            legend.remove();
        }
        bar.addEventListener('click', (event) => {
            const button = event.target.closest('button');
            if (!button) {
                return;
            }
            group = button.dataset.group ?? null;
            bar.querySelectorAll('button').forEach((one) =>
                one.setAttribute('aria-pressed', String(one === button))
            );
            map.querySelectorAll('.fluko-maps-map__marker').forEach(
                (marker) => {
                    marker.style.display = isInGroup(marker) ? '' : 'none';
                }
            );
            lists.forEach((apply) => apply());
            onPick();
        });
    };

    const bar = map.querySelector('[data-fluko-maps-filter]');
    if (bar) {
        startButtons(bar);
    }
}
