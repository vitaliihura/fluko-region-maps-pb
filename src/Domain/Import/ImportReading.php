<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Import;

use Fluko\Maps\Domain\Map\MapSettings;

defined('ABSPATH') || exit;

/**
 * What a map of another plugin turns into and what gets lost on the way,
 * shown to the owner before anything is saved.
 */
final class ImportReading
{
    public const UNKNOWN_REGION = 'unknown_region';
    public const REPEATED_REGION = 'repeated_region';
    public const HINT_MEDIA = 'hint_media';
    public const HINT_CUT = 'hint_cut';
    public const BAD_LINK = 'bad_link';
    public const BAD_COLOR = 'bad_color';
    public const CLICK_CONTENT = 'click_content';
    public const MIXED_TABS = 'mixed_tabs';
    public const GROUPS = 'groups';
    public const HIDDEN_REGIONS = 'hidden_regions';
    public const OTHER_BORDERS = 'other_borders';
    public const COLOR_RANGES = 'color_ranges';
    public const COLOR_SOURCE = 'color_source';
    public const DATA_SOURCE = 'data_source';
    public const MARKER_PICTURES = 'marker_pictures';
    public const MARKER_PLACE = 'marker_place';
    public const LABELS = 'labels';
    public const LABEL_SOURCE = 'label_source';
    public const LINES = 'lines';
    public const OVERLAYS = 'overlays';
    public const DRILL_DOWN = 'drill_down';
    public const DESCRIPTION = 'description';

    /** Null when the plugin has no such map. */
    public ?MapSettings $settings = null;

    /**
     * Problem => regions or markers it concerns: a code of the map or the text that was
     * not recognised. Empty when it concerns the whole map.
     *
     * @var array<string, list<string>>
     */
    public array $notes = [];

    /** @var array<string, int> Number of things left behind, for the notes that count. */
    public array $counts = [];

    public function note(string $problem, string $region = ''): void
    {
        $this->notes[$problem] ??= [];

        if ($region !== '' && ! in_array($region, $this->notes[$problem], true)) {
            $this->notes[$problem][] = mb_substr($region, 0, 80, 'UTF-8');
        }
    }

    public function count(string $problem, int $count): void
    {
        if ($count > 0) {
            $this->note($problem);
            $this->counts[$problem] = ($this->counts[$problem] ?? 0) + $count;
        }
    }
}
