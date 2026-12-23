<?php

declare(strict_types=1);

namespace Fluko\Maps\Admin;

use Fluko\Maps\Domain\Map\MapSettings;
use Fluko\Maps\Infrastructure\Maps\MapCatalogue;
use Fluko\Maps\Infrastructure\Maps\MapStore;
use Fluko\Maps\Kernel\Hooks;
use Fluko\Maps\Kernel\Module;
use Fluko\Maps\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Small pictures of maps for the list. They load as images, so the page stays
 * light and the browser keeps each one until its map changes.
 */
final class Thumbnail implements Module
{
    private const ACTION = 'fluko_maps_thumbnail';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly MapStore $store,
        private readonly MapCatalogue $catalogue,
    ) {}

    public function register(): void
    {
        $this->hooks->action('admin_post_' . self::ACTION, [$this, 'send'], 10, 0);
    }

    /** Picture of a saved map. */
    public function url(int $id, string $version): string
    {
        return add_query_arg(['action' => self::ACTION, 'id' => $id, 'v' => $this->info->version . '-' . $version], admin_url('admin-post.php'));
    }

    /** Picture of a map without data. */
    public function blankUrl(string $map): string
    {
        return add_query_arg(['action' => self::ACTION, 'map' => $map, 'v' => $this->info->version], admin_url('admin-post.php'));
    }

    public function send(): void
    {
        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to open this page.', 'fluko-region-maps'), '', ['response' => 403]);
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read only, the address has to stay the same for the browser cache.
        $settings = isset($_GET['id'])
            ? $this->store->find(absint($_GET['id']))
            : MapSettings::fromArray(['map' => isset($_GET['map']) ? sanitize_key(wp_unslash($_GET['map'])) : '']);
        // phpcs:enable
        $this->output($settings === null ? '' : $this->svg($settings));
    }

    /** Sends a picture; an empty one means there is no such map. */
    public function output(string $svg): never
    {
        if ($svg === '') {
            wp_die('', '', ['response' => 404]);
        }

        header('Content-Type: image/svg+xml; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=' . YEAR_IN_SECONDS . ', immutable');
        header_remove('Expires');
        header_remove('Pragma');
        echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- outlines come from the plugin files or passed OutlineData, colours are checked by MapSettings.
        exit;
    }

    public function svg(MapSettings $settings): string
    {
        $map = $this->catalogue->get($settings->map);

        if ($map === null) {
            return '';
        }

        $colors = array_intersect_key($settings->colors(), $map->regions);
        $paths = sprintf('<path d="%s" fill="%s"/>', implode('', array_column(array_diff_key($map->regions, $colors), 'd')), $settings->emptyColor);

        foreach ($colors as $code => $color) {
            $paths .= sprintf('<path d="%s" fill="%s"/>', $map->regions[$code]['d'], $color);
        }

        $dots = '';

        foreach ($settings->markers as $marker) {
            $point = $marker['lat'] === null || $marker['lon'] === null ? null : $map->point($marker['lat'], $marker['lon']);

            if ($point !== null) {
                $dots .= sprintf('<circle cx="%s" cy="%s" r="%s" fill="%s"/>', $point[0], $point[1], round($map->width / 55, 1), $marker['color'] === '' ? $settings->markerColor : $marker['color']);
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d"><g stroke="%s" stroke-width="%s">%s%s</g></svg>',
            $map->width,
            $map->height,
            $settings->borderColor,
            round($map->width / 500, 2),
            $paths,
            $dots,
        );
    }
}
