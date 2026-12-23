/**
 * Groups: a name with a colour that regions and markers share. They make the
 * legend and, for markers, the filter on the site.
 */
import { __, sprintf } from '@wordpress/i18n';
import { element } from './_dom.js';

const NAME_LIMIT = 80;

export function startGroups({ root, state, settings, changed, refresh }) {
    const box = root.querySelector('[data-groups]');
    const addButton = root.querySelector('[data-group-add]');
    const options = root.querySelector('[data-group-names]');
    const sameName = (a, b) => a.toLowerCase() === b.toLowerCase();
    const find = (name) =>
        settings.groups.find((group) => sameName(group.name, name));
    const members = () => [
        ...Object.values(settings.regions),
        ...settings.markers,
    ];

    const nextColor = () =>
        state.palette.find((color) =>
            settings.groups.every((group) => group.color !== color)
        ) || state.palette[settings.groups.length % state.palette.length];

    const isFull = () => settings.groups.length >= state.groupLimit;

    /**
     * The group with this name, a new one when there is none yet.
     *
     * @param {string} text What was typed.
     * @return {string|undefined} Its name, undefined when there is no room.
     */
    const ensure = (text) => {
        const name = text.trim().replace(/\s+/g, ' ').slice(0, NAME_LIMIT);
        if (!name || find(name)) {
            return name && find(name).name;
        }
        if (isFull()) {
            return undefined;
        }
        settings.groups.push({ name, color: nextColor() });
        draw();
        return name;
    };

    const rename = (group, field) => {
        const name = field.value.trim().replace(/\s+/g, ' ');
        const other = find(name);
        if (!name || (other && other !== group)) {
            field.value = group.name;
            return;
        }
        members().forEach((row) => {
            if (row.group === group.name) {
                row.group = name;
            }
        });
        group.name = name;
        field.value = name;
        draw();
        changed();
    };

    const remove = (group) => {
        const index = settings.groups.indexOf(group);
        settings.groups.splice(index, 1);
        members().forEach((row) => {
            if (row.group === group.name) {
                row.group = '';
            }
        });
        draw();
        refresh();
        changed();
        (box.children[index]?.querySelector('input') || addButton).focus();
    };

    const rowOf = (group) => {
        const color = element('input', {
            type: 'color',
            className: 'fluko-field fluko-maps-color',
            value: group.color,
            ariaLabel: sprintf(
                /* translators: %s: name of a group. */
                __('Color of the group: %s', 'fluko-region-maps'),
                group.name
            ),
        });
        const name = element('input', {
            type: 'text',
            className: 'fluko-field',
            value: group.name,
            maxLength: NAME_LIMIT,
            autocomplete: 'off',
            ariaLabel: __('Name of the group', 'fluko-region-maps'),
        });
        const button = element(
            'button',
            {
                type: 'button',
                className: 'fluko-btn fluko-btn--line fluko-btn--sm',
                ariaLabel: sprintf(
                    /* translators: %s: name of a group. */
                    __('Delete the group: %s', 'fluko-region-maps'),
                    group.name
                ),
            },
            __('Delete', 'fluko-region-maps')
        );
        color.addEventListener('input', () => {
            group.color = color.value;
            refresh();
            changed();
        });
        name.addEventListener('change', () => rename(group, name));
        button.addEventListener('click', () => remove(group));
        return element(
            'div',
            { className: 'fluko-maps-editor__group' },
            color,
            name,
            button
        );
    };

    const draw = () => {
        box.replaceChildren(...settings.groups.map(rowOf));
        addButton.disabled = isFull();
        options.replaceChildren(
            ...settings.groups.map(({ name }) =>
                element('option', { value: name })
            )
        );
    };

    addButton.addEventListener('click', () => {
        let number = settings.groups.length + 1;
        /* translators: %d: number of a new group. */
        const title = __('Group %d', 'fluko-region-maps');
        while (find(sprintf(title, number))) {
            number += 1;
        }
        ensure(sprintf(title, number));
        changed();
        box.lastElementChild.querySelector('input[type="text"]').select();
    });

    /**
     * Buttons that put something into a group.
     *
     * @param {HTMLElement}            place   Where they go.
     * @param {string|undefined}       current Name of the group it is in, undefined when several regions differ.
     * @param {(name: string) => void} pick    Gets the name, empty for no group.
     */
    const picks = (place, current, pick) => {
        const buttons = [
            { name: '', label: __('None', 'fluko-region-maps') },
            ...settings.groups.map((group) => ({
                ...group,
                label: group.name,
            })),
        ].map(({ name, label, color }) => {
            const dot = element('span', { className: 'fluko-maps-dot' });
            dot.style.background = color || 'none';
            const button = element(
                'button',
                {
                    type: 'button',
                    className: 'fluko-maps-editor__pick',
                    aria: { pressed: String(name === current) },
                },
                dot,
                label
            );
            button.addEventListener('click', () => {
                const index = buttons.indexOf(button);
                pick(name);
                // The buttons were drawn again.
                place.children[index]?.focus();
            });
            return button;
        });
        place.parentElement.classList.toggle(
            'is-empty',
            settings.groups.length === 0
        );
        place.replaceChildren(...(settings.groups.length ? buttons : []));
    };

    draw();

    return {
        ensure,
        picks,
        colorOf: (name) => (name && find(name)?.color) || '',
        reset: (groups) => {
            settings.groups = groups;
            draw();
        },
    };
}
