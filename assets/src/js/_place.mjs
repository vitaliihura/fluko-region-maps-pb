/**
 * Two helpers for outlines: a lookup from longitude and latitude to a point of
 * the drawing, and the roomiest place of a region for its label.
 */

// A label is wider than tall, so height is worth this much more than width.
const FLAT = 1.7;

const nodesOf = ([west, south, east, north], columns, rows) => {
    const nodes = [];
    for (let r = 0; r <= rows; r++) {
        for (let c = 0; c <= columns; c++) {
            nodes.push([
                west + ((east - west) * c) / columns,
                south + ((north - south) * r) / rows,
            ]);
        }
    }
    return nodes;
};

/**
 * Positions of evenly spaced longitudes and latitudes; the plugin reads what
 * lies between them. Grows in the direction that needs it until the middle of
 * every cell is exact enough.
 *
 * @param {number[]}                      box       West, south, east, north in degrees.
 * @param {(list: number[][]) => Promise} toDrawing Takes a list of [lon, lat], gives tenths.
 * @param {(point: number[]) => boolean}  isInside  Whether a point of the drawing can be seen.
 * @param {number}                        tolerance Largest shift of a marker, in tenths.
 */
export async function lookup(box, toDrawing, isInside, tolerance) {
    const attempt = async (columns, rows) => {
        const nodes = await toDrawing(nodesOf(box, columns, rows));
        const halfX = (box[2] - box[0]) / columns / 2;
        const halfY = (box[3] - box[1]) / rows / 2;
        const middles = await toDrawing(
            nodesOf(
                [
                    box[0] + halfX,
                    box[1] + halfY,
                    box[2] - halfX,
                    box[3] - halfY,
                ],
                columns - 1,
                rows - 1
            )
        );
        const shifts = middles.map((real, i) => {
            const at = i + Math.floor(i / columns);
            const corners = [at, at + 1, at + columns + 1, at + columns + 2];
            const guess = [0, 1].map(
                (axis) =>
                    corners.reduce((sum, n) => sum + nodes[n][axis], 0) / 4
            );
            return isInside(real)
                ? Math.hypot(real[0] - guess[0], real[1] - guess[1])
                : 0;
        });
        return { columns, rows, nodes, worst: Math.max(...shifts) };
    };
    const more = (count) => Math.ceil(count * 1.5);
    let best = await attempt(2, 2);
    while (best.worst > tolerance) {
        if (best.nodes.length > 5000) {
            throw new Error(`the lookup of ${box} is not exact enough`);
        }
        const { columns, rows } = best;
        const [wider, taller] = [
            await attempt(more(columns), rows),
            await attempt(columns, more(rows)),
        ];
        best = wider.worst < taller.worst ? wider : taller;
    }
    return {
        b: box.map((value) => Math.round(value * 1000) / 1000),
        c: best.columns,
        r: best.rows,
        p: best.nodes.flat().map(Math.round),
    };
}

const distance = (x, y, ring) => {
    let nearest = Infinity;
    let isIn = false;
    for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
        const [ax, ay] = ring[j];
        const [bx, by] = ring[i];
        if (ay > y !== by > y && x < ((bx - ax) * (y - ay)) / (by - ay) + ax) {
            isIn = !isIn;
        }
        const [dx, dy] = [bx - ax, by - ay];
        const t =
            dx || dy
                ? Math.max(
                      0,
                      Math.min(
                          1,
                          ((x - ax) * dx + (y - ay) * dy) / (dx * dx + dy * dy)
                      )
                  )
                : 0;
        nearest = Math.min(
            nearest,
            Math.hypot(x - ax - t * dx, y - ay - t * dy)
        );
    }
    return [nearest, isIn];
};

/**
 * Middle of the widest oval that fits a polygon, and half of its width.
 *
 * @param {Array} rings Outline and holes of one polygon, in tenths.
 */
export function roomiest(rings) {
    const flat = rings.map((ring) => ring.map(([x, y]) => [x, y * FLAT]));
    const room = (x, y) => {
        const found = flat.map((ring) => distance(x, y, ring));
        const isIn = found.reduce((odd, [, inside]) => odd !== inside, false);
        return (isIn ? 1 : -1) * Math.min(...found.map(([near]) => near));
    };
    const xs = flat[0].map(([x]) => x);
    const ys = flat[0].map(([, y]) => y);
    let [west, east] = [Math.min(...xs), Math.max(...xs)];
    let [top, bottom] = [Math.min(...ys), Math.max(...ys)];
    let best = [-Infinity, 0, 0];
    for (let round = 0; round < 6; round++) {
        const steps = round ? 6 : 24;
        const [dx, dy] = [(east - west) / steps, (bottom - top) / steps];
        for (let i = 0; i <= steps; i++) {
            for (let j = 0; j <= steps; j++) {
                const [x, y] = [west + i * dx, top + j * dy];
                const size = room(x, y);
                if (size > best[0]) {
                    best = [size, x, y];
                }
            }
        }
        [west, east] = [best[1] - dx, best[1] + dx];
        [top, bottom] = [best[2] - dy, best[2] + dy];
    }
    const tenth = (value) => Math.round(value) / 10;
    return [tenth(best[1]), tenth(best[2] / FLAT), Math.max(0, tenth(best[0]))];
}
