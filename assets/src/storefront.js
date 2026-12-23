/**
 * Hints of the map. Without this script the map stays complete: the browser
 * shows its own hints, links work, the list is below.
 */
import './storefront.scss';
import { trackPixel } from './js/_dom.js';
import { startFilters } from './js/_filters.js';
import { fitLabels } from './js/_labels.js';
import { startZoom } from './js/_zoom.js';

const GAP = 12;
const PART = '.fluko-maps-map__region, .fluko-maps-map__marker';

const ready = new WeakSet();

const setUp = (map) => {
    if (ready.has(map)) {
        return;
    }
    ready.add(map);
    const hint = document.createElement('div');
    hint.className = 'fluko-maps-map__hint';
    hint.hidden = true;
    // Screen readers already have the same text as the name of the region.
    hint.setAttribute('aria-hidden', 'true');
    map.append(hint);
    map.querySelectorAll('svg title').forEach((title) => title.remove());

    const regionOf = (event) => event.target.closest(PART);
    const cards = map.querySelector('[data-fluko-maps-cards]');
    let shown = null;
    let isOpen = false;

    const close = () => {
        const hadFocus = hint.contains(hint.ownerDocument.activeElement);
        const region = shown;
        isOpen = false;
        shown = null;
        hint.hidden = true;
        hint.classList.remove('is-open');
        hint.setAttribute('aria-hidden', 'true');
        hint.removeAttribute('role');
        hint.removeAttribute('aria-label');
        if (hadFocus) {
            region?.focus();
        }
    };
    const hide = () => {
        if (!isOpen) {
            close();
        }
    };
    const fill = (region) => {
        const { hint: key } = region.dataset;
        const card = key && cards?.querySelector(`[data-card="${key}"]`);
        if (card) {
            hint.replaceChildren(...card.cloneNode(true).childNodes);
        } else {
            hint.textContent = region.getAttribute('aria-label');
        }
        shown = region;
    };
    const place = (x, y) => {
        hint.hidden = false;
        const box = map.getBoundingClientRect();
        const left = Math.min(x - box.left + GAP, box.width - hint.offsetWidth);
        const above = y - box.top - hint.offsetHeight - GAP;
        hint.style.left = `${Math.max(0, left)}px`;
        hint.style.top = `${above < 0 ? y - box.top + GAP * 2 : above}px`;
    };
    const show = (region, x, y) => {
        if (region !== shown) {
            fill(region);
        }
        place(x, y);
    };
    // A card with a picture or links stays until it is closed.
    const open = (region, x, y) => {
        close();
        fill(region);
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'fluko-maps-map__close';
        button.setAttribute('aria-label', cards.dataset.flukoMapsCards);
        button.addEventListener('click', close);
        hint.prepend(button);
        hint.classList.add('is-open');
        hint.removeAttribute('aria-hidden');
        hint.setAttribute('role', 'dialog');
        hint.setAttribute('aria-label', region.getAttribute('aria-label'));
        isOpen = true;
        place(x, y);
    };
    const opens = (region) => region?.getAttribute('role') === 'button';
    const follow = (event) => {
        if (isOpen) {
            return;
        }
        const region = regionOf(event);
        if (region) {
            show(region, event.clientX, event.clientY);
        } else {
            hide();
        }
    };

    const drawing = map.querySelector('svg');
    const measure = trackPixel(drawing);
    const bar = map.querySelector('[data-zoom-bar]');
    const zoom =
        bar &&
        startZoom({
            drawing,
            stage: bar.parentElement,
            bar,
            onChange: (isSettled) => {
                close();
                measure(isSettled);
            },
        });
    // The font of the theme may arrive later than this script.
    document.fonts?.ready.then(() => fitLabels(drawing));

    startFilters(map, close);

    let pointer = '';
    let opened = null;

    map.addEventListener('pointermove', (event) => {
        if (event.pointerType !== 'touch') {
            follow(event);
        }
    });
    map.addEventListener('pointerleave', (event) => {
        if (event.pointerType !== 'touch') {
            hide();
        }
    });
    map.addEventListener('pointerdown', (event) => {
        pointer = event.pointerType;
    });
    // A finger covers the region, so the first tap only tells what it is and
    // the second one follows the link.
    map.addEventListener('click', (event) => {
        if (hint.contains(event.target)) {
            return;
        }
        const region = regionOf(event);
        if (isOpen) {
            const wasShown = shown;
            close();
            if (region === wasShown) {
                return;
            }
        }
        if (opens(region)) {
            pointer = '';
            open(region, event.clientX, event.clientY);
            return;
        }
        if (pointer !== 'touch') {
            return;
        }
        pointer = '';
        if (region && region !== opened) {
            event.preventDefault();
        }
        opened = region;
        follow(event);
    });
    map.addEventListener('focusin', (event) => {
        const region = regionOf(event);
        if (!isOpen && region?.matches(':focus-visible')) {
            zoom?.reveal(region);
            const box = region.getBoundingClientRect();
            show(region, box.left + box.width / 2, box.top + box.height / 2);
        }
    });
    map.addEventListener('focusout', (event) => {
        // Tab past the last link of a card leaves it.
        if (isOpen && hint.contains(event.target)) {
            if (event.relatedTarget && !hint.contains(event.relatedTarget)) {
                close();
            }
            return;
        }
        hide();
    });
    map.addEventListener('keydown', (event) => {
        const region = regionOf(event);
        if (opens(region) && ['Enter', ' '].includes(event.key)) {
            event.preventDefault();
            const box = region.getBoundingClientRect();
            open(region, box.left + box.width / 2, box.top + box.height / 2);
            hint.querySelector('button').focus();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            close();
        }
    });
    document.addEventListener('pointerdown', (event) => {
        if (!map.contains(event.target)) {
            opened = null;
            close();
        }
    });
};

// The editor of Elementor draws a widget again after every change.
window.addEventListener('elementor/frontend/init', () => {
    window.elementorFrontend.hooks.addAction(
        'frontend/element_ready/fluko-maps-map.default',
        (scope) => scope[0].querySelectorAll('[data-fluko-maps]').forEach(setUp)
    );
});

// The visual editor of TranslatePress stops with an error at a link of an SVG,
// it expects every address to be a string. Nobody follows links there.
if (window.location.search.includes('trp-edit-translation=')) {
    document
        .querySelectorAll('[data-fluko-maps] svg a')
        .forEach((link) => link.removeAttribute('href'));
}

document.querySelectorAll('[data-fluko-maps]').forEach(setUp);
