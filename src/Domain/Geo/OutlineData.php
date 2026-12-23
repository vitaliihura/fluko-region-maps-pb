<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Geo;

defined('ABSPATH') || exit;

/**
 * Own outlines as the browser sends them, see assets/src/js/_outlines.mjs.
 * Paths are printed into pages, so only numbers and three letters get through.
 */
final class OutlineData
{
    public const REGION_LIMIT = 1000;

    /** A little above the limit of the browser: spaces and escapes differ. */
    public const SIZE_LIMIT = 700_000;

    private const NAME_LIMIT = 120;
    private const LONGEST = 3100;

    /**
     * The same map with nothing unexpected in it, null when it is broken.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array{w: int, h: int, g: list<array<string, mixed>>, regions: array<string, array<string, mixed>>}|null
     */
    public static function clean(array $data): ?array
    {
        $width = self::whole($data['w'] ?? null, 10, self::LONGEST);
        $height = self::whole($data['h'] ?? null, 10, self::LONGEST);
        $places = is_array($data['g'] ?? null) && count($data['g']) === 1 ? self::lookup(reset($data['g'])) : null;
        $list = $data['regions'] ?? null;

        if ($width === null || $height === null || $places === null || ! is_array($list) || $list === [] || count($list) > self::REGION_LIMIT) {
            return null;
        }

        $regions = [];

        foreach ($list as $code => $region) {
            $clean = is_array($region) && preg_match('/^[A-Z][A-Z0-9-]{1,11}$/', (string) $code) === 1 ? self::region($region) : null;

            if ($clean === null) {
                return null;
            }

            $regions[(string) $code] = $clean;
        }

        return ['w' => $width, 'h' => $height, 'g' => [$places], 'regions' => $regions];
    }

    /**
     * @param array<array-key, mixed> $region
     *
     * @return array<string, mixed>|null
     */
    private static function region(array $region): ?array
    {
        $path = $region['d'] ?? null;
        $middle = self::numbers($region['c'] ?? null, 2);
        $label = self::numbers($region['l'] ?? null, 3);
        $name = is_array($region['n'] ?? null) ? ($region['n']['en'] ?? null) : null;

        // Possessive, so a long path cannot exhaust the backtracking limit.
        if (! is_string($path) || preg_match('/^(?:M[0-9 .-]++l[0-9 .-]++z)++$/D', $path) !== 1 || $middle === null || $label === null || ! is_string($name)) {
            return null;
        }

        $name = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $name));

        if ($name === '') {
            return null;
        }

        $clean = ['d' => $path, 'c' => $middle, 'l' => $label, 'n' => ['en' => mb_substr($name, 0, self::NAME_LIMIT)]];

        return empty($region['s']) ? $clean : $clean + ['s' => 1];
    }

    /**
     * @return array{b: list<float>, c: int, r: int, p: list<int>}|null
     */
    private static function lookup(mixed $data): ?array
    {
        $box = is_array($data) ? self::numbers($data['b'] ?? null, 4) : null;

        if (! is_array($data) || $box === null || $box[0] >= $box[2] || $box[1] >= $box[3]) {
            return null;
        }

        $columns = self::whole($data['c'] ?? null, 1, 5000);
        $rows = self::whole($data['r'] ?? null, 1, 5000);
        $points = $columns === null || $rows === null || $columns * $rows > 20_000 ? null : self::numbers($data['p'] ?? null, 2 * ($columns + 1) * ($rows + 1));

        return $points === null ? null : ['b' => $box, 'c' => (int) $columns, 'r' => (int) $rows, 'p' => array_map('intval', $points)];
    }

    /**
     * @return list<float>|null
     */
    private static function numbers(mixed $list, int $count): ?array
    {
        if (! is_array($list) || count($list) !== $count) {
            return null;
        }

        $numbers = [];

        foreach ($list as $value) {
            if (! is_int($value) && ! is_float($value) || ! is_finite((float) $value) || abs($value) > 1e7) {
                return null;
            }

            $numbers[] = (float) $value;
        }

        return $numbers;
    }

    private static function whole(mixed $value, int $least, int $most): ?int
    {
        return is_int($value) && $value >= $least && $value <= $most ? $value : null;
    }
}
