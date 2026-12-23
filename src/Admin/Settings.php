<?php

declare(strict_types=1);

namespace Fluko\Maps\Admin;

defined('ABSPATH') || exit;

/**
 * Single source of truth for stored options: defaults live here, and every
 * value passes through sanitize before it reaches the database.
 */
final class Settings
{
    public const OPTION = 'fluko_maps_options';

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'load_styles' => true,
            'delete_data' => false,
        ];
    }

    /**
     * @param mixed $input Raw submitted value.
     *
     * @return array<string, mixed>
     */
    public static function sanitize($input): array
    {
        $input = is_array($input) ? $input : [];
        $clean = self::defaults();

        $clean['load_styles'] = ! empty($input['load_styles']);
        $clean['delete_data'] = ! empty($input['delete_data']);

        return $clean;
    }

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        $stored = get_option(self::OPTION, []);

        return array_merge(self::defaults(), is_array($stored) ? $stored : []);
    }
}
