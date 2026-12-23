/**
 * Dialog that reads a table: a file or pasted cells, a report of what the
 * table would change, and only then the button that applies it.
 */
import { element } from './_dom.js';
import { decodeFile } from './_values.mjs';

const CHECK_DELAY = 400;

const message = (kind, ...children) =>
    element(
        'div',
        {
            className: `fluko-admin__message fluko-admin__message--${kind}`,
        },
        ...children
    );

/**
 * An error the size of a paragraph.
 *
 * @param {string} text What went wrong.
 */
export const problemBox = (text) => message('error', element('p', {}, text));

export const showReport = (report, { facts, problems, found }) => {
    report.replaceChildren(
        element(
            'dl',
            { className: 'fluko-facts' },
            ...facts.flatMap(({ label, value }) => [
                element('dt', {}, label),
                element('dd', {}, value),
            ])
        )
    );
    if (problems.length > 0) {
        report.append(
            message(
                found ? 'warning' : 'error',
                element(
                    'ul',
                    { className: 'fluko-maps-problems', tabIndex: 0 },
                    ...problems.map((text) => element('li', {}, text))
                )
            )
        );
    }
};

/**
 * @param {HTMLDialogElement}         dialog  The dialog.
 * @param {(body: Object) => Promise} read    Asks the server what the table holds.
 * @param {(reading: Object) => void} onApply Takes the answer of the server.
 */
export function startUpload(dialog, read, onApply) {
    const find = (selector) => dialog.querySelector(selector);
    const file = find('[data-file]');
    const paste = find('[data-paste]');
    const replace = find('[data-replace]');
    const apply = find('[data-apply]');
    const report = find('[data-report]');
    let reading = null;
    let timer = 0;
    let request = null;

    const check = () => {
        window.clearTimeout(timer);
        request?.abort();
        reading = null;
        apply.disabled = true;

        if (paste.value.trim() === '') {
            report.replaceChildren();
            return;
        }

        timer = window.setTimeout(async () => {
            request = new AbortController();
            try {
                reading = await read(
                    { csv: paste.value, replace: replace.checked },
                    request.signal
                );
                showReport(report, reading);
                apply.disabled = reading.found === 0;
            } catch (error) {
                if (error.name !== 'AbortError') {
                    report.replaceChildren(problemBox(error.message));
                }
            }
        }, CHECK_DELAY);
    };

    // The file goes into the same field, so its text can be seen and fixed.
    file.addEventListener('change', async () => {
        if (file.files[0]) {
            paste.value = decodeFile(
                await file.files[0].arrayBuffer(),
                document.documentElement.lang
            );
            check();
        }
    });
    paste.addEventListener('input', check);
    replace.addEventListener('change', check);
    dialog.addEventListener('close', () => {
        file.value = '';
        paste.value = '';
        replace.checked = replace.defaultChecked;
        check();
    });
    apply.addEventListener('click', () => {
        if (reading) {
            onApply(reading);
            dialog.close();
        }
    });
}

/**
 * Saves text as a file. The mark makes spreadsheets read it as UTF-8.
 *
 * @param {string} csv  Content.
 * @param {string} name File name.
 */
export function download(csv, name) {
    const url = URL.createObjectURL(
        new Blob(['\ufeff', csv], { type: 'text/csv;charset=utf-8' })
    );
    element('a', { href: url, download: name }).click();
    window.setTimeout(() => URL.revokeObjectURL(url), 10000);
}
