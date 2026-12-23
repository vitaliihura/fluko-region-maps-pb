/**
 * Admin screen: questions before actions that cannot be undone, copying a
 * shortcode and the map editor.
 */
import { __ } from '@wordpress/i18n';
import './manage.scss';
import { startChoice } from './js/_choice.js';
import { startEditor } from './js/_editor.js';
import { startOwn } from './js/_own.js';

document.addEventListener('click', (event) => {
    if (!(event.target instanceof window.Element)) {
        return;
    }

    const question = event.target.closest('[data-fluko-confirm]');

    if (
        question &&
        // eslint-disable-next-line no-alert -- a plain question before a map is lost.
        !window.confirm(question.dataset.flukoConfirm)
    ) {
        event.preventDefault();

        return;
    }

    const copy = event.target.closest('[data-fluko-copy]');

    if (copy && navigator.clipboard) {
        navigator.clipboard.writeText(copy.dataset.flukoCopy).then(() => {
            const text = copy.dataset.flukoLabel ?? copy.textContent;

            copy.dataset.flukoLabel = text;
            copy.textContent = __('Copied', 'fluko-region-maps');
            window.setTimeout(() => {
                copy.textContent = text;
            }, 1600);
        });
    }
});

document.querySelectorAll('[data-fluko-maps-editor]').forEach(startEditor);
document.querySelectorAll('[data-choice]').forEach(startChoice);
document.querySelectorAll('[data-own]').forEach(startOwn);
