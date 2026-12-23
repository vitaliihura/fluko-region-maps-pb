<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Map;

use Fluko\Maps\Domain\Geo\Coordinates;
use Fluko\Maps\Domain\Sheet\SheetAddress;

defined('ABSPATH') || exit;

/**
 * Everything the owner sets on one map. Any input, stored, imported or sent by
 * a filter, goes through fromArray(), so the rest of the plugin never meets a
 * broken value.
 *
 * @phpstan-type Row array{value: float|null, color: string, text: string, link: string, group: string, image: int}
 * @phpstan-type Marker array{title: string, text: string, link: string, color: string, group: string, image: int, lat: float|null, lon: float|null}
 */
final class MapSettings
{
    public const LIST_CLOSED = 'closed';
    public const LIST_OPEN = 'open';
    public const LIST_HIDDEN = 'hidden';

    public const LABELS_NONE = 'none';
    public const LABELS_NAME = 'name';
    public const LABELS_CODE = 'code';
    public const LABELS_VALUE = 'value';

    public const EVERY_HOUR = 'hourly';
    public const EVERY_DAY = 'daily';
    public const NEVER = 'never';

    public const PIN = 'pin';
    public const DOT = 'dot';

    public const MARKER_LIMIT = 2000;
    public const GROUP_LIMIT = 30;

    /** Colours of new groups, easy to tell apart with colour blindness. */
    public const PALETTE = ['#0072b2', '#e69f00', '#009e73', '#cc79a7', '#d55e00', '#56b4e9', '#8c6d1f', '#6a3d9a', '#4d4d4d', '#b2182b'];

    /**
     * @param array<string, Row> $regions
     * @param list<Marker>       $markers
     * @param list<array{name: string, color: string}> $groups
     */
    private function __construct(
        public readonly string $map,
        public readonly array $regions,
        public readonly array $markers,
        public readonly array $groups,
        public readonly bool $filter,
        public readonly bool $zoom,
        public readonly string $markerColor,
        public readonly string $markerShape,
        public readonly string $labels,
        public readonly bool $labelsAll,
        public readonly string $emptyColor,
        public readonly string $regionColor,
        public readonly string $borderColor,
        public readonly string $fromColor,
        public readonly string $toColor,
        public readonly int $steps,
        public readonly bool $equalCount,
        public readonly bool $legend,
        public readonly string $unit,
        public readonly string $list,
        public readonly bool $newTab,
        public readonly int $maxWidth,
        public readonly string $regionsSheet,
        public readonly string $markersSheet,
        public readonly string $sheetsEvery,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $regions = [];

        foreach (is_array($data['regions'] ?? null) ? $data['regions'] : [] as $code => $row) {
            if (is_array($row) && preg_match('/^[A-Z][A-Z0-9-]{1,11}$/', (string) $code) === 1) {
                $regions[(string) $code] = self::row($row);
            }
        }

        $markers = array_filter(is_array($data['markers'] ?? null) ? $data['markers'] : [], 'is_array');
        $markers = array_map(self::marker(...), array_values(array_slice($markers, 0, self::MARKER_LIMIT)));
        $groups = self::groups($data['groups'] ?? null, [...array_column($regions, 'group'), ...array_column($markers, 'group')]);
        // One spelling for a group, whatever the file had.
        $regions = array_map(static fn(array $row): array => array_replace($row, ['group' => $groups[self::groupKey($row['group'])]['name'] ?? '']), $regions);
        $markers = array_map(static fn(array $marker): array => array_replace($marker, ['group' => $groups[self::groupKey($marker['group'])]['name'] ?? '']), $markers);
        $list = $data['list'] ?? '';

        return new self(
            map: is_string($data['map'] ?? null) && preg_match('/^[a-z]{2,20}$/', $data['map']) === 1 ? $data['map'] : '',
            regions: $regions,
            markers: $markers,
            groups: array_values($groups),
            filter: (bool) ($data['filter'] ?? true),
            zoom: (bool) ($data['zoom'] ?? true),
            markerColor: self::color($data['marker_color'] ?? '', '#d9480f'),
            markerShape: ($data['marker_shape'] ?? '') === self::DOT ? self::DOT : self::PIN,
            labels: in_array($data['labels'] ?? '', [self::LABELS_NAME, self::LABELS_CODE, self::LABELS_VALUE], true) ? $data['labels'] : self::LABELS_NONE,
            labelsAll: (bool) ($data['labels_all'] ?? true),
            emptyColor: self::color($data['empty_color'] ?? '', '#d5dce5'),
            regionColor: self::color($data['region_color'] ?? '', '#5b8fc7'),
            borderColor: self::color($data['border_color'] ?? '', '#ffffff'),
            fromColor: self::color($data['from_color'] ?? '', '#cfe3f5'),
            toColor: self::color($data['to_color'] ?? '', '#0b4f8a'),
            steps: max(2, min(7, is_numeric($data['steps'] ?? null) ? (int) $data['steps'] : 5)),
            equalCount: ! empty($data['equal_count']),
            legend: (bool) ($data['legend'] ?? true),
            unit: self::text($data['unit'] ?? '', 30),
            list: in_array($list, [self::LIST_OPEN, self::LIST_HIDDEN], true) ? $list : self::LIST_CLOSED,
            newTab: ! empty($data['new_tab']),
            maxWidth: max(0, min(4000, is_numeric($data['max_width'] ?? null) ? (int) $data['max_width'] : 0)),
            regionsSheet: self::sheet($data['regions_sheet'] ?? ''),
            markersSheet: self::sheet($data['markers_sheet'] ?? ''),
            sheetsEvery: in_array($data['sheets_every'] ?? '', [self::EVERY_HOUR, self::NEVER], true) ? $data['sheets_every'] : self::EVERY_DAY,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'map' => $this->map,
            'regions' => $this->regions,
            'markers' => $this->markers,
            'groups' => $this->groups,
            'filter' => $this->filter,
            'zoom' => $this->zoom,
            'marker_color' => $this->markerColor,
            'marker_shape' => $this->markerShape,
            'labels' => $this->labels,
            'labels_all' => $this->labelsAll,
            'empty_color' => $this->emptyColor,
            'region_color' => $this->regionColor,
            'border_color' => $this->borderColor,
            'from_color' => $this->fromColor,
            'to_color' => $this->toColor,
            'steps' => $this->steps,
            'equal_count' => $this->equalCount,
            'legend' => $this->legend,
            'unit' => $this->unit,
            'list' => $this->list,
            'new_tab' => $this->newTab,
            'max_width' => $this->maxWidth,
            'regions_sheet' => $this->regionsSheet,
            'markers_sheet' => $this->markersSheet,
            'sheets_every' => $this->sheetsEvery,
        ];
    }

    /**
     * Pictures the hints use.
     *
     * @return list<int>
     */
    public function images(): array
    {
        return array_values(array_unique(array_filter([...array_column($this->regions, 'image'), ...array_column($this->markers, 'image')])));
    }

    public function hasSheets(): bool
    {
        return $this->regionsSheet !== '' || $this->markersSheet !== '';
    }

    private static function sheet(mixed $link): string
    {
        $link = is_string($link) ? (string) preg_replace('/\s.*$/s', '', trim($link)) : '';

        return strlen($link) <= 500 && SheetAddress::csv($link) !== null ? $link : '';
    }

    /**
     * The same map without regions it does not have: their values must not
     * move the colours of the others.
     *
     * @param array<string, mixed> $known Regions of the map by code.
     */
    public function onlyRegions(array $known): self
    {
        return self::fromArray(['regions' => array_intersect_key($this->regions, $known)] + $this->toArray());
    }

    /**
     * Colour of every region that is set: its own, the one of its value or
     * the common one.
     *
     * @return array<string, string>
     */
    public function colors(): array
    {
        $scale = $this->scale();
        $groups = $this->groupColors();
        $colors = [];

        foreach ($this->regions as $code => $row) {
            $colors[$code] = match (true) {
                $row['color'] !== '' => $row['color'],
                $row['group'] !== '' => $groups[$row['group']],
                $row['value'] !== null && $scale !== null => $scale->color($row['value']),
                default => $this->regionColor,
            };
        }

        return $colors;
    }

    /**
     * @return array<string, string> Colour by name of the group.
     */
    public function groupColors(): array
    {
        return array_column($this->groups, 'color', 'name');
    }

    /** Colour of a text on top of another colour, dark or white. */
    public static function textColor(string $background): string
    {
        $light = 0.0;

        foreach ([1 => 0.2126, 3 => 0.7152, 5 => 0.0722] as $at => $share) {
            $part = hexdec(substr($background, $at, 2)) / 255;
            $light += $share * ($part <= 0.04045 ? $part / 12.92 : (($part + 0.055) / 1.055) ** 2.4);
        }

        // Both colours have the same contrast here.
        return $light > 0.19 ? '#111827' : '#ffffff';
    }

    /**
     * Colours of the values; null when no region has one.
     */
    public function scale(): ?ColorScale
    {
        $values = array_values(array_filter(
            array_map(static fn(array $row): ?float => $row['color'] === '' && $row['group'] === '' ? $row['value'] : null, $this->regions),
            static fn(?float $value): bool => $value !== null,
        ));

        return $values === [] ? null : ColorScale::build($values, $this->steps, $this->equalCount, $this->fromColor, $this->toColor);
    }

    /**
     * Groups by key. A group that a file names for the first time gets the
     * next colour of the palette.
     *
     * @param list<string> $used
     *
     * @return array<string, array{name: string, color: string}>
     */
    private static function groups(mixed $data, array $used): array
    {
        $groups = [];
        $given = array_filter(is_array($data) ? $data : [], 'is_array');

        foreach ([...array_values($given), ...array_map(static fn(string $name): array => ['name' => $name], $used)] as $group) {
            $name = self::text($group['name'] ?? '', 80);
            $key = self::groupKey($name);

            if ($key !== '' && ! isset($groups[$key]) && count($groups) < self::GROUP_LIMIT) {
                $free = array_values(array_diff(self::PALETTE, array_column($groups, 'color')));
                $groups[$key] = [
                    'name' => $name,
                    'color' => self::color($group['color'] ?? '', $free[0] ?? self::PALETTE[count($groups) % count(self::PALETTE)]),
                ];
            }
        }

        return $groups;
    }

    /** Never a number, or PHP would turn the key into one. */
    private static function groupKey(string $name): string
    {
        return $name === '' ? '' : ' ' . mb_strtolower($name, 'UTF-8');
    }

    /**
     * @param array<array-key, mixed> $row
     *
     * @return Row
     */
    private static function row(array $row): array
    {
        $value = $row['value'] ?? null;

        return [
            'value' => is_numeric($value) && is_finite((float) $value) ? (float) $value : null,
            'color' => self::color($row['color'] ?? '', ''),
            'group' => self::text($row['group'] ?? '', 80),
            'image' => max(0, (int) (is_numeric($row['image'] ?? null) ? $row['image'] : 0)),
            'text' => HintText::clean($row['text'] ?? ''),
            'link' => self::link($row['link'] ?? ''),
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return Marker
     */
    private static function marker(array $data): array
    {
        $degrees = static fn(mixed $value): ?float => is_numeric($value) ? (float) $value : null;
        $place = Coordinates::pair($degrees($data['lat'] ?? null), $degrees($data['lon'] ?? null));

        return [
            'title' => self::text($data['title'] ?? '', 120),
            'text' => HintText::clean($data['text'] ?? ''),
            'link' => self::link($data['link'] ?? ''),
            'color' => self::color($data['color'] ?? '', ''),
            'group' => self::text($data['group'] ?? '', 80),
            'image' => max(0, (int) (is_numeric($data['image'] ?? null) ? $data['image'] : 0)),
            'lat' => $place['lat'] ?? null,
            'lon' => $place['lon'] ?? null,
        ];
    }

    /** A colour as #rrggbb, the default when it is not one. */
    public static function color(mixed $color, string $default = ''): string
    {
        $color = is_string($color) ? strtolower(trim($color)) : '';

        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $color, $short) === 1) {
            return '#' . $short[1] . $short[1] . $short[2] . $short[2] . $short[3] . $short[3];
        }

        return preg_match('/^#[0-9a-f]{6}$/', $color) === 1 ? $color : $default;
    }

    private static function text(mixed $text, int $limit): string
    {
        if (! is_scalar($text)) {
            return '';
        }

        // Only real tags go: strip_tags() would also eat "<5 days". Output is escaped anyway.
        $plain = (string) preg_replace('~</?[a-z][^<>]*>~i', '', (string) $text);

        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $plain)), 0, $limit, 'UTF-8');
    }

    /** A web, mail, phone or site link, an empty string for anything else. */
    public static function link(mixed $link): string
    {
        $link = is_string($link) ? trim($link) : '';

        return preg_match('~^(https?://|mailto:|tel:|/|#)[^\s<>"\']*$~i', $link) === 1 ? $link : '';
    }
}
