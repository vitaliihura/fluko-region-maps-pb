<?php

declare(strict_types=1);

namespace Fluko\Maps\Infrastructure\Maps;

use Fluko\Maps\Domain\Geo\OutlineData;
use Fluko\Maps\Kernel\Hooks;
use Fluko\Maps\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Outlines the owner uploaded. Posts of an internal type, so the export of
 * WordPress takes them along; maps know them by a random name, which stays the
 * same on another site while post ids do not.
 */
final class OutlineStore implements Module
{
    public const POST_TYPE = 'fluko_maps_outline';
    private const META = '_fluko_maps_outline';
    private const PREFIX = 'own';
    private const LIMIT = 200;

    /** @var array<string, string>|null */
    private ?array $titles = null;

    public function __construct(private readonly Hooks $hooks) {}

    public function register(): void
    {
        $this->hooks->action('init', [$this, 'registerType']);
    }

    public function registerType(): void
    {
        register_post_type(self::POST_TYPE, [
            'labels' => [
                'name' => __('Own outlines', 'fluko-region-maps'),
                'singular_name' => __('Own outlines', 'fluko-region-maps'),
            ],
            'public' => false,
            'show_ui' => false,
            'supports' => ['title', 'author'],
            'capability_type' => 'page',
            'map_meta_cap' => true,
            'can_export' => true,
        ]);
    }

    public static function isOwn(string $map): bool
    {
        return preg_match('/^' . self::PREFIX . '[a-z]{12}$/', $map) === 1;
    }

    /**
     * @param array<string, mixed> $data What OutlineData::clean() let through.
     *
     * @return string Code of the map, empty when WordPress refused to save.
     */
    public function add(string $title, array $data): string
    {
        $map = self::PREFIX;

        for ($i = 0; $i < 12; $i++) {
            $map .= chr(wp_rand(97, 122));
        }

        $id = wp_insert_post(['post_type' => self::POST_TYPE, 'post_status' => 'publish', 'post_title' => wp_slash($title), 'post_name' => $map]);

        if ($id === 0) {
            return '';
        }

        // WordPress may change a name it considers taken.
        $json = (string) wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $isSaved = get_post_field('post_name', $id, 'raw') === $map && add_post_meta($id, self::META, wp_slash($json), true) !== false;
        $this->titles = null;

        if (! $isSaved) {
            wp_delete_post($id, true);

            return '';
        }

        return $map;
    }

    /**
     * Names by the code of the map, newest first.
     *
     * @return array<string, string>
     */
    public function titles(): array
    {
        if ($this->titles === null) {
            $this->titles = [];

            // The outlines are heavy and nobody needs them for a list.
            foreach (get_posts(['post_type' => self::POST_TYPE, 'post_status' => 'publish', 'numberposts' => self::LIMIT, 'update_post_meta_cache' => false]) as $post) {
                if (self::isOwn($post->post_name)) {
                    $this->titles[$post->post_name] = $post->post_title !== '' ? $post->post_title : '#' . $post->ID;
                }
            }
        }

        return $this->titles;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $map): ?array
    {
        $id = $this->id($map);
        $data = $id === 0 ? null : json_decode((string) get_post_meta($id, self::META, true), true);

        // Checked again: an import or another plugin can write a post.
        return is_array($data) ? OutlineData::clean($data) : null;
    }

    /** How many maps are drawn on these outlines, the trash included. */
    public function uses(string $map): int
    {
        if (! self::isOwn($map)) {
            return 0;
        }

        $query = new \WP_Query([
            'post_type' => MapStore::POST_TYPE,
            'post_status' => ['publish', 'trash', 'draft'],
            'posts_per_page' => 1,
            'fields' => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one admin screen, few maps.
            'meta_query' => [['key' => MapStore::META, 'value' => '"map":"' . $map . '"', 'compare' => 'LIKE']],
        ]);

        return (int) $query->found_posts;
    }

    /** Only when no map needs them: this cannot be undone. */
    public function delete(string $map): bool
    {
        $id = $this->id($map);
        $this->titles = null;

        return $id > 0 && $this->uses($map) === 0 && (bool) wp_delete_post($id, true);
    }

    private function id(string $map): int
    {
        if (! self::isOwn($map)) {
            return 0;
        }

        return (int) (get_posts(['post_type' => self::POST_TYPE, 'post_status' => 'publish', 'name' => $map, 'numberposts' => 1, 'fields' => 'ids'])[0] ?? 0);
    }
}
