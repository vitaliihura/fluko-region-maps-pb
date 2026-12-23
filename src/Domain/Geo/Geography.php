<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Geo;

defined('ABSPATH') || exit;

/**
 * One bundled map: its outlines, region codes and names. Built from a file in
 * maps/, the format is described in docs/maps.md.
 *
 * @phpstan-type Lookup array{b: array{0: float, 1: float, 2: float, 3: float}, c: int, r: int, p: list<int>, i?: array{0: int, 1: int, 2: int, 3: int}}
 */
final class Geography
{
    /**
     * @param array<string, array{d: string, c: array{0: float, 1: float}, l?: array{0: float, 1: float, 2: float}, s?: int, n: array<string, string>, a?: list<string>}> $regions
     * @param list<array{0: int, 1: int, 2: int, 3: int}>                                                                                                                                 $frames
     * @param list<Lookup>                                                                                                                                                                 $lookups
     */
    public function __construct(
        public readonly string $id,
        public readonly int $width,
        public readonly int $height,
        public readonly array $regions,
        public readonly array $frames = [],
        public readonly array $lookups = [],
    ) {}

    /**
     * @param array<string, mixed> $data Decoded map file.
     */
    public static function fromArray(array $data): ?self
    {
        if (! isset($data['id'], $data['w'], $data['h'], $data['regions']) || ! is_array($data['regions'])) {
            return null;
        }

        return new self((string) $data['id'], (int) $data['w'], (int) $data['h'], $data['regions'], $data['frames'] ?? [], $data['g'] ?? []);
    }

    /**
     * A place on Earth as a point of the drawing, null when the map does not
     * show it. assets/src/js/_geo.mjs does the same in the editor.
     *
     * @return array{0: float, 1: float}|null
     */
    public function point(float $latitude, float $longitude): ?array
    {
        foreach ($this->lookups as $lookup) {
            [$west, $south, $east, $north] = $lookup['b'];
            // The world map is cut in the Pacific, not at 180 degrees.
            $turned = $longitude < $west ? $longitude + 360 : $longitude;
            $column = ($turned - $west) / ($east - $west) * $lookup['c'];
            $row = ($latitude - $south) / ($north - $south) * $lookup['r'];

            if ($column < 0 || $column > $lookup['c'] || $row < 0 || $row > $lookup['r']) {
                continue;
            }

            $left = min((int) $column, $lookup['c'] - 1);
            $low = min((int) $row, $lookup['r'] - 1);
            $across = $column - $left;
            $up = $row - $low;
            $first = 2 * ($low * ($lookup['c'] + 1) + $left);
            $above = $first + 2 * ($lookup['c'] + 1);
            $axis = static fn(int $n): float => (
                (1 - $up) * ((1 - $across) * $lookup['p'][$first + $n] + $across * $lookup['p'][$first + 2 + $n])
                + $up * ((1 - $across) * $lookup['p'][$above + $n] + $across * $lookup['p'][$above + 2 + $n])
            ) / 10;
            $point = [round($axis(0), 1), round($axis(1), 1)];

            return $this->shows($point, $lookup['i'] ?? null) ? $point : null;
        }

        return null;
    }

    /**
     * Region name in the language of the locale, English when the map has no
     * names in it.
     */
    public function name(string $code, string $locale): string
    {
        $names = $this->regions[$code]['n'] ?? [];

        return $names[strtolower(substr($locale, 0, 2))] ?? $names['en'] ?? $code;
    }

    /** What people write on a map: "TX" for US-TX. Empty when the code says nothing. */
    public static function shortCode(string $code): string
    {
        if (preg_match('/^E\d+$/', $code) === 1) {
            return '';
        }

        return str_contains($code, '-') ? substr($code, (int) strpos($code, '-') + 1) : $code;
    }

    /**
     * An inset shows only its own places, the rest of the drawing only those
     * that miss every inset.
     *
     * @param array{0: float, 1: float}                       $point
     * @param array{0: int, 1: int, 2: int, 3: int}|null $inset
     */
    private function shows(array $point, ?array $inset): bool
    {
        $isIn = static fn(array $box): bool => $point[0] >= $box[0] && $point[0] <= $box[0] + $box[2]
            && $point[1] >= $box[1] && $point[1] <= $box[1] + $box[3];

        if ($inset !== null) {
            return $isIn($inset);
        }

        foreach ($this->lookups as $lookup) {
            if (isset($lookup['i']) && $isIn($lookup['i'])) {
                return false;
            }
        }

        return $isIn([0, 0, $this->width, $this->height]);
    }
}
