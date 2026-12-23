/**
 * The text of a hint with its buttons and its picture, the same for regions
 * and markers.
 */
import { __ } from '@wordpress/i18n';

const MARKS = { bold: ['**', '**'], italic: ['*', '*'] };

const wrap = (field, before, after, selected) => {
    const { selectionStart: from, selectionEnd: to, value } = field;
    const text = value.slice(from, to) || selected;
    field.setRangeText(before + text + after, from, to);
    field.focus();
    const start = from + before.length;
    field.setSelectionRange(start, start + text.length);
};

/**
 * @param {Object}                           parts
 * @param {HTMLElement}                      parts.box    The whole field.
 * @param {Object<number, string>}           parts.images Small pictures by number, shared by all fields.
 * @param {(patch: {image: number}) => void} parts.pick   Gets the chosen picture, 0 for none.
 */
export function startHint({ box, images, pick }) {
    const text = box.querySelector('textarea');
    const picture = box.querySelector('[data-picture]');
    const choose = box.querySelector('[data-picture-choose]');
    const remove = box.querySelector('[data-picture-remove]');
    let frame = null;

    const show = (id) => {
        const url = images[id] || '';
        picture.hidden = !url;
        picture.src = url;
        remove.hidden = !id;
        choose.textContent = id
            ? __('Replace', 'fluko-region-maps')
            : __('Add a picture', 'fluko-region-maps');
    };

    box.addEventListener('click', (event) => {
        const mark = event.target.closest('[data-mark]')?.dataset.mark;
        if (!mark) {
            return;
        }
        if (mark === 'link') {
            const address = 'https://';
            wrap(text, '[', `](${address})`, __('link', 'fluko-region-maps'));
            // The address is what to type next.
            const end = text.selectionEnd + 2;
            text.setSelectionRange(end, end + address.length);
        } else {
            wrap(text, ...MARKS[mark], __('text', 'fluko-region-maps'));
        }
        ['input', 'change'].forEach((type) =>
            text.dispatchEvent(new window.Event(type, { bubbles: true }))
        );
    });

    choose.addEventListener('click', () => {
        if (!frame) {
            frame = window.wp.media({
                title: __('Picture of the hint', 'fluko-region-maps'),
                library: { type: 'image' },
                button: { text: __('Choose', 'fluko-region-maps') },
                multiple: false,
            });
            frame.on('select', () => {
                const { id, url, sizes } = frame
                    .state()
                    .get('selection')
                    .first()
                    .toJSON();
                images[id] = sizes?.thumbnail?.url || url;
                pick({ image: id });
                show(id);
            });
        }
        frame.open();
    });
    remove.addEventListener('click', () => {
        pick({ image: 0 });
        show(0);
        choose.focus();
    });

    return { show };
}
