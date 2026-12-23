<?php

declare(strict_types=1);

namespace Fluko\Maps\Infrastructure\Maps;

defined('ABSPATH') || exit;

/**
 * Pictures of hints. Only the media library of this site: a picture from
 * elsewhere would tell another server about every visitor.
 */
final class Pictures
{
    /** @var array<string, int> */
    private array $known = [];

    /**
     * The picture for a cell of a file, its number or address.
     *
     * @return int 0 when the media library has no such picture.
     */
    public function find(string $text): int
    {
        $text = trim($text);

        return $text === '' ? 0 : $this->known[$text] ??= $this->look($text);
    }

    public function url(int $id): string
    {
        return $id > 0 ? (string) wp_get_attachment_url($id) : '';
    }

    /**
     * Small pictures for the editor.
     *
     * @param array<array-key, int> $ids
     *
     * @return array<int, string>
     */
    public function thumbnails(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        $urls = [];
        _prime_post_caches($ids, false);

        foreach ($ids as $id) {
            $urls[$id] = (string) wp_get_attachment_image_url($id, 'thumbnail');
        }

        return $urls;
    }

    private function look(string $text): int
    {
        if (ctype_digit($text)) {
            $id = (int) $text;
        } else {
            // The address of a smaller copy leads to the same picture.
            $id = attachment_url_to_postid($text);
            $id = $id > 0 ? $id : attachment_url_to_postid((string) preg_replace('/-\d+x\d+(?=\.\w+$)/', '', $text));
        }

        return $id > 0 && wp_attachment_is_image($id) ? $id : 0;
    }
}
