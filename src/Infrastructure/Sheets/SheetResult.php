<?php

declare(strict_types=1);

namespace Fluko\Maps\Infrastructure\Sheets;

use Fluko\Maps\Domain\Map\MapSettings;
use Fluko\Maps\Domain\Map\MarkerReading;
use Fluko\Maps\Domain\Map\TableReading;
use Fluko\Maps\Domain\Sheet\SheetProblem;

defined('ABSPATH') || exit;

/** What the sheets of one map hold. */
final class SheetResult
{
    public ?TableReading $regions = null;
    public ?MarkerReading $markers = null;

    /** @var array<string, SheetProblem> By part of the map, "regions" or "markers". */
    public array $problems = [];

    public function applyTo(MapSettings $settings): MapSettings
    {
        $data = $settings->toArray();

        if ($this->regions !== null && ! isset($this->problems['regions'])) {
            $data['regions'] = $this->regions->applyTo($settings->regions, true);
        }

        if ($this->markers !== null && ! isset($this->problems['markers'])) {
            $data['markers'] = $this->markers->applyTo($settings->markers, true);
        }

        return MapSettings::fromArray($data);
    }

    /** Lines that were not understood. */
    public function skipped(): int
    {
        return count($this->regions->problems ?? []) + count($this->markers->problems ?? []);
    }
}
