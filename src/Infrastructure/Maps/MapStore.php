<?php

declare(strict_types=1);

namespace Fluko\Maps\Infrastructure\Maps;

use Fluko\Maps\Domain\Map\MapSettings;
use Fluko\Maps\Kernel\Hooks;
use Fluko\Maps\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Maps are posts of an internal type: trash, authors and export come from
 * WordPress. The settings of a map live in one meta field as JSON.
 */
final class MapStore implements Module
{
    public const POST_TYPE = 'fluko_maps_map';
    public const META = '_fluko_maps_map';

    /** Where a transferred map came from, for example "mapgeo-15". */
    private const SOURCE = '_fluko_maps_source';

    /** When the sheets of a map were last asked. Only maps with a schedule have it. */
    public const CHECKED = '_fluko_maps_sheets_checked';

    /** How that went, for the admin. */
    private const SHEET_STATE = '_fluko_maps_sheets_state';

    public function __construct(private readonly Hooks $hooks) {}

    public function register(): void
    {
        $this->hooks->action('init', [$this, 'registerType']);
    }

    public function registerType(): void
    {
        register_post_type(self::POST_TYPE, [
            'labels' => [
                'name' => __('Region maps', 'fluko-region-maps'),
                'singular_name' => __('Region map', 'fluko-region-maps'),
            ],
            'public' => false,
            'show_ui' => false,
            'supports' => ['title', 'author'],
            'capability_type' => 'page',
            'map_meta_cap' => true,
            'can_export' => true,
        ]);
    }

    /**
     * Creates a map, or updates it when the id is given.
     *
     * @return int Post id, 0 when WordPress refused to save.
     */
    public function save(string $title, MapSettings $settings, int $id = 0): int
    {
        if ($id > 0 && get_post_type($id) !== self::POST_TYPE) {
            return 0;
        }

        $before = $id > 0 ? $this->find($id) : null;
        $post = ['post_type' => self::POST_TYPE, 'post_status' => 'publish', 'post_title' => wp_slash($title)];
        $saved = $id > 0 ? wp_update_post($post + ['ID' => $id]) : wp_insert_post($post);

        if (! is_int($saved) || $saved === 0) {
            return 0;
        }

        $this->update($saved, $settings);

        if ($before === null || $before->regionsSheet !== $settings->regionsSheet || $before->markersSheet !== $settings->markersSheet) {
            // Nothing is known about the new sheets yet.
            delete_post_meta($saved, self::SHEET_STATE);
            delete_post_meta($saved, self::CHECKED);
        }

        if ($settings->hasSheets() && $settings->sheetsEvery !== MapSettings::NEVER) {
            add_post_meta($saved, self::CHECKED, '0', true);
        } else {
            delete_post_meta($saved, self::CHECKED);
        }

        return $saved;
    }

    /** Writes the data of a map and nothing else. False when it is the same. */
    public function update(int $id, MapSettings $settings): bool
    {
        $json = (string) wp_json_encode($settings->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        return $json !== get_post_meta($id, self::META, true) && (bool) update_post_meta($id, self::META, wp_slash($json));
    }

    /**
     * Published maps with a schedule, longest unchecked first.
     *
     * @return array<int, int> Time of the last check by map id.
     */
    public function withSchedule(int $limit): array
    {
        $maps = [];
        $ids = get_posts([
            'post_type' => self::POST_TYPE,
            'post_status' => 'publish',
            'numberposts' => $limit,
            'fields' => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- few maps, in the background.
            'meta_key' => self::CHECKED,
            'orderby' => 'meta_value_num',
            'order' => 'ASC',
        ]);

        foreach ($ids as $id) {
            $maps[$id] = (int) get_post_meta($id, self::CHECKED, true);
        }

        return $maps;
    }

    public function markChecked(int $id, int $time): void
    {
        update_post_meta($id, self::CHECKED, (string) $time);
    }

    /**
     * @return array{at?: int, problems?: array<string, string>, skipped?: int}
     */
    public function sheetState(int $id): array
    {
        $state = get_post_meta($id, self::SHEET_STATE, true);

        return is_array($state) ? [
            'at' => (int) ($state['at'] ?? 0),
            'problems' => array_filter(is_array($state['problems'] ?? null) ? $state['problems'] : [], 'is_string'),
            'skipped' => (int) ($state['skipped'] ?? 0),
        ] : [];
    }

    /**
     * @param array{at: int, problems: array<string, string>, skipped: int} $state
     */
    public function rememberSheetState(int $id, array $state): void
    {
        update_post_meta($id, self::SHEET_STATE, $state);
    }

    /** Settings of a published map; null for anything else. */
    public function find(int $id): ?MapSettings
    {
        if ($id < 1 || get_post_type($id) !== self::POST_TYPE || get_post_status($id) !== 'publish') {
            return null;
        }

        $data = json_decode((string) get_post_meta($id, self::META, true), true);

        return is_array($data) ? MapSettings::fromArray($data) : null;
    }

    /** Changes with every saved edit, so two open editors notice each other. */
    public function version(int $id): string
    {
        return md5(get_post_field('post_title', $id, 'raw') . get_post_meta($id, self::META, true));
    }

    public function rememberSource(int $id, string $source): void
    {
        update_post_meta($id, self::SOURCE, $source);
    }

    /**
     * The newest published map of each source.
     *
     * @param list<string> $sources
     *
     * @return array<string, int>
     */
    public function bySource(array $sources): array
    {
        if ($sources === []) {
            return [];
        }

        $found = [];
        $maps = get_posts([
            'post_type' => self::POST_TYPE,
            'post_status' => 'publish',
            'numberposts' => 200,
            'orderby' => 'ID',
            'order' => 'ASC',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one admin screen, few maps.
            'meta_query' => [['key' => self::SOURCE, 'value' => $sources, 'compare' => 'IN']],
        ]);

        foreach ($maps as $map) {
            $found[(string) get_post_meta($map->ID, self::SOURCE, true)] = $map->ID;
        }

        return $found;
    }

    /** A copy with its own title, 0 when there is nothing to copy. */
    public function duplicate(int $id): int
    {
        $settings = $this->find($id);

        /* translators: %s: name of the map that was copied. */
        return $settings === null ? 0 : $this->save(sprintf(__('%s (copy)', 'fluko-region-maps'), get_post_field('post_title', $id, 'raw')), $settings);
    }

    public function trash(int $id): bool
    {
        return get_post_type($id) === self::POST_TYPE && (bool) wp_trash_post($id);
    }

    public function restore(int $id): bool
    {
        // WordPress restores posts as drafts, a map has no such state.
        return get_post_type($id) === self::POST_TYPE
            && (bool) wp_untrash_post($id)
            && (int) wp_update_post(['ID' => $id, 'post_status' => 'publish']) > 0;
    }

    /** Only from the trash: this cannot be undone. */
    public function delete(int $id): bool
    {
        return get_post_type($id) === self::POST_TYPE && get_post_status($id) === 'trash' && (bool) wp_delete_post($id, true);
    }

    /**
     * One page of maps, last changed first.
     *
     * @return array{maps: list<array{id: int, title: string, settings: MapSettings, version: string}>, total: int}
     */
    public function page(int $page, int $size, bool $isTrash = false): array
    {
        $query = new \WP_Query([
            'post_type' => self::POST_TYPE,
            'post_status' => $isTrash ? 'trash' : 'publish',
            'posts_per_page' => $size,
            'paged' => $page,
            'orderby' => ['modified' => 'DESC', 'ID' => 'DESC'],
        ]);
        $maps = [];

        foreach ($query->posts ?? [] as $post) {
            if ($post instanceof \WP_Post) {
                $data = json_decode((string) get_post_meta($post->ID, self::META, true), true);
                $maps[] = [
                    'id' => $post->ID,
                    'title' => self::title($post),
                    'settings' => MapSettings::fromArray(is_array($data) ? $data : []),
                    'version' => $this->version($post->ID),
                ];
            }
        }

        return ['maps' => $maps, 'total' => (int) $query->found_posts];
    }

    private static function title(\WP_Post $post): string
    {
        return $post->post_title !== '' ? $post->post_title : '#' . $post->ID;
    }

    /**
     * Titles of published maps for a picker, newest first.
     *
     * @return array<int, string>
     */
    public function titles(int $limit = 200): array
    {
        $titles = [];

        foreach (get_posts(['post_type' => self::POST_TYPE, 'post_status' => 'publish', 'numberposts' => $limit]) as $post) {
            $titles[$post->ID] = self::title($post);
        }

        return $titles;
    }
}
