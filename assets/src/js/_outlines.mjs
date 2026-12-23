/**
 * Own outlines: a GeoJSON file becomes a map of the same kind as the bundled
 * ones. All of it happens in the browser, so a file of tens of megabytes
 * never travels; the server gets the finished map and checks it again, see
 * src/Domain/Geo/OutlineData.php. No DOM here, node tests run this file.
 */
import { lookup } from './_place.mjs';
import { boundsOf, draw, placer } from './_shapes.mjs';
import { openRing, simplify } from './_topology.mjs';

export const REGION_LIMIT = 1000;
export const SIZE_LIMIT = 500000;

const NAME_LIMIT = 120;
const MARGIN = 4;
const LONGER = 1000;
const SHORTER = 300;
const RADIANS = Math.PI / 180;

/** What is wrong with a file, the dialog turns `code` into words. */
export class OutlineProblem extends Error {
    constructor(code) {
        super(code);
        this.code = code;
    }
}

const polygonsOf = (geometry) => {
    switch (geometry?.type) {
        case 'Polygon':
            return [geometry.coordinates];
        case 'MultiPolygon':
            return geometry.coordinates;
        case 'GeometryCollection':
            return (geometry.geometries ?? []).flatMap(polygonsOf);
        default:
            return [];
    }
};

const isRing = (ring) =>
    Array.isArray(ring) &&
    ring.length > 3 &&
    ring.every(
        (point) => Number.isFinite(point?.[0]) && Number.isFinite(point?.[1])
    );

const textOf = (value) =>
    ['string', 'number'].includes(typeof value)
        ? String(value).replace(/\s+/g, ' ').trim()
        : '';

const NAMES = [
    /^name[_:]?en$/i,
    /^(name|title|label)$/i,
    /name|naam|nom|nazw|title|label|denom/i,
];
const CODES = [
    /iso.*(2|sub)/i,
    /^(iso|code|hasc|nuts|ags|insee|fips|geoid)/i,
    /code|kod|_id$|^id$/i,
];

// The first property that fits the earliest pattern.
const guess = (fields, patterns) => {
    for (const pattern of patterns) {
        const found = fields.find(({ name }) => pattern.test(name));
        if (found) {
            return found.name;
        }
    }
    return '';
};

// Properties with a value for most regions, and how many values differ.
function fieldsOf(shapes) {
    const fields = new Map();
    for (const { properties } of shapes) {
        for (const [name, value] of Object.entries(properties)) {
            const text = textOf(value);
            if (text) {
                fields.set(name, (fields.get(name) ?? new Set()).add(text));
            }
        }
    }
    return [...fields].map(([name, values]) => ({
        name,
        sample: values.values().next().value,
        count: values.size,
    }));
}

/**
 * @param {string} text Content of a GeoJSON file.
 * @return {{shapes: Array, fields: Array, name: string, code: string, skipped: number}} Polygons with their properties, and the properties that look like the name and the code.
 */
export function readOutlines(text) {
    let data;
    try {
        data = JSON.parse(text.replace(/^\uFEFF/, ''));
    } catch {
        throw new OutlineProblem('json');
    }
    if (data?.type === 'Topology') {
        throw new OutlineProblem('topojson');
    }
    const features = Array.isArray(data?.features)
        ? data.features
        : [data?.type === 'Feature' ? data : { geometry: data }];
    const shapes = [];
    for (const feature of features) {
        const polygons = polygonsOf(feature?.geometry)
            .filter((polygon) => isRing(polygon?.[0]))
            .map((polygon) => polygon.filter(isRing));
        if (polygons.length) {
            shapes.push({ properties: feature.properties ?? {}, polygons });
        }
    }
    if (!shapes.length) {
        throw new OutlineProblem('shapes');
    }
    for (const { polygons } of shapes) {
        for (const [x, y] of polygons.flat(2)) {
            if (Math.abs(y) > 90 || Math.abs(x) > 360) {
                throw new OutlineProblem('projected');
            }
        }
    }
    const fields = fieldsOf(shapes);
    const named = fields.filter(({ count }) => count > 1 || !shapes[1]);
    const name = guess(named, NAMES) || (named[0]?.name ?? '');
    return {
        shapes,
        fields,
        name,
        code: guess(
            // A code differs from region to region.
            fields.filter(
                (field) => field.name !== name && field.count >= shapes.length
            ),
            CODES
        ),
        skipped: features.length - shapes.length,
    };
}

// A code the plugin accepts, empty when the text gives none.
const plainCode = (text) => {
    const code = text
        .toUpperCase()
        .replace(/[^A-Z0-9]+/g, '-')
        .replace(/^-|-$/g, '');
    const full = /^[A-Z]/.test(code) && code.length > 1 ? code : `R-${code}`;
    return code && full.length <= 12 ? full : '';
};

// Shapes with one code, or with one name when there is no code, are one region.
function regionsOf({ shapes }, { name, code }) {
    const found = new Map();
    for (const [i, { properties, polygons }] of shapes.entries()) {
        const title = textOf(properties[name]).slice(0, NAME_LIMIT);
        const id = textOf(properties[code]);
        const key = id || title || `#${i}`;
        const region = found.get(key) ?? { id, title, polygons: [] };
        region.title ||= title;
        region.polygons.push(...polygons);
        found.set(key, region);
    }
    const list = [...found.values()];
    if (list.length > REGION_LIMIT) {
        throw new OutlineProblem('many');
    }
    const taken = new Set();
    let number = 0;
    for (const region of list) {
        region.code = plainCode(region.id);
        while (!region.code || taken.has(region.code)) {
            region.code = `R-${++number}`;
        }
        taken.add(region.code);
        region.title ||= region.code;
    }
    return list;
}

// A country on both sides of the 180th meridian is moved to one side: its
// widest empty stretch has to be outside the map.
function joinSides(regions) {
    const spans = regions
        .flatMap(({ polygons }) => polygons)
        .map(([outer]) => {
            const [west, , east] = boundsOf([
                { geometry: { type: 'Polygon', coordinates: [outer] } },
            ]);
            return [west, east];
        })
        .sort((a, b) => a[0] - b[0]);
    let end = spans[0][1];
    let gap = 0;
    let start = -Infinity;
    for (const [west, east] of spans) {
        if (west - end > gap) {
            gap = west - end;
            start = west;
        }
        end = Math.max(end, east);
    }
    if (gap <= 360 - (end - spans[0][0])) {
        return regions;
    }
    return regions.map((region) => ({
        ...region,
        polygons: region.polygons.map((polygon) =>
            Math.max(...polygon[0].slice(0, 9).map(([x]) => x)) < start
                ? polygon.map((ring) => ring.map(([x, y]) => [x + 360, y]))
                : polygon
        ),
    }));
}

const areaOf = (ring) =>
    ring.reduce((sum, [x, y], i) => {
        const [px, py] = ring[(i || ring.length) - 1];
        return sum + px * y - x * py;
    }, 0);

// Small parts far from the rest: one rock in another ocean leaves the country
// itself the size of a coin.
function remoteOf(regions) {
    const parts = regions
        .flatMap(({ polygons }) => polygons)
        .map((polygon) => {
            const box = boundsOf([
                { geometry: { type: 'Polygon', coordinates: [polygon[0]] } },
            ]);
            const flat = Math.cos(((box[1] + box[3]) / 2) * RADIANS);
            return { polygon, box, area: Math.abs(areaOf(polygon[0])) * flat };
        })
        .sort((a, b) => b.area - a.area);
    const total = parts.reduce((sum, { area }) => sum + area, 0);
    const core = [Infinity, Infinity, -Infinity, -Infinity];
    let covered = 0;
    for (const { box, area } of parts) {
        if (covered > total * 0.97) {
            break;
        }
        covered += area;
        core[0] = Math.min(core[0], box[0]);
        core[1] = Math.min(core[1], box[1]);
        core[2] = Math.max(core[2], box[2]);
        core[3] = Math.max(core[3], box[3]);
    }
    const [x, y] = [(core[2] - core[0]) / 3, (core[3] - core[1]) / 3];
    return new Set(
        parts
            .filter(
                ({ box }) =>
                    box[2] < core[0] - x ||
                    box[0] > core[2] + x ||
                    box[3] < core[1] - y ||
                    box[1] > core[3] + y
            )
            .map(({ polygon }) => polygon)
    );
}

// Equal area around a point, for anything smaller than half of the globe.
const aroundPoint = (lon0, lat0) => {
    const [sin0, cos0] = [Math.sin(lat0 * RADIANS), Math.cos(lat0 * RADIANS)];
    return ([lon, lat]) => {
        const turn = (lon - lon0) * RADIANS;
        const [sin, cos] = [Math.sin(lat * RADIANS), Math.cos(lat * RADIANS)];
        const nearness = sin0 * sin + cos0 * cos * Math.cos(turn);
        const k = Math.sqrt(2 / Math.max(1e-9, 1 + nearness));
        return [
            k * cos * Math.sin(turn),
            k * (cos0 * sin - sin0 * cos * Math.cos(turn)),
        ];
    };
};

// Equal Earth by Savric, Patterson and Jenny, for the rest.
const equalEarth = (lon0) => {
    const [a1, a2, a3, a4] = [1.340264, -0.081106, 0.000893, 0.003796];
    const root = Math.sqrt(3);
    return ([lon, lat]) => {
        const t = Math.asin((root / 2) * Math.sin(lat * RADIANS));
        const t2 = t * t;
        const t6 = t2 * t2 * t2;
        return [
            (2 * root * (lon - lon0) * RADIANS * Math.cos(t)) /
                (3 * (9 * a4 * t6 * t2 + 7 * a3 * t6 + 3 * a2 * t2 + a1)),
            t * (a1 + a2 * t2 + t6 * (a3 + a4 * t2)),
        ];
    };
};

function projectionFor(points, [west, south, east, north]) {
    const [lon0, lat0] = [(west + east) / 2, (south + north) / 2];
    const [sin0, cos0] = [Math.sin(lat0 * RADIANS), Math.cos(lat0 * RADIANS)];
    const isNear = points.every(
        ([lon, lat]) =>
            sin0 * Math.sin(lat * RADIANS) +
                cos0 *
                    Math.cos(lat * RADIANS) *
                    Math.cos((lon - lon0) * RADIANS) >
            0.17
    );
    return isNear ? aroundPoint(lon0, lat0) : equalEarth(lon0);
}

// Regions in tenths of a unit with whole numbers. Holes run against their
// outline, whatever the file has, or they would be filled.
function drawable(regions, place) {
    return regions.map(({ code, title, polygons }) => ({
        code,
        title,
        polygons: polygons
            .map((polygon) =>
                polygon
                    .map((ring) => openRing(ring.map(place)))
                    .filter((ring) => ring.length > 2)
                    .map((ring, i) =>
                        areaOf(ring) > 0 === (i === 0) ? ring : ring.reverse()
                    )
            )
            .filter((polygon) => polygon.length),
        // A region smaller than a point still gets its place.
        spot: place(polygons[0][0][0]),
    }));
}

function outlinesOf(regions, tolerance) {
    const rings = simplify(
        regions.flatMap(({ polygons }) => polygons.flat()),
        tolerance
    );
    let next = 0;
    return Object.fromEntries(
        regions
            .map(({ code, title, polygons, spot }) => {
                const shape = polygons.map((polygon) =>
                    polygon.map(() => rings[next++])
                );
                const region = draw(
                    {
                        type: 'MultiPolygon',
                        coordinates: shape.length ? shape : [[[spot, spot]]],
                    },
                    (point) => point,
                    0.2,
                    12
                );
                return [code, { ...region, n: { en: title } }];
            })
            .sort(([a], [b]) => (a < b ? -1 : 1))
    );
}

/**
 * @param {Object}  reading     What readOutlines() gave.
 * @param {Object}  fields      Which properties to take.
 * @param {string}  fields.name Property with the names.
 * @param {string}  fields.code Property with the codes, empty to number the regions.
 * @param {boolean} fields.near Leave out small parts far from the rest.
 * @return {Promise<{map: Object, remote: number}>} A map in the format of docs/maps.md, without its id, and how many far parts there are.
 */
export async function buildOutlines(reading, fields) {
    const all = joinSides(regionsOf(reading, fields));
    const remote = remoteOf(all);
    const regions = fields.near
        ? all
              .map((region) => ({
                  ...region,
                  polygons: region.polygons.filter(
                      (polygon) => !remote.has(polygon)
                  ),
              }))
              .filter(({ polygons }) => polygons.length)
        : all;
    const points = regions.flatMap(({ polygons }) => polygons.flat(2));
    const geo = boundsOf(
        regions.map(({ polygons }) => ({
            geometry: { type: 'MultiPolygon', coordinates: polygons },
        }))
    );
    const project = projectionFor(points, geo);
    const bounds = [Infinity, Infinity, -Infinity, -Infinity];
    for (const [x, y] of points.map(project)) {
        bounds[0] = Math.min(bounds[0], x);
        bounds[1] = Math.min(bounds[1], y);
        bounds[2] = Math.max(bounds[2], x);
        bounds[3] = Math.max(bounds[3], y);
    }
    const [across, down] = [bounds[2] - bounds[0], bounds[3] - bounds[1]];
    if (!(across > 0 && down > 0)) {
        throw new OutlineProblem('shapes');
    }
    const width = Math.round(
        Math.max(SHORTER, Math.min(LONGER, (LONGER * across) / down))
    );
    const inner = width - 2 * MARGIN;
    const tall = Math.min(3 * LONGER, (inner * down) / across);
    const height = Math.ceil(tall + 2 * MARGIN);
    const put = placer(bounds, [MARGIN, MARGIN, inner, tall]);
    const toDrawing = (point) => put(project(point));
    const drawing = drawable(regions, (point) =>
        toDrawing(point).map(Math.round)
    );

    // Places a little outside the outlines count too, a harbour for example,
    // but the box never goes around the globe twice.
    const span = geo[2] - geo[0];
    const x = Math.min((360 - span) / 2, Math.max(0.01, span * 0.1));
    const y = Math.max(0.01, (geo[3] - geo[1]) * 0.1);
    const places = await lookup(
        [
            geo[0] - x,
            Math.max(-90, geo[1] - y),
            geo[2] + x,
            Math.min(90, geo[3] + y),
        ],
        async (list) => list.map(toDrawing),
        ([left, top]) =>
            left >= 0 && left <= width * 10 && top >= 0 && top <= height * 10,
        10
    ).catch(() => {
        throw new OutlineProblem('large');
    });

    // Coarser borders until the map is light enough for a page.
    for (let tolerance = 4; tolerance < 60; tolerance *= 1.5) {
        const map = {
            w: width,
            h: height,
            g: [places],
            regions: outlinesOf(drawing, tolerance),
        };
        if (JSON.stringify(map).length <= SIZE_LIMIT) {
            return { map, remote: remote.size };
        }
    }
    throw new OutlineProblem('large');
}
