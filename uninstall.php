<?php

/**
 * Removes plugin data when the plugin is deleted, but only if the owner asked
 * for it in the settings. Deleting a plugin to reinstall it must not wipe
 * its configuration.
 */

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

(static function (): void {
    $options = [
        'fluko_maps_options',
        'fluko_maps_schema_version',
        'fluko_maps_safe_mode',
        'fluko_maps_debug_until',
        'fluko_maps_recent_errors',
        'fluko_maps_digest',
        'fluko_maps_digest_sent',
        'fluko_maps_boot_failure',
    ];

    $cleanSite = static function () use ($options): void {
        $settings = get_option('fluko_maps_options', []);

        if (! is_array($settings) || empty($settings['delete_data'])) {
            return;
        }

        // The post type is not registered here, so posts are read by its name.
        $maps = get_posts([
            'post_type' => ['fluko_maps_map', 'fluko_maps_outline'],
            'post_status' => ['publish', 'draft', 'pending', 'private', 'future', 'trash', 'auto-draft'],
            'numberposts' => -1,
            'fields' => 'ids',
        ]);

        foreach ($maps as $map) {
            wp_delete_post($map, true);
        }

        foreach ($options as $option) {
            delete_option($option);
        }

        delete_transient('fluko_maps_failures');
        delete_transient('fluko_maps_migration_failed');
        wp_clear_scheduled_hook('fluko_maps_daily');
        wp_clear_scheduled_hook('fluko_maps_sheets');

        // The plugin is not loaded here, so a moved log directory set through
        // the fluko_maps_log_directory filter is not seen.
        $uploads = wp_upload_dir(null, false);
        $directory = $uploads['basedir'] . '/fluko-logs';
        $found = glob($directory . '/*.log');

        foreach ($found === false ? [] : $found as $file) {
            if (preg_match('/^fluko-region-maps(?:\.\d+)?-\d{4}-\d{2}-\d{2}-[a-f0-9]{16}\.log$/', basename($file)) === 1) {
                wp_delete_file($file);
            }
        }

        // The directory itself stays: other Fluko plugins may log there, and
        // removing it needs rmdir, which the catalogue checks reject.
    };

    if (! is_multisite()) {
        $cleanSite();
    } else {
        // Options and uploads are per site, so each site is cleaned separately.
        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $siteId) {
            switch_to_blog((int) $siteId);
            $cleanSite();
            restore_current_blog();
        }
    }

    delete_metadata('user', 0, 'fluko_maps_errors_dismissed', '', true);
})();
