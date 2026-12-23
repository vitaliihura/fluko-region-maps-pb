<?php

declare(strict_types=1);

namespace Fluko\Maps\Infrastructure\Maps;

use Fluko\Maps\Frontend\MapOutput;

defined('ABSPATH') || exit;

/**
 * Pages that show a map. Finds the shortcode and the block in the content of
 * posts, templates and widgets, and in pages made with Elementor. Another
 * page builder with its own storage may hide a map from it.
 */
final class MapUsage
{
    private const POSTS = 500;

    /** @var array<string, array<int, array<string, array{title: string, edit: string, post: int}>>> */
    private array $found = [];

    /**
     * Places by map id.
     *
     * @return array<int, array<string, array{title: string, edit: string, post: int}>>
     */
    public function all(): array
    {
        return $this->search(MapOutput::SHORTCODE, 'fluko-maps/map', 'mapId');
    }

    /**
     * The same for another plugin.
     *
     * @return array<int, array<string, array{title: string, edit: string, post: int}>>
     */
    public function search(string $shortcode, string $block, string $attribute): array
    {
        if (isset($this->found[$shortcode])) {
            return $this->found[$shortcode];
        }

        global $wpdb;
        $places = [];
        // Revisions and other people's trash do not count.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WP_Query cannot search for markup, the result is used once.
        $posts = $wpdb->get_results($wpdb->prepare(
            "SELECT ID, post_title, post_content FROM {$wpdb->posts}
            WHERE post_type <> 'revision' AND post_status IN ('publish', 'future', 'draft', 'pending', 'private')
            AND (post_content LIKE %s OR post_content LIKE %s) ORDER BY post_modified DESC LIMIT %d",
            '%' . $wpdb->esc_like('[' . $shortcode) . '%',
            '%' . $wpdb->esc_like('<!-- wp:' . $block . ' ') . '%',
            self::POSTS,
        ));

        foreach (is_array($posts) ? $posts : [] as $post) {
            foreach (self::ids((string) $post->post_content, $shortcode, $block, $attribute) as $id) {
                $places[$id]['post-' . $post->ID] = [
                    'title' => (string) $post->post_title !== '' ? (string) $post->post_title : '#' . $post->ID,
                    'edit' => (string) get_edit_post_link((int) $post->ID, 'raw'),
                    'post' => (int) $post->ID,
                ];
            }
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the same search in the data of Elementor.
        $pages = $wpdb->get_results($wpdb->prepare(
            "SELECT p.ID, p.post_title, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
            WHERE m.meta_key = '_elementor_data' AND p.post_type <> 'revision' AND p.post_status IN ('publish', 'future', 'draft', 'pending', 'private')
            AND (m.meta_value LIKE %s OR m.meta_value LIKE %s) ORDER BY p.post_modified DESC LIMIT %d",
            '%' . $wpdb->esc_like('[' . $shortcode) . '%',
            '%' . $wpdb->esc_like('"' . MapOutput::WIDGET . '"') . '%',
            self::POSTS,
        ));

        foreach (is_array($pages) ? $pages : [] as $page) {
            $elements = json_decode((string) $page->meta_value, true);

            foreach (self::elementorIds(is_array($elements) ? $elements : [], $shortcode, $block, $attribute) as $id) {
                $places[$id]['post-' . $page->ID] = [
                    'title' => (string) $page->post_title !== '' ? (string) $page->post_title : '#' . $page->ID,
                    'edit' => (string) get_edit_post_link((int) $page->ID, 'raw'),
                    'post' => (int) $page->ID,
                ];
            }
        }

        foreach (['widget_block', 'widget_text', 'widget_custom_html'] as $option) {
            foreach ((array) get_option($option, []) as $widget) {
                $text = is_array($widget) ? implode("\n", array_filter($widget, 'is_string')) : '';

                foreach (self::ids($text, $shortcode, $block, $attribute) as $id) {
                    $places[$id]['widgets'] = [
                        'title' => __('Widgets', 'fluko-region-maps'),
                        'edit' => admin_url('widgets.php'),
                        'post' => 0,
                    ];
                }
            }
        }

        return $this->found[$shortcode] = $places;
    }

    /** Tells page caches that the pages of a map show something new. */
    public function clearCaches(int $id): void
    {
        foreach ($this->all()[$id] ?? [] as $place) {
            if ($place['post'] > 0) {
                clean_post_cache($place['post']);
            }
        }
    }

    /**
     * Our widget and shortcodes in the texts of other widgets.
     *
     * @param array<array-key, mixed> $data
     *
     * @return list<int>
     */
    private static function elementorIds(array $data, string $shortcode, string $block, string $attribute): array
    {
        $ids = [];

        // Another plugin is searched for by its shortcode only.
        if ($shortcode === MapOutput::SHORTCODE && ($data['widgetType'] ?? '') === MapOutput::WIDGET) {
            $id = is_array($data['settings'] ?? null) ? ($data['settings'][MapOutput::WIDGET_MAP] ?? 0) : 0;
            $ids[] = is_numeric($id) ? (int) $id : 0;
        }

        foreach ($data as $value) {
            if (is_array($value)) {
                $ids = [...$ids, ...self::elementorIds($value, $shortcode, $block, $attribute)];
            } elseif (is_string($value)) {
                $ids = [...$ids, ...self::ids($value, $shortcode, $block, $attribute)];
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * @return list<int>
     */
    private static function ids(string $content, string $shortcode, string $block, string $attribute): array
    {
        preg_match_all('/\[' . preg_quote($shortcode, '/') . '\s[^\]]*?\bid\s*=\s*["\']?\s*(\d+)/', $content, $codes);
        preg_match_all('~<!-- wp:' . preg_quote($block, '~') . '\s+\{[^>]*?"' . preg_quote($attribute, '~') . '":\s*"?(\d+)~', $content, $blocks);

        return array_values(array_unique(array_map('intval', [...$codes[1], ...$blocks[1]])));
    }
}
