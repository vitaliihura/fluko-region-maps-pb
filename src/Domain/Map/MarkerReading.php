<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Map;

defined('ABSPATH') || exit;

/**
 * Markers found in a file and what could not be read.
 *
 * @phpstan-import-type Marker from MapSettings
 */
final class MarkerReading
{
    public const NO_PLACE = 'no_place';
    public const BAD_PLACE = 'bad_place';

    /** @var list<Marker> */
    public array $markers = [];

    /** @var list<array{line: int, problem: string, text: string}> */
    public array $problems = [];

    /** @var list<string> Header names that mean nothing to the plugin. */
    public array $unused = [];

    public function problem(int $line, string $problem, string $text): void
    {
        $this->problems[] = ['line' => $line, 'problem' => $problem, 'text' => mb_substr($text, 0, 80, 'UTF-8')];
    }

    /**
     * The markers of a map after the file is applied. Without replacing, a
     * marker that is there already is not added again.
     *
     * @param list<Marker> $markers
     *
     * @return list<Marker>
     */
    public function applyTo(array $markers, bool $replace): array
    {
        $result = $replace ? [] : $markers;

        foreach ($this->markers as $marker) {
            if (! in_array($marker, $result, true)) {
                $result[] = $marker;
            }
        }

        return $result;
    }
}
