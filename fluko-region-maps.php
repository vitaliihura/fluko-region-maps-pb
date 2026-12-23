<?php

/**
 * Plugin Name:       Fluko Region Maps
 * Description:       Interactive maps of the world and countries by region: colors, hints, links, markers, CSV and Google Sheets. No requests from visitors to other sites.
 * Version:           1.0.0
 * Requires at least: 6.7
 * Requires PHP:      8.1
 * Author:            Vitalii Hura
 * Author URI:        https://vitaliihura.com
 * Plugin URI:        https://github.com/vitaliihura/fluko-region-maps-pb
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fluko-region-maps
 * Domain Path:       /languages
 */

declare(strict_types=1);

namespace Fluko\Maps;

defined('ABSPATH') || exit;

const VERSION = '1.0.0';

require_once __DIR__ . '/src/Requirements.php';

// Returning early does not undo an activation: WordPress only writes the option
// and never looks at what the file did. Refusing here is what actually stops it.
register_activation_hook(__FILE__, [Requirements::class, 'blockActivation']);

register_deactivation_hook(__FILE__, static function () {
    wp_clear_scheduled_hook('fluko_maps_daily');
    wp_clear_scheduled_hook('fluko_maps_sheets');
});

// PHP and WordPress versions are known while this file runs.
if (! Requirements::platformMet()) {
    add_action('admin_notices', [Requirements::class, 'renderNotice']);

    return;
}

require_once __DIR__ . '/src/autoload.php';

// Present in development and bundle builds only: catalogue builds rely on
// language packs from translate.wordpress.org.
(static function (): void {
    $file = __DIR__ . '/includes/i18n-bundled.php';

    if (is_readable($file)) {
        require $file;
    }
})();

// Plugin dependencies are checked on plugins_loaded, not here. WordPress
// includes plugin files in alphabetical order, so a dependency further down the
// alphabet is not loaded yet and its version constant does not exist.
//
// Paths travel through the plugin instance instead of global constants: static
// analysis can follow them, and nothing else on the site can overwrite them.
add_action('plugins_loaded', static function (): void {
    if (! Requirements::met()) {
        add_action('admin_notices', [Requirements::class, 'renderNotice']);

        return;
    }

    try {
        Plugin::instance(__FILE__)->boot();
    } catch (\Throwable $error) {
        Kernel\BootFailure::handle($error, 'Fluko Region Maps', 'manage_options');
    }
});
