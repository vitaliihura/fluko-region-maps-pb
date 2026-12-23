<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Geo;

defined('ABSPATH') || exit;

/**
 * Latitude and longitude as people paste them: plain numbers, degrees with
 * minutes, or a link copied from an online map. parsePlace() in
 * assets/src/js/_values.mjs reads the same forms.
 */
final class Coordinates
{
    /** A decimal comma is a comma right between digits, the pair needs a space or a semicolon then. */
    private const PAIR = '/^\(?\s*(-?\d{1,3}(?:[.,]\d+)?)\s*°?\s*(?:[;\s]|,(?=\s)|,(?=-?\d+\.))\s*(-?\d{1,3}(?:[.,]\d+)?)\s*°?\s*\)?$/u';

    /**
     * @return array{lat: float, lon: float}|null
     */
    public static function parse(string $text): ?array
    {
        $text = trim(str_replace(["\u{2212}", "\u{00A0}"], ['-', ' '], $text));

        if (preg_match('~!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)~', $text, $found) === 1
            || preg_match('~^https?://.*?[@=/](-?\d+\.\d+)(?:,|%2C|/)\s*(-?\d+\.\d+)~i', $text, $found) === 1
            || preg_match(self::PAIR, $text, $found) === 1
        ) {
            return self::pair(self::number($found[1]), self::number($found[2]));
        }

        $part = '(\d{1,3})\s*°\s*(?:(\d{1,2})\s*[\'\x{2032}\x{2019}]\s*)?(?:(\d{1,2}(?:[.,]\d+)?)\s*(?:"|\x{2033}|\x{201D}|\'\')\s*)?';

        if (preg_match('/^' . $part . '([NS])[\s,;]*' . $part . '([EW])$/iu', $text, $found) === 1) {
            $degrees = static fn(int $at): float => (float) $found[$at] + (float) $found[$at + 1] / 60 + self::number($found[$at + 2]) / 3600;

            return self::pair(
                $degrees(1) * (strtoupper($found[4]) === 'S' ? -1 : 1),
                $degrees(5) * (strtoupper($found[8]) === 'W' ? -1 : 1),
            );
        }

        return null;
    }

    /**
     * Both numbers within the globe, or null.
     *
     * @return array{lat: float, lon: float}|null
     */
    public static function pair(?float $latitude, ?float $longitude): ?array
    {
        return $latitude !== null && $longitude !== null && abs($latitude) <= 90 && abs($longitude) <= 180
            ? ['lat' => round($latitude, 6), 'lon' => round($longitude, 6)]
            : null;
    }

    private static function number(string $text): float
    {
        return (float) str_replace(',', '.', $text);
    }
}
