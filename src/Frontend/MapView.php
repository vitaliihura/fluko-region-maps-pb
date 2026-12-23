<?php

declare(strict_types=1);

namespace Fluko\Maps\Frontend;

use Fluko\Maps\Domain\Geo\Geography;
use Fluko\Maps\Domain\Geo\RegionFinder;
use Fluko\Maps\Domain\Map\HintText;
use Fluko\Maps\Domain\Map\MapSettings;
use Fluko\Maps\Extension\PublicHooks;
use Fluko\Maps\Infrastructure\Maps\MapCatalogue;
use Fluko\Maps\Infrastructure\Maps\MapStore;

defined('ABSPATH') || exit;

/**
 * Prepares a map for the template: one drawing per call, complete on its own.
 * Maps never share outlines, because plugins render post content more than
 * once and a shared outline could sit in the copy nobody sees.
 */
final class MapView
{
    /** Pins and labels keep their size on the screen; the script knows the real width, this is for the first moment. */
    private const USUAL_WIDTH = 800;

    public function __construct(
        private readonly MapStore $store,
        private readonly MapCatalogue $catalogue,
        private readonly TemplateLoader $templates,
    ) {}

    /** The map as HTML, an empty string when it does not exist. */
    public function render(int $id): string
    {
        $settings = $this->store->find($id);

        if ($settings === null) {
            return '';
        }

        $settings = PublicHooks::filter(
            PublicHooks::MAP,
            $settings->toArray(),
            static fn(mixed $result): ?array => is_array($result) ? $result : null,
            $id,
        );
        $settings = MapSettings::fromArray($settings);
        $map = $this->catalogue->get($settings->map);

        if ($map === null) {
            return '';
        }

        $settings = $settings->onlyRegions($map->regions);
        $regions = $this->regions($map, $settings, $id);

        $drawn = $this->markers($map, $settings, $id);

        return $this->templates->render('map', [
            'title' => get_the_title($id),
            'map' => $map,
            'settings' => $settings,
            'plain' => $this->plainOutlines($map, $regions),
            'regions' => $regions,
            'marker' => round($map->width / 170, 1),
            'labels' => $this->labels($map, $settings),
            'markers' => $drawn,
            'pixel' => round($map->width / self::USUAL_WIDTH, 2),
            'legend' => $settings->legend ? $this->legend($settings) : [],
            'groups' => $settings->filter ? self::filter($settings, $drawn) : [],
        ]);
    }

    /**
     * Regions with data, in the order of the list below the map.
     *
     * @return array<string, array{name: string, value: string, text: string, link: string, color: string, label: string, card: array{title: string, html: string, isOpen: bool}|null, d: string, x: float, y: float, small: bool}>
     */
    private function regions(Geography $map, MapSettings $settings, int $id): array
    {
        $colors = $settings->colors();
        $locale = determine_locale();
        $regions = [];
        $order = [];

        foreach ($settings->regions as $code => $row) {
            $code = (string) $code;
            $outline = $map->regions[$code];
            $name = $map->name($code, $locale);
            $value = $row['value'] === null ? '' : $this->number($row['value'], $settings->unit);
            $label = $value === ''
                ? $name
                /* translators: 1: region name, 2: its value with the unit. */
                : sprintf(__('%1$s: %2$s', 'fluko-region-maps'), $name, $value);
            // Colour alone must not carry the meaning. With a value it does not.
            $group = $value === '' ? $row['group'] : '';
            $card = self::card($label, $group, $row, $settings->newTab);
            $label = self::sentence($label, $group, HintText::plain($row['text']));

            $regions[$code] = [
                'name' => $name,
                'value' => $value,
                'text' => $row['text'],
                'link' => $row['link'],
                'color' => $colors[$code],
                'label' => PublicHooks::string(PublicHooks::REGION_LABEL, $label, null, $code, $id),
                'card' => $card,
                'd' => $outline['d'],
                'x' => (float) $outline['c'][0],
                'y' => (float) $outline['c'][1],
                'small' => ! empty($outline['s']),
            ];
            $order[$code] = [-($row['value'] ?? -INF), RegionFinder::key($name)];
        }

        uksort($regions, static fn(string $a, string $b): int => $order[$a] <=> $order[$b]);

        return $regions;
    }

    /**
     * Texts on the regions with their places. The script hides those that do
     * not fit; until then a rough count of the letters decides.
     *
     * @return list<array{text: string, color: string, x: float, y: float, room: float, fits: bool}>
     */
    public function labels(Geography $map, MapSettings $settings): array
    {
        $labels = [];

        if ($settings->labels === MapSettings::LABELS_NONE) {
            return $labels;
        }

        $colors = $settings->colors();
        $locale = determine_locale();
        $size = 12 * $map->width / self::USUAL_WIDTH;

        foreach ($map->regions as $code => $region) {
            $code = (string) $code;
            $row = $settings->regions[$code] ?? null;
            $text = match (true) {
                $row === null && ! $settings->labelsAll => '',
                $settings->labels === MapSettings::LABELS_NAME => $map->name($code, $locale),
                $settings->labels === MapSettings::LABELS_CODE => Geography::shortCode($code),
                default => ($row['value'] ?? null) === null ? '' : $this->number($row['value']),
            };

            if ($text === '' || ! isset($region['l'])) {
                continue;
            }

            $labels[] = [
                'text' => $text,
                'color' => MapSettings::textColor($colors[$code] ?? $settings->emptyColor),
                'x' => (float) $region['l'][0],
                'y' => (float) $region['l'][1],
                'room' => (float) $region['l'][2],
                'fits' => mb_strlen($text, 'UTF-8') * $size * 0.3 <= $region['l'][2],
            ];
        }

        return $labels;
    }

    /**
     * Markers the map can show, in the order of the owner.
     *
     * @return list<array{title: string, text: string, link: string, group: string, color: string, label: string, card: array{title: string, html: string, isOpen: bool}|null, x: float, y: float}>
     */
    private function markers(Geography $map, MapSettings $settings, int $id): array
    {
        $markers = [];
        $groups = $settings->groupColors();

        foreach ($settings->markers as $marker) {
            $point = $marker['lat'] === null || $marker['lon'] === null ? null : $map->point($marker['lat'], $marker['lon']);

            if ($point === null) {
                continue;
            }

            $card = self::card($marker['title'], $marker['group'], $marker, $settings->newTab);
            $label = self::sentence($marker['title'], $marker['group'], HintText::plain($marker['text']));
            $markers[] = [
                'title' => $marker['title'],
                'text' => $marker['text'],
                'link' => $marker['link'],
                'group' => $marker['group'],
                'color' => $marker['color'] !== '' ? $marker['color'] : $groups[$marker['group']] ?? $settings->markerColor,
                'label' => PublicHooks::string(PublicHooks::MARKER_LABEL, $label === '' ? __('Marker', 'fluko-region-maps') : $label, null, $marker, $id),
                'card' => $card,
                'x' => $point[0],
                'y' => $point[1],
            ];
        }

        return $markers;
    }

    /**
     * A hint with a picture or formatted text; null when a plain line says
     * everything. One with a picture or links opens on a click and stays.
     *
     * @param array{text: string, image: int, ...} $row
     *
     * @return array{title: string, html: string, isOpen: bool}|null
     */
    private static function card(string $title, string $group, array $row, bool $isNewTab): ?array
    {
        $image = $row['image'] > 0 ? wp_get_attachment_image($row['image'], 'medium', false, ['class' => 'fluko-maps-map__picture', 'loading' => 'lazy']) : '';

        if ($image === '' && ! HintText::isRich($row['text'])) {
            return null;
        }

        return [
            'title' => self::sentence($title, $group, ''),
            'html' => $image . ($row['text'] === '' ? '' : '<p>' . HintText::html($row['text'], $isNewTab) . '</p>'),
            'isOpen' => $image !== '' || HintText::hasLink($row['text']),
        ];
    }

    /** Parts of a hint; the group is left out when the text names it already. */
    private static function sentence(string $title, string $group, string $text): string
    {
        $isNamed = $group !== '' && mb_stripos($title . ' ' . $text, $group, 0, 'UTF-8') !== false;

        return implode('. ', array_filter([$title, $isNamed ? '' : $group, $text], static fn(string $part): bool => $part !== ''));
    }

    /**
     * Groups to filter the markers by, empty when there is nothing to choose.
     *
     * @param list<array{group: string, ...}> $markers
     *
     * @return list<array{name: string, color: string}>
     */
    private static function filter(MapSettings $settings, array $markers): array
    {
        $used = array_column($markers, 'group');
        $groups = array_values(array_filter($settings->groups, static fn(array $group): bool => in_array($group['name'], $used, true)));

        return count($groups) + (in_array('', $used, true) ? 1 : 0) > 1 ? $groups : [];
    }

    /**
     * Outlines of all other regions as one path: they carry no data, so
     * nothing has to tell them apart.
     *
     * @param array<string, mixed> $regions
     */
    private function plainOutlines(Geography $map, array $regions): string
    {
        return implode('', array_column(array_diff_key($map->regions, $regions), 'd'));
    }

    /**
     * Steps of the values and the groups with their labels.
     *
     * @return list<array{color: string, label: string, isMarkers: bool}> isMarkers: no region has this colour.
     */
    public function legend(MapSettings $settings): array
    {
        $legend = [];

        foreach ($settings->scale()?->legend() ?? [] as $step) {
            $legend[] = [
                'color' => $step['color'],
                'label' => $step['from'] === $step['to']
                    ? $this->number($step['from'], $settings->unit)
                    /* translators: 1: lower bound, 2: upper bound of a legend step. */
                    : sprintf(__('%1$s to %2$s', 'fluko-region-maps'), $this->number($step['from']), $this->number($step['to'], $settings->unit)),
                'isMarkers' => false,
            ];
        }

        $ofRegions = array_column($settings->regions, 'group');
        $ofMarkers = array_column($settings->markers, 'group');

        foreach ($settings->groups as ['name' => $name, 'color' => $color]) {
            $isMarkers = in_array($name, $ofMarkers, true) && ! in_array($name, $ofRegions, true);
            $legend[] = ['color' => $color, 'label' => $name, 'isMarkers' => $isMarkers];
        }

        return $legend;
    }

    private function number(float $value, string $unit = ''): string
    {
        $decimals = floor($value) === $value ? 0 : (abs($value) < 1 ? 2 : 1);

        return number_format_i18n($value, $decimals) . ($unit === '' ? '' : ' ' . $unit);
    }
}
