<?php

declare(strict_types=1);

namespace Fluko\Maps\Admin;

defined('ABSPATH') || exit;

/**
 * One message that the plugin page shows once after an action.
 */
final class Flash
{
    private const KEY = 'fluko_maps_flash_';

    public static function success(string $text): void
    {
        self::keep('success', $text);
    }

    public static function error(string $text): void
    {
        self::keep('error', $text);
    }

    public static function render(): void
    {
        $message = get_transient(self::KEY . get_current_user_id());

        if (! is_array($message) || ! isset($message['type'], $message['text'])) {
            return;
        }

        delete_transient(self::KEY . get_current_user_id());
        printf(
            '<div class="fluko-admin__message fluko-admin__message--%s" role="status"><p>%s</p></div>',
            esc_attr((string) $message['type']),
            esc_html((string) $message['text']),
        );
    }

    private static function keep(string $type, string $text): void
    {
        set_transient(self::KEY . get_current_user_id(), ['type' => $type, 'text' => $text], 5 * MINUTE_IN_SECONDS);
    }
}
