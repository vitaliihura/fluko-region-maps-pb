<?php

declare(strict_types=1);

namespace Fluko\Maps\Infrastructure\Sheets;

use Fluko\Maps\Domain\Geo\Geography;
use Fluko\Maps\Domain\Geo\RegionFinder;
use Fluko\Maps\Domain\Map\MapSettings;
use Fluko\Maps\Domain\Map\MarkerTable;
use Fluko\Maps\Domain\Map\RegionTable;
use Fluko\Maps\Domain\Sheet\SheetProblem;
use Fluko\Maps\Infrastructure\Maps\Pictures;

defined('ABSPATH') || exit;

/**
 * Reads the sheets of a map. A sheet is the whole truth about its part of the
 * map: what is gone from it goes from the map. A sheet without a single
 * region or marker changes nothing, it is more likely a mistake.
 */
final class SheetReader
{
    public function __construct(private readonly SheetDownloader $downloader, private readonly Pictures $pictures) {}

    public function read(MapSettings $settings, Geography $map): SheetResult
    {
        $result = new SheetResult();
        $problems = [];

        if ($settings->regionsSheet !== '') {
            $csv = $this->downloader->csv($settings->regionsSheet);

            if (is_string($csv)) {
                $result->regions = RegionTable::read($csv, new RegionFinder($map), $this->pictures->find(...));
                $csv = $result->regions->rows === [] ? SheetProblem::NothingFound : null;
            }

            $problems['regions'] = $csv;
        }

        if ($settings->markersSheet !== '') {
            $csv = $this->downloader->csv($settings->markersSheet);

            if (is_string($csv)) {
                $result->markers = MarkerTable::read($csv, $this->pictures->find(...));
                $csv = $result->markers->markers === [] ? SheetProblem::NothingFound : null;
            }

            $problems['markers'] = $csv;
        }

        $result->problems = array_filter($problems);

        return $result;
    }
}
