/**
 * Simplifies outlines so that neighbours keep one common border: rings are cut
 * where borders meet, and every piece is simplified once for all its owners.
 * Points are whole numbers.
 */
const SPAN = 1048576;
const keyOf = ([x, y]) => (y + SPAN / 2) * SPAN + x + SPAN / 2;

// Points that stay, by Douglas and Peucker, without recursion.
function thin(points, tolerance) {
    const keep = new Uint8Array(points.length);
    keep[0] = keep[points.length - 1] = 1;
    const queue = [[0, points.length - 1]];
    while (queue.length) {
        const [from, to] = queue.pop();
        const [ax, ay] = points[from];
        const [dx, dy] = [points[to][0] - ax, points[to][1] - ay];
        const length = dx * dx + dy * dy;
        let farthest = tolerance * tolerance;
        let split = 0;
        for (let i = from + 1; i < to; i++) {
            const [x, y] = [points[i][0] - ax, points[i][1] - ay];
            const t = length
                ? Math.max(0, Math.min(1, (x * dx + y * dy) / length))
                : 0;
            const away = (x - t * dx) ** 2 + (y - t * dy) ** 2;
            if (away > farthest) {
                farthest = away;
                split = i;
            }
        }
        if (split) {
            keep[split] = 1;
            queue.push([from, split], [split, to]);
        }
    }
    return points.filter((_, i) => keep[i]);
}

// A piece gives the same points whichever neighbour asks for it.
function thinSame(points, tolerance) {
    const last = points.length - 1;
    let isTurned = false;
    for (let i = 0; i < last - i; i++) {
        const difference = keyOf(points[i]) - keyOf(points[last - i]);
        if (difference) {
            isTurned = difference > 0;
            break;
        }
    }
    return isTurned
        ? thin([...points].reverse(), tolerance).reverse()
        : thin(points, tolerance);
}

/**
 * Ring without its closing point and without points repeated in a row.
 *
 * @param {number[][]} ring Points of a ring.
 */
export function openRing(ring) {
    const points = ring.filter(
        ([x, y], i) => !i || x !== ring[i - 1][0] || y !== ring[i - 1][1]
    );
    while (
        points.length > 1 &&
        keyOf(points[0]) === keyOf(points[points.length - 1])
    ) {
        points.pop();
    }
    return points;
}

// Where the rings are cut: points whose neighbours differ between rings.
function findJunctions(rings) {
    const seen = new Map();
    const junctions = new Set();
    for (const ring of rings) {
        for (const [i, point] of ring.entries()) {
            const around = [
                keyOf(ring[(i || ring.length) - 1]),
                keyOf(ring[(i + 1) % ring.length]),
            ].sort((a, b) => a - b);
            const key = keyOf(point);
            const known = seen.get(key);
            if (!known) {
                seen.set(key, around);
            } else if (known[0] !== around[0] || known[1] !== around[1]) {
                junctions.add(key);
            }
        }
    }
    return junctions;
}

// A ring that meets nobody, or only one neighbour all along, is cut in two.
function cutsOfLoneRing(ring) {
    const keys = ring.map(keyOf);
    const first = keys.indexOf(keys.reduce((a, b) => (b < a ? b : a)));
    const [x, y] = ring[first];
    let far = first;
    let farthest = 0;
    for (const [i, point] of ring.entries()) {
        const away = (point[0] - x) ** 2 + (point[1] - y) ** 2;
        if (
            away > farthest ||
            (away === farthest && away && keys[i] < keys[far])
        ) {
            farthest = away;
            far = i;
        }
    }
    return [first, far].sort((a, b) => a - b);
}

/**
 * @param {number[][][]} rings     Open rings of all regions.
 * @param {number}       tolerance How far a border may move.
 * @return {number[][][]} Rings in the same order. A ring that would vanish stays as it was.
 */
export function simplify(rings, tolerance) {
    const junctions = findJunctions(rings);
    return rings.map((ring) => {
        if (ring.length < 4) {
            return ring;
        }
        const found = [];
        ring.forEach((point, i) => {
            if (junctions.has(keyOf(point))) {
                found.push(i);
            }
        });
        const cuts = found.length ? found : cutsOfLoneRing(ring);
        const out = [];
        for (const [n, from] of cuts.entries()) {
            const to = cuts[n + 1] ?? cuts[0] + ring.length;
            const piece = [];
            for (let i = from; i <= to; i++) {
                piece.push(ring[i % ring.length]);
            }
            out.push(...thinSame(piece, tolerance).slice(0, -1));
        }
        return out.length < 3 ? ring : out;
    });
}
