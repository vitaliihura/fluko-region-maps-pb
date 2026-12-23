// Longitudes and latitudes to the drawing and back. The lookup comes with the
// map file; src/Domain/Geo/Geography.php reads it the same way on the site.
const isIn = ([x, y], [left, top, width, height]) =>
    x >= left && x <= left + width && y >= top && y <= top + height;

const shows = (map, point, lookup) =>
    lookup.i
        ? isIn(point, lookup.i)
        : isIn(point, [0, 0, map.w, map.h]) &&
          !map.g.some(({ i }) => i && isIn(point, i));

const mix = (from, to, part) => from + (to - from) * part;

// The point inside one cell, `across` and `up` run from 0 to 1.
const inCell = ({ p, c }, column, row, across, up) => {
    const low = 2 * (row * (c + 1) + column);
    const high = low + 2 * (c + 1);
    return [0, 1].map(
        (n) =>
            mix(
                mix(p[low + n], p[low + 2 + n], across),
                mix(p[high + n], p[high + 2 + n], across),
                up
            ) / 10
    );
};

/**
 * Point of the drawing, null when the map does not show the place.
 *
 * @param {Object} map Width, height and lookups of the map.
 * @param {number} lat Latitude.
 * @param {number} lon Longitude.
 */
export function toPoint(map, lat, lon) {
    for (const lookup of map.g) {
        const [west, south, east, north] = lookup.b;
        const turned = lon < west ? lon + 360 : lon;
        const x = ((turned - west) / (east - west)) * lookup.c;
        const y = ((lat - south) / (north - south)) * lookup.r;
        if (x >= 0 && x <= lookup.c && y >= 0 && y <= lookup.r) {
            const column = Math.min(Math.floor(x), lookup.c - 1);
            const row = Math.min(Math.floor(y), lookup.r - 1);
            const point = inCell(lookup, column, row, x - column, y - row).map(
                (value) => Math.round(value * 10) / 10
            );
            return shows(map, point, lookup) ? point : null;
        }
    }
    return null;
}

// Where a point lies in a cell; null when it lies in another one.
const findInCell = (lookup, column, row, [x, y]) => {
    let [across, up] = [0.5, 0.5];
    const at = (a, u) => inCell(lookup, column, row, a, u);
    for (let i = 0; i < 6; i++) {
        const [px, py] = at(across, up);
        const [ax, ay] = [
            at(1, up)[0] - at(0, up)[0],
            at(1, up)[1] - at(0, up)[1],
        ];
        const [ux, uy] = [
            at(across, 1)[0] - at(across, 0)[0],
            at(across, 1)[1] - at(across, 0)[1],
        ];
        const size = ax * uy - ay * ux;
        if (!size) {
            return null;
        }
        across += ((x - px) * uy - (y - py) * ux) / size;
        up += ((y - py) * ax - (x - px) * ay) / size;
    }
    const edge = 1e-6;
    return Math.min(across, up) >= -edge && Math.max(across, up) <= 1 + edge
        ? [across, up]
        : null;
};

/**
 * Latitude and longitude of a point of the drawing, null outside the map.
 *
 * @param {Object}   map   Width, height and lookups of the map.
 * @param {number[]} point x and y.
 */
export function toPlace(map, point) {
    for (const lookup of map.g) {
        if (!shows(map, point, lookup)) {
            continue;
        }
        const [west, south, east, north] = lookup.b;
        for (let row = 0; row < lookup.r; row++) {
            for (let column = 0; column < lookup.c; column++) {
                const found = findInCell(lookup, column, row, point);
                if (found) {
                    const lon =
                        west + ((east - west) * (column + found[0])) / lookup.c;
                    const lat =
                        south + ((north - south) * (row + found[1])) / lookup.r;
                    // Four decimals are about ten metres.
                    return [lat, lon > 180 ? lon - 360 : lon].map(
                        (value) => Math.round(value * 10000) / 10000
                    );
                }
            }
        }
    }
    return null;
}
