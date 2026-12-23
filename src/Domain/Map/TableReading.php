<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Map;

defined('ABSPATH') || exit;

/**
 * What a table file holds and what could not be read, shown to the owner
 * before anything changes.
 *
 * @phpstan-import-type Row from MapSettings
 */
final class TableReading
{
    public const NO_REGION = 'no_region';
    public const UNKNOWN_REGION = 'unknown_region';
    public const REPEATED_REGION = 'repeated_region';
    public const BAD_NUMBER = 'bad_number';
    public const BAD_COLOR = 'bad_color';
    public const BAD_LINK = 'bad_link';
    public const BAD_IMAGE = 'bad_image';

    public bool $hasHeader = false;

    /** @var array<string, array{show: bool, value?: float|null, group?: string, color?: string, text?: string, link?: string, image?: int}> */
    public array $rows = [];

    /** @var list<array{line: int, problem: string, text: string}> */
    public array $problems = [];

    /** @var list<string> Header names that mean nothing to the plugin. */
    public array $unused = [];

    public function problem(int $line, string $problem, string $text): void
    {
        $this->problems[] = ['line' => $line, 'problem' => $problem, 'text' => mb_substr($text, 0, 80, 'UTF-8')];
    }

    /**
     * The regions of a map after the file is applied.
     *
     * @param array<string, Row> $regions
     *
     * @return array<string, mixed>
     */
    public function applyTo(array $regions, bool $replace): array
    {
        $result = $replace ? [] : $regions;

        foreach ($this->rows as $code => $row) {
            if (! $row['show']) {
                unset($result[$code]);

                continue;
            }

            unset($row['show']);
            $result[$code] = $row + ($regions[$code] ?? []);
        }

        return $result;
    }
}
