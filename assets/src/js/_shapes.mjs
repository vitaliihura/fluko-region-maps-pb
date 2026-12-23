/**
 * Outlines as SVG paths. The build of the bundled maps and the upload of own
 * outlines draw with the same code.
 */
import { roomiest } from './_place.mjs';

export const polygonsOf = (geometry) =>
    geometry.type === 'MultiPolygon'
        ? geometry.coordinates
        : [geometry.coordinates];
export const ringsOf = (geometry) => polygonsOf(geometry).flat();
export const signedArea = (ring) =>
    ring.reduce((sum, [x, y], i) => {
        const [px, py] = ring.at(i - 1);
        return sum + px * y - x * py;
    }, 0) / 2;
export const boundsOf = (list) => {
    const box = [Infinity, Infinity, -Infinity, -Infinity];
    for (const { geometry } of list) {
        for (const [x, y] of ringsOf(geometry).flat()) {
            box[0] = Math.min(box[0], x);
            box[1] = Math.min(box[1], y);
            box[2] = Math.max(box[2], x);
            box[3] = Math.max(box[3], y);
        }
    }
    return box;
};

// Tenths of a unit as the shortest number an SVG path accepts.
const short = (tenths) => String(tenths / 10).replace(/^(-?)0\./, '$1.');

const steps = (points) => {
    let out = '';
    for (const value of points.flat()) {
        const text = short(value);
        out += out && !text.startsWith('-') ? ` ${text}` : text;
    }
    return out;
};

/**
 * One region as an SVG path, its anchor and whether it is tiny.
 *
 * @param {Object}                        geometry GeoJSON polygon or multipolygon.
 * @param {(point: number[]) => number[]} place    Gives tenths of a unit for a point of it.
 * @param {number}                        smallest Parts of a smaller area are dropped.
 * @param {number}                        tiny     Smaller regions are drawn with a marker.
 */
export function draw(geometry, place, smallest, tiny) {
    let path = '';
    let main = null;
    const rings = ringsOf(geometry)
        .map((ring) => ring.map(place))
        .sort((a, b) => Math.abs(signedArea(b)) - Math.abs(signedArea(a)));
    for (const [i, ring] of rings.entries()) {
        // Specks are dropped, but every region keeps its largest part.
        if (i && Math.abs(signedArea(ring)) < smallest * 100) {
            continue;
        }
        const points = ring
            .map(([x, y]) => [Math.round(x), Math.round(y)])
            .filter(
                ([x, y], n, list) =>
                    !n || x !== list[n - 1][0] || y !== list[n - 1][1]
            );
        if (points.length > 1 && String(points[0]) === String(points.at(-1))) {
            points.pop();
        }
        if (points.length < 3) {
            continue;
        }
        main ??= points;
        const moves = points
            .slice(1)
            .map(([x, y], n) => [x - points[n][0], y - points[n][1]]);
        path += `M${short(points[0][0])} ${short(points[0][1])}l${steps(moves)}z`;
    }
    if (!main) {
        // Vatican City rounds down to nothing: a dot stands in for it.
        const [x, y] = rings[0][0].map(Math.round);
        main = [
            [x - 2, y],
            [x + 2, y],
        ];
        path = `M${short(x - 2)} ${short(y)}l.2-.2 .2.2-.2.2z`;
    }
    const xs = main.map(([x]) => x / 10);
    const ys = main.map(([, y]) => y / 10);
    const box = [
        Math.min(...xs),
        Math.min(...ys),
        Math.max(...xs),
        Math.max(...ys),
    ];
    const region = {
        d: path,
        c: [
            Math.round((box[0] + box[2]) * 5) / 10,
            Math.round((box[1] + box[3]) * 5) / 10,
        ],
    };
    const [largest] = polygonsOf(geometry)
        .map((polygon) => polygon.map((ring) => ring.map(place)))
        .sort(
            (a, b) => Math.abs(signedArea(b[0])) - Math.abs(signedArea(a[0]))
        );
    region.l = roomiest(largest);
    if (Math.max(box[2] - box[0], box[3] - box[1]) < tiny) {
        region.s = 1;
    }
    return region;
}

/**
 * Maps projected metres into a box; the result is in tenths of a unit.
 *
 * @param {number[]} bounds West, south, east, north in metres.
 * @param {number[]} box    Left, top, width and height on the drawing.
 */
export function placer(bounds, [x, y, width, height]) {
    const scale = Math.min(
        width / (bounds[2] - bounds[0]),
        height / (bounds[3] - bounds[1])
    );
    const left = x + (width - (bounds[2] - bounds[0]) * scale) / 2;
    const top = y + (height - (bounds[3] - bounds[1]) * scale) / 2;
    return ([px, py]) => [
        ((px - bounds[0]) * scale + left) * 10,
        ((bounds[3] - py) * scale + top) * 10,
    ];
}
