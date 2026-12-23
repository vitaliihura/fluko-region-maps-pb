<?php

declare(strict_types=1);

namespace Fluko\Maps\Infrastructure\Import;

defined('ABSPATH') || exit;

/**
 * Maps that MapGeo left in the database. Nothing here writes: the original
 * maps stay as they are.
 */
final class MapGeoSource
{
    private const POST_TYPE = 'igmap';
    private const META = 'map_info';

    /** Named one by one: "any" skips types that no active plugin registers. */
    private const STATUSES = ['publish', 'private', 'draft', 'pending', 'future'];

    public function hasMaps(): bool
    {
        return $this->query(1, 1, true)->posts !== [];
    }

    /**
     * @return array{maps: list<array{id: int, title: string, info: array<array-key, mixed>}>, total: int}
     */
    public function page(int $page, int $size): array
    {
        $query = $this->query($page, $size);
        $maps = [];

        foreach ($query->posts ?? [] as $post) {
            if ($post instanceof \WP_Post) {
                $maps[] = self::map($post);
            }
        }

        return ['maps' => $maps, 'total' => (int) $query->found_posts];
    }

    /**
     * @return array{id: int, title: string, info: array<array-key, mixed>}|null
     */
    public function find(int $id): ?array
    {
        $post = $id > 0 ? get_post($id) : null;

        return $post instanceof \WP_Post && $post->post_type === self::POST_TYPE && in_array($post->post_status, self::STATUSES, true)
            ? self::map($post)
            : null;
    }

    private function query(int $page, int $size, bool $isCheck = false): \WP_Query
    {
        return new \WP_Query([
            'post_type' => self::POST_TYPE,
            'post_status' => self::STATUSES,
            'posts_per_page' => $size,
            'paged' => $page,
            'orderby' => ['ID' => 'ASC'],
        ] + ($isCheck ? ['fields' => 'ids', 'no_found_rows' => true] : []));
    }

    /**
     * @return array{id: int, title: string, info: array<array-key, mixed>}
     */
    private static function map(\WP_Post $post): array
    {
        $info = get_post_meta($post->ID, self::META, true);

        return [
            'id' => $post->ID,
            'title' => $post->post_title !== '' ? $post->post_title : '#' . $post->ID,
            'info' => is_array($info) ? $info : [],
        ];
    }
}
