<?php

declare(strict_types=1);

namespace Fluko\Maps\Infrastructure\Maps;

use Fluko\Maps\Domain\Geo\Geography;
use Fluko\Maps\Domain\Map\MapSettings;
use Fluko\Maps\Kernel\Log\Logger;
use Fluko\Maps\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * The bundled maps and the outlines the owner uploaded. A file is read once per
 * request, the largest takes about a millisecond.
 */
final class MapCatalogue
{
    /** @var array<string, Geography|null> */
    private array $loaded = [];

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Logger $logger,
        private readonly OutlineStore $outlines,
    ) {}

    /**
     * Map codes with their names, own outlines last.
     *
     * @return array<string, string>
     */
    public function names(): array
    {
        return $this->bundled() + $this->outlines->titles();
    }

    /**
     * @return array<string, string>
     */
    private function bundled(): array
    {
        return [
            'world' => __('World', 'fluko-region-maps'),
            'europe' => __('Europe', 'fluko-region-maps'),
            'us' => __('United States', 'fluko-region-maps'),
            'ca' => __('Canada', 'fluko-region-maps'),
            'gb' => __('United Kingdom', 'fluko-region-maps'),
            'de' => __('Germany', 'fluko-region-maps'),
            'at' => __('Austria', 'fluko-region-maps'),
            'ch' => __('Switzerland', 'fluko-region-maps'),
            'fr' => __('France', 'fluko-region-maps'),
            'it' => __('Italy', 'fluko-region-maps'),
            'es' => __('Spain', 'fluko-region-maps'),
            'pl' => __('Poland', 'fluko-region-maps'),
            'nl' => __('Netherlands', 'fluko-region-maps'),
            'ua' => __('Ukraine', 'fluko-region-maps'),
            'frdepartments' => __('France, departments', 'fluko-region-maps'),
            'itprovinces' => __('Italy, provinces', 'fluko-region-maps'),
            'esprovinces' => __('Spain, provinces', 'fluko-region-maps'),
            'au' => __('Australia', 'fluko-region-maps'),
            'nz' => __('New Zealand', 'fluko-region-maps'),
            'br' => __('Brazil', 'fluko-region-maps'),
            'mx' => __('Mexico', 'fluko-region-maps'),
            'jp' => __('Japan', 'fluko-region-maps'),
            'za' => __('South Africa', 'fluko-region-maps'),
            'ie' => __('Ireland', 'fluko-region-maps'),
            'be' => __('Belgium', 'fluko-region-maps'),
            'dk' => __('Denmark', 'fluko-region-maps'),
            'se' => __('Sweden', 'fluko-region-maps'),
            'cz' => __('Czechia', 'fluko-region-maps'),
            'ro' => __('Romania', 'fluko-region-maps'),
            'pt' => __('Portugal', 'fluko-region-maps'),
            'ad' => __('Andorra', 'fluko-region-maps'),
            'ae' => __('United Arab Emirates', 'fluko-region-maps'),
            'ag' => __('Antigua and Barbuda', 'fluko-region-maps'),
            'al' => __('Albania', 'fluko-region-maps'),
            'am' => __('Armenia', 'fluko-region-maps'),
            'ar' => __('Argentina', 'fluko-region-maps'),
            'ba' => __('Bosnia and Herzegovina', 'fluko-region-maps'),
            'bb' => __('Barbados', 'fluko-region-maps'),
            'bg' => __('Bulgaria', 'fluko-region-maps'),
            'bj' => __('Benin', 'fluko-region-maps'),
            'bn' => __('Brunei', 'fluko-region-maps'),
            'bo' => __('Bolivia', 'fluko-region-maps'),
            'bt' => __('Bhutan', 'fluko-region-maps'),
            'by' => __('Belarus', 'fluko-region-maps'),
            'bz' => __('Belize', 'fluko-region-maps'),
            'cl' => __('Chile', 'fluko-region-maps'),
            'cm' => __('Cameroon', 'fluko-region-maps'),
            'co' => __('Colombia', 'fluko-region-maps'),
            'cr' => __('Costa Rica', 'fluko-region-maps'),
            'cu' => __('Cuba', 'fluko-region-maps'),
            'cv' => __('Cape Verde', 'fluko-region-maps'),
            'dj' => __('Djibouti', 'fluko-region-maps'),
            'dm' => __('Dominica', 'fluko-region-maps'),
            'do' => __('Dominican Republic', 'fluko-region-maps'),
            'ec' => __('Ecuador', 'fluko-region-maps'),
            'eg' => __('Egypt', 'fluko-region-maps'),
            'er' => __('Eritrea', 'fluko-region-maps'),
            'fi' => __('Finland', 'fluko-region-maps'),
            'ga' => __('Gabon', 'fluko-region-maps'),
            'gd' => __('Grenada', 'fluko-region-maps'),
            'gm' => __('Gambia', 'fluko-region-maps'),
            'gn' => __('Guinea', 'fluko-region-maps'),
            'gr' => __('Greece', 'fluko-region-maps'),
            'gt' => __('Guatemala', 'fluko-region-maps'),
            'gw' => __('Guinea-Bissau', 'fluko-region-maps'),
            'gy' => __('Guyana', 'fluko-region-maps'),
            'hn' => __('Honduras', 'fluko-region-maps'),
            'hr' => __('Croatia', 'fluko-region-maps'),
            'ht' => __('Haiti', 'fluko-region-maps'),
            'hu' => __('Hungary', 'fluko-region-maps'),
            'iq' => __('Iraq', 'fluko-region-maps'),
            'is' => __('Iceland', 'fluko-region-maps'),
            'jm' => __('Jamaica', 'fluko-region-maps'),
            'jo' => __('Jordan', 'fluko-region-maps'),
            'kr' => __('South Korea', 'fluko-region-maps'),
            'kw' => __('Kuwait', 'fluko-region-maps'),
            'li' => __('Liechtenstein', 'fluko-region-maps'),
            'lk' => __('Sri Lanka', 'fluko-region-maps'),
            'ls' => __('Lesotho', 'fluko-region-maps'),
            'lt' => __('Lithuania', 'fluko-region-maps'),
            'mg' => __('Madagascar', 'fluko-region-maps'),
            'mn' => __('Mongolia', 'fluko-region-maps'),
            'mt' => __('Malta', 'fluko-region-maps'),
            'my' => __('Malaysia', 'fluko-region-maps'),
            'ne' => __('Niger', 'fluko-region-maps'),
            'ng' => __('Nigeria', 'fluko-region-maps'),
            'ni' => __('Nicaragua', 'fluko-region-maps'),
            'pe' => __('Peru', 'fluko-region-maps'),
            'py' => __('Paraguay', 'fluko-region-maps'),
            'rw' => __('Rwanda', 'fluko-region-maps'),
            'sa' => __('Saudi Arabia', 'fluko-region-maps'),
            'sg' => __('Singapore', 'fluko-region-maps'),
            'sk' => __('Slovakia', 'fluko-region-maps'),
            'sn' => __('Senegal', 'fluko-region-maps'),
            'sr' => __('Suriname', 'fluko-region-maps'),
            'sv' => __('El Salvador', 'fluko-region-maps'),
            'sz' => __('Eswatini', 'fluko-region-maps'),
            'tg' => __('Togo', 'fluko-region-maps'),
            'th' => __('Thailand', 'fluko-region-maps'),
            'tr' => __('Türkiye', 'fluko-region-maps'),
            'uy' => __('Uruguay', 'fluko-region-maps'),
            'uz' => __('Uzbekistan', 'fluko-region-maps'),
            'vc' => __('Saint Vincent and Grenadines', 'fluko-region-maps'),
            've' => __('Venezuela', 'fluko-region-maps'),
            'zm' => __('Zambia', 'fluko-region-maps'),
            'zw' => __('Zimbabwe', 'fluko-region-maps'),
        ];
    }

    /**
     * The same list for people to choose from: own outlines and the two large
     * maps first, then countries by the alphabet of the admin language.
     *
     * @return array<string, string>
     */
    public function choices(): array
    {
        $names = $this->bundled();
        $first = array_intersect_key($names, ['world' => '', 'europe' => '']);
        $countries = array_diff_key($names, $first);
        $collator = class_exists(\Collator::class) ? \Collator::create(get_user_locale()) : null;

        if ($collator instanceof \Collator) {
            $collator->asort($countries);
        } else {
            asort($countries);
        }

        return $this->outlines->titles() + $first + $countries;
    }

    /** One line about a map: "Ukraine, 5 regions highlighted, 3 markers". */
    public function summary(MapSettings $settings): string
    {
        $regions = count($settings->regions);
        $markers = count($settings->markers);
        $parts = [
            $this->names()[$settings->map] ?? $settings->map,
            /* translators: %s: number of regions. */
            sprintf(_n('%s region highlighted', '%s regions highlighted', $regions, 'fluko-region-maps'), number_format_i18n($regions)),
        ];

        if ($markers > 0) {
            /* translators: %s: number of markers. */
            $parts[] = sprintf(_n('%s marker', '%s markers', $markers, 'fluko-region-maps'), number_format_i18n($markers));
        }

        return implode(', ', $parts);
    }

    public function get(string $id): ?Geography
    {
        // A page with a bundled map needs no query for the own ones.
        if (! isset($this->bundled()[$id]) && ! OutlineStore::isOwn($id)) {
            return null;
        }

        if (! array_key_exists($id, $this->loaded)) {
            $this->loaded[$id] = OutlineStore::isOwn($id) ? $this->own($id) : $this->read($id);
        }

        return $this->loaded[$id];
    }

    private function own(string $id): ?Geography
    {
        $data = $this->outlines->find($id);

        return $data === null ? null : Geography::fromArray(['id' => $id] + $data);
    }

    private function read(string $id): ?Geography
    {
        $file = $this->info->dir() . 'maps/' . $id . '.json';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file of the plugin.
        $data = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        $map = is_array($data) ? Geography::fromArray($data) : null;

        if ($map === null) {
            $this->logger->error('A map file is missing or damaged, reinstall the plugin.', ['map' => $id]);
        }

        return $map;
    }
}
