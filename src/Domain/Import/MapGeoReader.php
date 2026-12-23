<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Import;

use Fluko\Maps\Domain\Geo\Coordinates;
use Fluko\Maps\Domain\Geo\Geography;
use Fluko\Maps\Domain\Geo\RegionFinder;
use Fluko\Maps\Domain\Map\HintText;
use Fluko\Maps\Domain\Map\MapSettings;

defined('ABSPATH') || exit;

/**
 * Turns the saved settings of a MapGeo map into ours. Only the stored data is
 * read, so MapGeo itself may be switched off or gone.
 */
final class MapGeoReader
{
    /** Names of their maps without the "Low", "High" or "Ultra" at the end. */
    private const MAPS = [
        'world' => 'world',
        'worldGreatLakes' => 'world',
        'worldChina' => 'world',
        'worldIndia' => 'world',
        'worldMorocco' => 'world',
        'worldRussia' => 'world',
        'region/world/europe' => 'europe',
        'usa' => 'us',
        'usaAlbers' => 'us',
        'usaTerritories' => 'us',
        'usaTerritories2' => 'us',
        'canada' => 'ca',
        'uk' => 'gb',
        'ukCountries' => 'gb',
        'germany' => 'de',
        'austria' => 'at',
        'switzerland' => 'ch',
        'france' => 'fr',
        'italy' => 'it',
        'spain' => 'es',
        'spain2' => 'es',
        'poland' => 'pl',
        'netherlands' => 'nl',
        'ukraine' => 'ua',
        'franceDepartments' => 'frdepartments',
        'italyProvinces' => 'itprovinces',
        'spainProvinces' => 'esprovinces',
        'australia' => 'au',
        'newZealand' => 'nz',
        'brazil' => 'br',
        'mexico' => 'mx',
        'japan' => 'jp',
        'southAfrica' => 'za',
        'ireland' => 'ie',
        'belgium' => 'be',
        'denmark' => 'dk',
        'sweden' => 'se',
        'czechia' => 'cz',
        'czechRepublic' => 'cz',
        'romania' => 'ro',
        'portugal' => 'pt',
        'andorra' => 'ad',
        'uae' => 'ae',
        'antiguaBarbuda' => 'ag',
        'albania' => 'al',
        'armenia' => 'am',
        'argentina' => 'ar',
        'bosniaHerzegovina' => 'ba',
        'barbados' => 'bb',
        'bulgaria' => 'bg',
        'benin' => 'bj',
        'bruneiDarussalam' => 'bn',
        'bolivia' => 'bo',
        'bhutan' => 'bt',
        'belarus' => 'by',
        'belize' => 'bz',
        'chile' => 'cl',
        'cameroon' => 'cm',
        'colombia' => 'co',
        'costaRica' => 'cr',
        'cuba' => 'cu',
        'capeVerde' => 'cv',
        'djibouti' => 'dj',
        'dominica' => 'dm',
        'dominicanRepublic' => 'do',
        'ecuador' => 'ec',
        'egypt' => 'eg',
        'eritrea' => 'er',
        'finland' => 'fi',
        'gabon' => 'ga',
        'grenada' => 'gd',
        'gambia' => 'gm',
        'guinea' => 'gn',
        'greece' => 'gr',
        'guatemala' => 'gt',
        'guineaBissau' => 'gw',
        'guyana' => 'gy',
        'honduras' => 'hn',
        'croatia' => 'hr',
        'haiti' => 'ht',
        'hungary' => 'hu',
        'iraq' => 'iq',
        'iceland' => 'is',
        'jamaica' => 'jm',
        'jordan' => 'jo',
        'southKorea' => 'kr',
        'kuwait' => 'kw',
        'liechtenstein' => 'li',
        'sriLanka' => 'lk',
        'lesotho' => 'ls',
        'lithuania' => 'lt',
        'madagascarProvince' => 'mg',
        'mongolia' => 'mn',
        'malta' => 'mt',
        'malaysia' => 'my',
        'niger' => 'ne',
        'nigeria' => 'ng',
        'nicaragua' => 'ni',
        'peru' => 'pe',
        'paraguay' => 'py',
        'rwanda' => 'rw',
        'saudiArabia' => 'sa',
        'singapore' => 'sg',
        'slovakia' => 'sk',
        'senegal' => 'sn',
        'suriname' => 'sr',
        'elSalvador' => 'sv',
        'eswatini' => 'sz',
        'togo' => 'tg',
        'thailand' => 'th',
        'turkey' => 'tr',
        'uruguay' => 'uy',
        'uzbekistan' => 'uz',
        'saintVincent' => 'vc',
        'venezuela' => 've',
        'zambia' => 'zm',
        'zimbabwe' => 'zw',
    ];

    /** World maps drawn from the point of view of one country. */
    private const OTHER_BORDERS = ['worldChina', 'worldIndia', 'worldMorocco', 'worldRussia'];

    /**
     * Their codes of English regions are the old European ones, and their
     * Sardinia has the five provinces of 2016 to 2025.
     */
    private const CODES = [
        'GB-UKC' => ['E12000001'],
        'GB-UKD' => ['E12000002'],
        'GB-UKE' => ['E12000003'],
        'GB-UKF' => ['E12000004'],
        'GB-UKG' => ['E12000005'],
        'GB-UKH' => ['E12000006'],
        'GB-UKI' => ['E12000007'],
        'GB-UKJ' => ['E12000008'],
        'GB-UKK' => ['E12000009'],
        'GB-ENG' => ['E12000001', 'E12000002', 'E12000003', 'E12000004', 'E12000005', 'E12000006', 'E12000007', 'E12000008', 'E12000009'],
        'IT-SS' => ['IT-SS', 'IT-OT'],
        'IT-NU' => ['IT-NU', 'IT-OG'],
        'IT-SU' => ['IT-SU', 'IT-VS'],
    ];

    private const REGION_COLOR = '#99d8c9';
    private const EMPTY_COLOR = '#e0e0e0';

    /** Their default width, the same as no limit. */
    private const NO_LIMIT = 2000;

    /** @var array<string, array<string, mixed>> */
    private array $rows = [];

    private bool $isNewTab = false;
    private bool $isSameTab = false;

    /**
     * @param array<array-key, mixed> $info    The "map_info" field of a MapGeo map.
     * @param \Closure(string): int   $picture Finds a picture of the media library by its address.
     */
    private function __construct(
        private readonly array $info,
        private readonly Geography $map,
        private readonly RegionFinder $finder,
        private readonly ImportReading $reading,
        private readonly \Closure $picture,
    ) {}

    /**
     * Code of our map for theirs; null when there is none.
     *
     * @param array<array-key, mixed> $info
     */
    public static function geography(array $info): ?string
    {
        return self::MAPS[self::mapName($info)] ?? null;
    }

    /**
     * @param array<array-key, mixed> $info
     * @param callable(string): int   $picture
     */
    public static function read(array $info, ?Geography $map, callable $picture): ImportReading
    {
        $reading = new ImportReading();

        if ($map !== null) {
            (new self($info, $map, new RegionFinder($map), $reading, $picture(...)))->convert();
        }

        return $reading;
    }

    /**
     * @param array<array-key, mixed> $info
     */
    private static function mapName(array $info): string
    {
        return (string) preg_replace('/(Low|High|Ultra)$/', '', self::string($info['map'] ?? ''));
    }

    private function convert(): void
    {
        $defaults = self::list($this->info['regionDefaults'] ?? null);
        $visual = self::list($this->info['visual'] ?? null);
        $regionColor = $this->color($defaults['fill'] ?? '', self::REGION_COLOR);
        $heat = $this->heat();

        foreach (self::list($this->info['regions'] ?? null) as $region) {
            if (is_array($region)) {
                $this->region($region, $defaults, $regionColor, $heat);
            }
        }

        if ($this->isNewTab && $this->isSameTab) {
            $this->reading->note(ImportReading::MIXED_TABS);
        }

        $markers = $this->markers();
        $labels = $this->labels();
        $this->noteLosses();
        $width = self::number($visual['maxWidth'] ?? null) ?? 0.0;

        $this->reading->settings = MapSettings::fromArray([
            'map' => $this->map->id,
            'regions' => $this->rows,
            'markers' => $markers['list'],
            'marker_color' => $markers['color'],
            'marker_shape' => $markers['isPin'] ? MapSettings::PIN : MapSettings::DOT,
            'region_color' => $regionColor,
            'empty_color' => $this->color($defaults['inactiveColor'] ?? '', self::EMPTY_COLOR),
            'border_color' => $this->color($visual['borderColor'] ?? '', '#ffffff'),
            'new_tab' => $this->isNewTab,
            'max_width' => $width < self::NO_LIMIT ? (int) $width : 0,
        ] + $labels + $heat['settings']);
    }

    /**
     * @param array<array-key, mixed>                                                                                         $region
     * @param array<array-key, mixed>                                                                                         $defaults
     * @param array{isOn: bool, ranges: list<array{from: float, color: string, name: string}>, settings: array<string, mixed>} $heat
     */
    private function region(array $region, array $defaults, string $regionColor, array $heat): void
    {
        $codes = $this->codes($region);

        // Without the paid version the field is missing and the defaults apply.
        $isOwn = self::string($region['useDefaults'] ?? '1') !== '1';
        $color = $isOwn ? $this->color($region['fill'] ?? '', $regionColor, $codes[0] ?? '') : $regionColor;
        $value = $heat['isOn'] ? self::number($region['value'] ?? null) : null;

        $group = '';

        // A heat map paints over the colours of regions.
        if ($heat['isOn']) {
            $color = $regionColor;

            foreach ($heat['ranges'] as $range) {
                $group = $value !== null && $value >= $range['from'] ? $range['name'] : $group;
            }
        }

        $action = self::string($isOwn && ! empty($region['action']) ? $region['action'] : $defaults['action'] ?? '');

        foreach ($codes as $code) {
            if (isset($this->rows[$code])) {
                $this->reading->note(ImportReading::REPEATED_REGION, $code);
            }

            $this->rows[$code] = [
                'value' => $value,
                // A value below all ranges must not get a colour of ours.
                'color' => $color === $regionColor && ($heat['ranges'] === [] || $value === null || $group !== '') ? '' : $color,
                'group' => $group,
                'text' => $this->hint($region, [...array_values($this->map->regions[$code]['n']), self::string($region['name'] ?? '')], $code),
                'link' => $this->link($region, $action, $code),
                'image' => $this->image($region),
            ];
        }
    }

    /**
     * Texts on the regions, a feature of their paid version.
     *
     * @return array<string, mixed>
     */
    private function labels(): array
    {
        $labels = self::list($this->info['regionLabels'] ?? null);
        $source = trim(self::string($labels['source'] ?? ''), '{} ');
        $source = $source === 'custom' ? trim(self::string($labels['customSource'] ?? '')) : $source;
        $kind = [
            'code' => MapSettings::LABELS_CODE,
            'id' => MapSettings::LABELS_CODE,
            'name' => MapSettings::LABELS_NAME,
            'value' => MapSettings::LABELS_VALUE,
        ][$source] ?? null;

        if ($kind === null) {
            if ($source !== '') {
                $this->reading->note(ImportReading::LABEL_SOURCE);
            }

            return [];
        }

        return ['labels' => $kind, 'labels_all' => ! self::isOn($labels['activeOnly'] ?? '')];
    }

    /**
     * Markers of all three kinds. Round ones stay dots, icons and pictures
     * become pins.
     *
     * @return array{list: list<array<string, mixed>>, color: string, isPin: bool}
     */
    private function markers(): array
    {
        $common = $this->color(self::list($this->info['markerDefaults'] ?? null)['fill'] ?? '', '');
        $list = [];
        $pictures = 0;

        foreach (['roundMarkers' => 'markerDefaults', 'iconMarkers' => 'iconMarkerDefaults', 'imageMarkers' => 'imageMarkerDefaults'] as $kind => $defaults) {
            $defaults = self::list($this->info[$defaults] ?? null);

            foreach (self::list($this->info[$kind] ?? null) as $marker) {
                if (! is_array($marker)) {
                    continue;
                }

                $spot = self::list($marker['coordinates'] ?? null);
                $place = Coordinates::pair(self::number($spot['latitude'] ?? null), self::number($spot['longitude'] ?? null));
                $title = trim(self::string($marker['id'] ?? ''));
                $isOwn = self::string($marker['useDefaults'] ?? '1') !== '1';
                $action = self::string($isOwn && ! empty($marker['action']) ? $marker['action'] : $defaults['action'] ?? '');

                if ($place === null || $this->map->point($place['lat'], $place['lon']) === null) {
                    $this->reading->note(ImportReading::MARKER_PLACE, $title);
                }

                $pictures += $kind === 'roundMarkers' ? 0 : 1;
                $list[] = [
                    'title' => $title,
                    'text' => $this->hint($marker, [$title], $title),
                    'link' => $this->link($marker, $action, $title),
                    'image' => $this->image($marker),
                    'color' => $this->color($isOwn ? $marker['fill'] ?? '' : $defaults['fill'] ?? '', ''),
                    'lat' => $place['lat'] ?? null,
                    'lon' => $place['lon'] ?? null,
                ];
            }
        }

        $this->reading->count(ImportReading::MARKER_PICTURES, $pictures);

        foreach ($list as $i => $marker) {
            $list[$i]['color'] = $marker['color'] === $common ? '' : $marker['color'];
        }

        return ['list' => $list, 'color' => $common, 'isPin' => $list === [] || $pictures > 0];
    }

    /**
     * Regions of one entry: several codes with commas make a group.
     *
     * @param array<array-key, mixed> $region
     *
     * @return list<string>
     */
    private function codes(array $region): array
    {
        $id = trim(self::string($region['id'] ?? ''));
        $name = trim(self::string($region['name'] ?? ''));
        $parts = array_values(array_filter(array_map('trim', explode(',', $id)), static fn(string $part): bool => $part !== ''));
        $codes = [];

        if ($parts === [] && $name === '') {
            return [];
        }

        foreach ($parts === [] ? [$name] : $parts as $part) {
            $found = self::CODES[strtoupper($part)] ?? [];

            if ($found === [] || ! isset($this->map->regions[$found[0]])) {
                // The name of a group says nothing about its parts.
                $code = $this->finder->find($part) ?? (count($parts) === 1 ? $this->finder->find($name) : null);
                $found = $code === null ? [] : [$code];
            }

            if ($found === []) {
                $this->reading->note(ImportReading::UNKNOWN_REGION, $name !== '' && $name !== $part && count($parts) === 1 ? $name . ' (' . $part . ')' : $part);
            }

            array_push($codes, ...$found);
        }

        if (count($parts) > 1) {
            $this->reading->note(ImportReading::GROUPS);
        }

        return array_values(array_unique($codes));
    }

    /**
     * Text of a hint in our marks and without the name, which
     * our hints always start with.
     *
     * @param array<array-key, mixed> $region A region or a marker.
     * @param list<string>            $names  Its names, the hint may repeat one.
     */
    private function hint(array $region, array $names, string $code): string
    {
        $html = self::string($region['tooltipContent'] ?? '');

        if (preg_match('~<(picture|video|audio|iframe|table|button|form|svg|script)\b~i', $html) === 1 || (stripos($html, '<img') !== false && $this->image($region) === 0)) {
            $this->reading->note(ImportReading::HINT_MEDIA, $code);
        }

        $html = (string) preg_replace('~<(script|style)\b.*?</\1>~is', '', $html);
        // What our hints can show stays.
        $html = (string) preg_replace('~<a\b[^<>]*?\shref=["\']([^"\'()\s]+)["\'][^<>]*>([^<>]+)</a>~i', '[$2]($1)', $html);
        $html = (string) preg_replace(['~<(strong|b)>([^<>]+)</\1>~i', '~<(em|i)>([^<>]+)</\1>~i'], ['**$2**', '*$2*'], $html);
        $html = (string) preg_replace('~<br\s*/?>|</?(p|div|li|h[1-6]|tr)\b[^<>]*>~i', "\n", $html);
        $plain = html_entity_decode((string) preg_replace('~</?[a-z][^<>]*>~i', '', $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $names = array_filter(array_map('trim', $names));
        $text = '';

        foreach (preg_split('/\R/u', $plain) ?: [] as $line) {
            $line = trim((string) preg_replace('/\s+/u', ' ', $line));

            if ($text === '') {
                $line = self::withoutName($line, $names);
            }

            if ($line !== '') {
                $text .= ($text === '' ? '' : "\n") . $line;
            }
        }

        if (mb_strlen($text, 'UTF-8') > HintText::LIMIT) {
            $this->reading->note(ImportReading::HINT_CUT, $code);
        }

        return $text;
    }

    /**
     * The first picture of a hint, when it lies on this site.
     *
     * @param array<array-key, mixed> $region A region or a marker.
     */
    private function image(array $region): int
    {
        return preg_match('~<img\b[^<>]*?\ssrc=["\']([^"\']+)["\']~i', self::string($region['tooltipContent'] ?? ''), $match) === 1
            ? ($this->picture)(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'))
            : 0;
    }

    /**
     * @param array<array-key, string> $names
     */
    private static function withoutName(string $line, array $names): string
    {
        foreach ($names as $name) {
            if (RegionFinder::key($line) === RegionFinder::key($name)) {
                return '';
            }

            // "Germany: 5 dealers", but not "Germany and Austria".
            if (preg_match('/^' . preg_quote($name, '/') . '\s*[:|\x{2013}\x{2014}-]\s*(.+)$/iu', $line, $rest) === 1) {
                return $rest[1];
            }
        }

        return $line;
    }

    /**
     * @param array<array-key, mixed> $region
     */
    private function link(array $region, string $action, string $code): string
    {
        $content = trim(html_entity_decode(self::string($region['content'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        // Without an action nobody has ever seen the content.
        if ($content === '' || $action === '' || $action === 'none') {
            return '';
        }

        if ($action !== 'open_url' && $action !== 'open_url_new') {
            $this->reading->note(ImportReading::CLICK_CONTENT, $code);

            return '';
        }

        $link = MapSettings::link(str_replace(' ', '%20', $content));

        if ($link === '') {
            $this->reading->note(ImportReading::BAD_LINK, $code);

            return '';
        }

        $action === 'open_url_new' ? $this->isNewTab = true : $this->isSameTab = true;

        return $link;
    }

    /**
     * Colours by value, a feature of their paid version: either a gradient or
     * a list of "from this number on" rules.
     *
     * @return array{isOn: bool, ranges: list<array{from: float, color: string, name: string}>, settings: array<string, mixed>}
     */
    private function heat(): array
    {
        $heat = self::list($this->info['heatMapRegions'] ?? null);
        $off = ['isOn' => false, 'ranges' => [], 'settings' => []];

        if (! self::isOn($heat['enabled'] ?? '')) {
            return $off;
        }

        if (self::string($heat['source'] ?? '') !== 'value') {
            $this->reading->note(ImportReading::COLOR_SOURCE);

            return $off;
        }

        if (self::string($heat['type'] ?? '') !== 'range') {
            return ['isOn' => true, 'ranges' => [], 'settings' => [
                'from_color' => $this->color($heat['minColor'] ?? '', ''),
                'to_color' => $this->color($heat['maxColor'] ?? '', ''),
                'steps' => 7,
                'legend' => self::isOn($heat['legend'] ?? ''),
            ]];
        }

        $ranges = [];

        foreach (self::list($heat['range'] ?? null) as $rule) {
            $from = is_array($rule) ? self::number($rule['rule'] ?? null) : null;

            if (is_array($rule) && $from !== null) {
                $ranges[] = ['from' => $from, 'color' => $this->color($rule['fill'] ?? '', self::REGION_COLOR), 'name' => ''];
            }
        }

        usort($ranges, static fn(array $a, array $b): int => $a['from'] <=> $b['from']);
        $this->reading->note(ImportReading::COLOR_RANGES);

        // Ranges become groups, their names say the same in any language.
        foreach ($ranges as $i => $range) {
            $next = $ranges[$i + 1]['from'] ?? null;
            $ranges[$i]['name'] = $next === null ? $range['from'] . '+' : $range['from'] . ' ... ' . $next;
        }

        return ['isOn' => true, 'ranges' => $ranges, 'settings' => [
            'groups' => array_map(static fn(array $range): array => ['name' => $range['name'], 'color' => $range['color']], $ranges),
            'legend' => self::isOn($heat['legend'] ?? ''),
        ]];
    }

    private function noteLosses(): void
    {
        $info = $this->info;

        $this->reading->count(ImportReading::LABELS, count(self::list($info['labels'] ?? null)));
        $this->reading->count(ImportReading::LINES, count(self::list($info['lines'] ?? null)));
        $this->reading->count(ImportReading::OVERLAYS, count(array_filter(self::list($info['overlay'] ?? null))));

        foreach (['regionsDataSource', 'markersDataSource', 'iconMarkersDataSource', 'imageMarkersDataSource'] as $source) {
            if (self::isSource(self::list($info[$source] ?? null))) {
                $this->reading->note(ImportReading::DATA_SOURCE);
            }
        }

        if (self::isOn($info['drillDownOnClick'] ?? '')) {
            $this->reading->note(ImportReading::DRILL_DOWN);
        }

        if (trim(self::string($info['description'] ?? '')) !== '') {
            $this->reading->note(ImportReading::DESCRIPTION);
        }

        if (in_array(self::mapName($info), self::OTHER_BORDERS, true)) {
            $this->reading->note(ImportReading::OTHER_BORDERS);
        }

        if ($this->hidesRegions()) {
            $this->reading->note(ImportReading::HIDDEN_REGIONS);
        }
    }

    /** Whether the map left out regions that ours will show. */
    private function hidesRegions(): bool
    {
        if (self::isOn($this->info['onlyIncludeActive'] ?? '') || trim(self::string($this->info['include'] ?? '')) !== '') {
            return true;
        }

        foreach (explode(',', self::string($this->info['exclude'] ?? '')) as $code) {
            if ($this->finder->find($code) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * An outside table fills the map. Its key stays where it is.
     *
     * @param array<array-key, mixed> $source
     */
    private static function isSource(array $source): bool
    {
        if (isset($source['enabled'])) {
            return self::isOn($source['enabled']);
        }

        return array_filter($source, static fn(mixed $value): bool => is_string($value) && trim($value) !== '' && $value !== '0') !== [];
    }

    private function color(mixed $color, string $default, string $region = ''): string
    {
        $text = strtolower(trim(self::string($color)));

        if ($text === '' || $text === 'transparent') {
            return $default;
        }

        if (preg_match('/^rgba?\(\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})\b[^)]*\)$/', $text, $rgb) === 1) {
            $text = sprintf('#%02x%02x%02x', min(255, (int) $rgb[1]), min(255, (int) $rgb[2]), min(255, (int) $rgb[3]));
        } elseif (preg_match('/^#[0-9a-f]{8}$/', $text) === 1) {
            $text = substr($text, 0, 7);
        }

        $hex = MapSettings::color($text);

        if ($hex === '') {
            $this->reading->note(ImportReading::BAD_COLOR, $region);
        }

        return $hex !== '' ? $hex : $default;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function list(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private static function isOn(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true'], true);
    }
}
