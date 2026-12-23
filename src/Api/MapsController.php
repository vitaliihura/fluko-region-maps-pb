<?php

declare(strict_types=1);

namespace Fluko\Maps\Api;

use Fluko\Maps\Admin\SheetText;
use Fluko\Maps\Domain\Geo\Geography;
use Fluko\Maps\Domain\Geo\RegionFinder;
use Fluko\Maps\Domain\Map\MapSettings;
use Fluko\Maps\Domain\Map\MarkerReading;
use Fluko\Maps\Domain\Map\MarkerTable;
use Fluko\Maps\Domain\Map\RegionTable;
use Fluko\Maps\Domain\Map\TableReading;
use Fluko\Maps\Frontend\MapView;
use Fluko\Maps\Infrastructure\Maps\MapCatalogue;
use Fluko\Maps\Infrastructure\Maps\MapStore;
use Fluko\Maps\Infrastructure\Maps\MapUsage;
use Fluko\Maps\Infrastructure\Maps\Pictures;
use Fluko\Maps\Infrastructure\Sheets\SheetReader;
use Fluko\Maps\Kernel\Hooks;
use Fluko\Maps\Kernel\Module;
use Fluko\Maps\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Requests of the map editor. Colours, the legend and the table are made here
 * by the code that draws the map on the site, so the editor cannot differ.
 */
final class MapsController implements Module
{
    private const PROBLEMS_SHOWN = 50;
    private const CSV_LIMIT = MB_IN_BYTES;

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly MapStore $store,
        private readonly MapCatalogue $catalogue,
        private readonly MapView $view,
        private readonly SheetReader $sheets,
        private readonly MapUsage $usage,
        private readonly Pictures $pictures,
    ) {}

    public function register(): void
    {
        $this->hooks->action('rest_api_init', [$this, 'registerRoutes'], 10, 0);
    }

    public function registerRoutes(): void
    {
        $routes = [
            '/maps/(?P<id>\d+)' => 'save',
            '/preview' => 'preview',
            '/table/read' => 'readTable',
            '/table/write' => 'writeTable',
            '/markers/read' => 'readMarkers',
            '/markers/write' => 'writeMarkers',
            '/sheets/read' => 'readSheets',
        ];

        foreach ($routes as $route => $method) {
            register_rest_route(StatusController::NAMESPACE, $route, [
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => [$this, $method],
                'permission_callback' => fn(): bool => current_user_can($this->info->capability),
                'args' => ['settings' => ['type' => 'object', 'required' => true]],
            ]);
        }
    }

    /**
     * @param \WP_REST_Request<array<string, mixed>> $request
     */
    public function save(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $id = (int) $request['id'];
        $saved = $this->store->find($id);

        if ($saved === null) {
            return new \WP_Error('fluko_maps_gone', __('This map was deleted or moved to the trash.', 'fluko-region-maps'), ['status' => 404]);
        }

        if ((string) $request['version'] !== $this->store->version($id) && empty($request['overwrite'])) {
            return new \WP_Error('fluko_maps_conflict', __('The map was changed in another window. Save anyway and replace those changes?', 'fluko-region-maps'), ['status' => 409]);
        }

        // The map of a saved record stays: other outlines have other regions.
        $settings = MapSettings::fromArray(['map' => $saved->map] + $this->settings($request)->toArray());
        $title = sanitize_text_field((string) $request['title']);

        if ($title === '') {
            return new \WP_Error('fluko_maps_title', __('Enter a name.', 'fluko-region-maps'), ['status' => 400]);
        }

        if ($this->store->save($title, $settings, $id) === 0) {
            return new \WP_Error('fluko_maps_failed', __('WordPress could not save the map.', 'fluko-region-maps'), ['status' => 500]);
        }

        $this->usage->clearCaches($id);

        return new \WP_REST_Response(['version' => $this->store->version($id)] + $this->look($settings));
    }

    /**
     * @param \WP_REST_Request<array<string, mixed>> $request
     */
    public function preview(\WP_REST_Request $request): \WP_REST_Response
    {
        return new \WP_REST_Response($this->look($this->settings($request)));
    }

    /**
     * Reads a table and says what it would change; the editor applies it.
     *
     * @param \WP_REST_Request<array<string, mixed>> $request
     */
    public function readTable(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $settings = $this->settings($request);
        $map = $this->catalogue->get($settings->map);
        $csv = self::csv($request);

        if ($map === null || $csv === null) {
            return self::unreadable();
        }

        $reading = RegionTable::read($csv, new RegionFinder($map), $this->pictures->find(...));
        $changed = MapSettings::fromArray(['regions' => $reading->applyTo($settings->regions, ! empty($request['replace']))] + $settings->toArray());
        $before = array_keys($settings->regions);
        $after = array_keys($changed->regions);

        return new \WP_REST_Response([
            'regions' => (object) $changed->regions,
            'groups' => $changed->groups,
            'images' => (object) $this->pictures->thumbnails($changed->images()),
            'found' => count($reading->rows),
            'facts' => [
                ['label' => __('Regions found in the file', 'fluko-region-maps'), 'value' => number_format_i18n(count($reading->rows))],
                ['label' => __('New on the map', 'fluko-region-maps'), 'value' => number_format_i18n(count(array_diff($after, $before)))],
                ['label' => __('Removed from the map', 'fluko-region-maps'), 'value' => number_format_i18n(count(array_diff($before, $after)))],
                ['label' => __('Highlighted after that', 'fluko-region-maps'), 'value' => number_format_i18n(count($after))],
            ],
            'problems' => self::problems($reading),
        ] + $this->look($changed));
    }

    /**
     * @param \WP_REST_Request<array<string, mixed>> $request
     */
    public function writeTable(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $settings = $this->settings($request);
        $map = $this->catalogue->get($settings->map);

        if (! $map instanceof Geography) {
            return new \WP_Error('fluko_maps_map', __('Unknown map.', 'fluko-region-maps'), ['status' => 400]);
        }

        return new \WP_REST_Response(['csv' => RegionTable::write($map, $settings->regions, determine_locale(), self::isCommaDecimal(), $this->pictures->url(...))]);
    }

    /**
     * Reads a table of markers and says what it would change.
     *
     * @param \WP_REST_Request<array<string, mixed>> $request
     */
    public function readMarkers(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $settings = $this->settings($request);
        $map = $this->catalogue->get($settings->map);
        $csv = self::csv($request);

        if ($map === null || $csv === null) {
            return self::unreadable();
        }

        $reading = MarkerTable::read($csv, $this->pictures->find(...));
        $changed = MapSettings::fromArray(['markers' => $reading->applyTo($settings->markers, ! empty($request['replace']))] + $settings->toArray());
        $outside = count(array_filter(
            $changed->markers,
            static fn(array $marker): bool => $marker['lat'] !== null && $marker['lon'] !== null && $map->point($marker['lat'], $marker['lon']) === null,
        ));

        return new \WP_REST_Response([
            'markers' => $changed->markers,
            'groups' => $changed->groups,
            'images' => (object) $this->pictures->thumbnails($changed->images()),
            'found' => count($reading->markers),
            'facts' => [
                ['label' => __('Markers found in the file', 'fluko-region-maps'), 'value' => number_format_i18n(count($reading->markers))],
                ['label' => __('Outside this map', 'fluko-region-maps'), 'value' => number_format_i18n($outside)],
                ['label' => __('Markers after that', 'fluko-region-maps'), 'value' => number_format_i18n(count($changed->markers))],
            ],
            'problems' => self::problems($reading),
        ]);
    }

    /**
     * @param \WP_REST_Request<array<string, mixed>> $request
     */
    public function writeMarkers(\WP_REST_Request $request): \WP_REST_Response
    {
        return new \WP_REST_Response(['csv' => MarkerTable::write($this->settings($request)->markers, self::isCommaDecimal(), $this->pictures->url(...))]);
    }

    /**
     * Asks Google for the sheets of the map as it is in the editor. The
     * answer goes to the editor, nothing is saved.
     *
     * @param \WP_REST_Request<array<string, mixed>> $request
     */
    public function readSheets(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $settings = $this->settings($request);
        $map = $this->catalogue->get($settings->map);

        if ($map === null || ! $settings->hasSheets()) {
            return new \WP_Error('fluko_maps_sheet', __('Paste a link to a Google sheet first.', 'fluko-region-maps'), ['status' => 400]);
        }

        $result = $this->sheets->read($settings, $map);
        $changed = $result->applyTo($settings);
        $facts = [];
        $problems = [];

        foreach ($result->problems as $part => $problem) {
            $problems[] = SheetText::partProblem($part, $problem);
        }

        if ($result->regions !== null) {
            $facts[] = ['label' => __('Regions found in the sheet', 'fluko-region-maps'), 'value' => number_format_i18n(count($result->regions->rows))];
            array_push($problems, ...self::problems($result->regions));
        }

        if ($result->markers !== null) {
            $facts[] = ['label' => __('Markers found in the sheet', 'fluko-region-maps'), 'value' => number_format_i18n(count($result->markers->markers))];
            array_push($problems, ...self::problems($result->markers));
        }

        return new \WP_REST_Response([
            'regions' => (object) $changed->regions,
            'groups' => $changed->groups,
            'images' => (object) $this->pictures->thumbnails($changed->images()),
            'markers' => $changed->markers,
            'found' => count($result->regions->rows ?? []) + count($result->markers->markers ?? []),
            'facts' => $facts,
            'problems' => $problems,
        ] + $this->look($changed));
    }

    /**
     * What the editor redraws: colours by region, labels and the legend.
     *
     * @return array{colors: object, labels: list<array<string, mixed>>, legend: list<array{color: string, label: string}>}
     */
    public function look(MapSettings $settings): array
    {
        $map = $this->catalogue->get($settings->map);

        return [
            'colors' => (object) $settings->colors(),
            'labels' => $map === null ? [] : $this->view->labels($map, $settings),
            'legend' => $settings->legend ? $this->view->legend($settings) : [],
        ];
    }

    /**
     * @param \WP_REST_Request<array<string, mixed>> $request
     */
    private function settings(\WP_REST_Request $request): MapSettings
    {
        $settings = MapSettings::fromArray((array) $request['settings']);
        $map = $this->catalogue->get($settings->map);

        return $map === null ? $settings : $settings->onlyRegions($map->regions);
    }

    /**
     * Text of an uploaded table, null when it is too large or not UTF-8.
     *
     * @param \WP_REST_Request<array<string, mixed>> $request
     */
    private static function csv(\WP_REST_Request $request): ?string
    {
        $csv = is_string($request['csv']) ? $request['csv'] : '';

        return strlen($csv) <= self::CSV_LIMIT && mb_check_encoding($csv, 'UTF-8') ? $csv : null;
    }

    private static function unreadable(): \WP_Error
    {
        return new \WP_Error('fluko_maps_csv', __('This file cannot be read. Save the table as CSV and try again.', 'fluko-region-maps'), ['status' => 400]);
    }

    private static function isCommaDecimal(): bool
    {
        return str_contains(number_format_i18n(0.5, 1), ',');
    }

    /**
     * Sentences about the lines that could not be read.
     *
     * @return list<string>
     */
    private static function problems(TableReading|MarkerReading $reading): array
    {
        $problems = array_map(self::explain(...), array_slice($reading->problems, 0, self::PROBLEMS_SHOWN));
        $hidden = count($reading->problems) - count($problems);

        if ($hidden > 0) {
            /* translators: %d: number of lines. */
            $problems[] = sprintf(_n('And %d more line.', 'And %d more lines.', $hidden, 'fluko-region-maps'), $hidden);
        }

        if ($reading->unused !== []) {
            /* translators: %s: names of columns, separated by commas. */
            array_unshift($problems, sprintf(__('Columns that are not used: %s.', 'fluko-region-maps'), implode(', ', array_slice($reading->unused, 0, 10))));
        }

        return $problems;
    }

    /**
     * @param array{line: int, problem: string, text: string} $problem
     */
    private static function explain(array $problem): string
    {
        $text = match ($problem['problem']) {
            /* translators: 1: line number, 2: text of the cell. */
            TableReading::UNKNOWN_REGION => __('Line %1$d: there is no region "%2$s" on this map, the line is skipped.', 'fluko-region-maps'),
            /* translators: 1: line number, 2: text of the cell. */
            TableReading::REPEATED_REGION => __('Line %1$d: "%2$s" is in the file twice, the last line counts.', 'fluko-region-maps'),
            /* translators: 1: line number, 2: text of the cell. */
            TableReading::BAD_NUMBER => __('Line %1$d: "%2$s" is not a number, the value stays as it was.', 'fluko-region-maps'),
            /* translators: 1: line number, 2: text of the cell. */
            TableReading::BAD_COLOR => __('Line %1$d: "%2$s" is not a color like #ff8800, the color stays as it was.', 'fluko-region-maps'),
            /* translators: 1: line number, 2: text of the cell. */
            TableReading::BAD_IMAGE => __('Line %1$d: "%2$s" is not a picture from the media library of this site.', 'fluko-region-maps'),
            /* translators: 1: line number, 2: text of the cell. */
            TableReading::BAD_LINK => __('Line %1$d: "%2$s" is not a link, it should start with https:// or /.', 'fluko-region-maps'),
            /* translators: 1: line number, 2: text of the cell. */
            MarkerReading::BAD_PLACE => __('Line %1$d: "%2$s" is not a latitude and longitude, the marker gets no place.', 'fluko-region-maps'),
            /* translators: 1: line number, 2: name of the marker. */
            MarkerReading::NO_PLACE => __('Line %1$d: "%2$s" has no latitude and longitude, set its place on the map.', 'fluko-region-maps'),
            /* translators: %1$d: line number. */
            default => __('Line %1$d: the region is not named, the line is skipped.', 'fluko-region-maps'),
        };

        return sprintf($text, $problem['line'], $problem['text']);
    }
}
