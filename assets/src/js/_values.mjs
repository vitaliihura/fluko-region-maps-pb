/**
 * Values typed by people and files they upload. No DOM here, so node tests
 * run this file as it is.
 */

/**
 * A number with either decimal sign and spaces between thousands.
 *
 * @param {string} text What was typed.
 * @return {number|null|undefined} Null for an empty field, undefined when it is no number.
 */
export function parseNumber(text) {
    const plain = text.replace(/[\s'\u00a0\u202f]/g, '').replace(',', '.');

    if (plain === '') {
        return null;
    }

    return /^[-+]?(\d+\.?\d*|\.\d+)$/.test(plain) ? Number(plain) : undefined;
}

/**
 * Latitude and longitude as people paste them: numbers, degrees with minutes
 * or a link from an online map. The server reads the same forms, see
 * src/Domain/Geo/Coordinates.php.
 *
 * @param {string} text What was typed.
 * @return {{lat: number, lon: number}|null} Null when it is no place.
 */
export function parsePlace(text) {
    const plain = text
        .replace(/\u2212/g, '-')
        .replace(/\u00a0/g, ' ')
        .trim();
    const number = (value) => Number((value || '0').replace(',', '.'));
    const pair = (lat, lon) =>
        Math.abs(lat) <= 90 && Math.abs(lon) <= 180
            ? {
                  lat: Math.round(lat * 1e6) / 1e6,
                  lon: Math.round(lon * 1e6) / 1e6,
              }
            : null;
    const simple =
        plain.match(/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/) ||
        plain.match(
            /^https?:\/\/.*?[@=/](-?\d+\.\d+)(?:,|%2C|\/)\s*(-?\d+\.\d+)/i
        ) ||
        plain.match(
            /^\(?\s*(-?\d{1,3}(?:[.,]\d+)?)\s*°?\s*(?:[;\s]|,(?=\s)|,(?=-?\d+\.))\s*(-?\d{1,3}(?:[.,]\d+)?)\s*°?\s*\)?$/u
        );

    if (simple) {
        return pair(number(simple[1]), number(simple[2]));
    }

    const part =
        "(\\d{1,3})\\s*°\\s*(?:(\\d{1,2})\\s*['\u2032\u2019]\\s*)?(?:(\\d{1,2}(?:[.,]\\d+)?)\\s*(?:\"|\u2033|\u201d|'')\\s*)?";
    const exact = plain.match(
        new RegExp(`^${part}([NS])[\\s,;]*${part}([EW])$`, 'iu')
    );

    if (!exact) {
        return null;
    }

    const degrees = (at, minus) =>
        (number(exact[at]) +
            number(exact[at + 1]) / 60 +
            number(exact[at + 2]) / 3600) *
        (exact[at + 3].toUpperCase() === minus ? -1 : 1);

    return pair(degrees(1, 'S'), degrees(5, 'W'));
}

/**
 * A link the server accepts. "example.com/a" gets its https://.
 *
 * @param {string} text What was typed.
 * @return {string|undefined} Undefined when it is no link.
 */
export function parseLink(text) {
    const link = text.trim();

    if (link === '') {
        return '';
    }

    const full =
        /^[\p{L}\d-]+(\.[\p{L}\d-]+)+([/?#:]|$)/u.test(link) &&
        !/^(mailto|tel):/i.test(link)
            ? `https://${link}`
            : link;

    return /^(https?:\/\/|mailto:|tel:|\/|#)[^\s<>"']*$/i.test(full)
        ? full
        : undefined;
}

/**
 * Text of a file from a spreadsheet: UTF-8, UTF-16 or the old Windows
 * encoding of the language of the site.
 *
 * @param {ArrayBuffer} buffer   Bytes of the file.
 * @param {string}      language Language code of the page.
 * @return {string} Text of the file.
 */
export function decodeFile(buffer, language) {
    const bytes = new Uint8Array(buffer);

    if (bytes[0] === 0xff && bytes[1] === 0xfe) {
        return new TextDecoder('utf-16le').decode(bytes);
    }

    if (bytes[0] === 0xfe && bytes[1] === 0xff) {
        return new TextDecoder('utf-16be').decode(bytes);
    }

    try {
        return new TextDecoder('utf-8', { fatal: true }).decode(bytes);
    } catch {
        const code = language.slice(0, 2).toLowerCase();
        const cyrillic = ['uk', 'ru', 'be', 'bg', 'sr', 'mk'].includes(code);
        const central = ['pl', 'cs', 'sk', 'hu', 'sl', 'hr', 'ro'].includes(
            code
        );
        const windows1250 = central ? 'windows-1250' : 'windows-1252';

        return new TextDecoder(cyrillic ? 'windows-1251' : windows1250).decode(
            bytes
        );
    }
}

/**
 * Letters and digits only, without case and accents, for search.
 *
 * @param {string} text Name or query.
 * @return {string} Comparable text.
 */
export function searchKey(text) {
    return text
        .toLowerCase()
        .normalize('NFD')
        .replace(/[^\p{L}\p{N}]/gu, '');
}

/**
 * A link to a Google sheet. The server reads it more closely.
 *
 * @param {string} text What was typed.
 * @return {string|undefined} Undefined when it is no such link.
 */
export const parseSheet = (text) => {
    const link = text.trim();
    return !link ||
        /^https:\/\/docs\.google\.com\/(a\/[^/\s]+\/)?spreadsheets\/(u\/\d+\/)?d\/(e\/)?[\w-]{20,}\S*$/.test(
            link
        )
        ? link
        : undefined;
};
