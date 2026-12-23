<?php

declare(strict_types=1);

namespace Fluko\Maps\Admin;

defined('ABSPATH') || exit;

/** Links to the pages that show a map. */
final class UsageText
{
    private const SHOWN = 3;

    /**
     * @param array<string, array{title: string, edit: string, post: int}> $places
     */
    public static function render(array $places): void
    {
        if ($places === []) {
            return;
        }

        $links = array_map(
            static fn(array $place): string => $place['edit'] === ''
                ? esc_html($place['title'])
                : sprintf('<a href="%s">%s</a>', esc_url($place['edit']), esc_html($place['title'])),
            array_slice(array_values($places), 0, self::SHOWN),
        );
        $hidden = count($places) - count($links);
        $list = implode(', ', $links);

        if ($hidden > 0) {
            /* translators: 1: names of pages, 2: how many more. */
            $list = sprintf(_n('%1$s and %2$d more', '%1$s and %2$d more', $hidden, 'fluko-region-maps'), $list, $hidden);
        }

        printf(
            '<div class="fluko-admin__field-hint fluko-maps-usage">%s</div>',
            /* translators: %s: names of pages. */
            wp_kses(sprintf(__('Used on: %s', 'fluko-region-maps'), $list), ['a' => ['href' => true]]),
        );
    }
}
