<?php

declare(strict_types=1);

namespace Fluko\Maps\Frontend;

use Fluko\Maps\Extension\PublicHooks;
use Fluko\Maps\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Storefront markup lives in templates/ and a theme can replace any file by
 * copying it to <theme>/fluko-region-maps/<name>.php, the same way WooCommerce
 * templates are overridden.
 */
final class TemplateLoader
{
    public function __construct(private readonly PluginInfo $info) {}

    /**
     * @param array<string, mixed> $args Variables the template receives.
     */
    public function render(string $name, array $args = []): string
    {
        $file = $this->locate($name);

        if ($file === '') {
            return '';
        }

        ob_start();
        (static function (string $__file, array $__args): void {
            // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- templates read their arguments as variables, as in WooCommerce.
            extract($__args, EXTR_SKIP);
            include $__file;
        })($file, $args);

        return (string) ob_get_clean();
    }

    public function locate(string $name): string
    {
        $name = sanitize_file_name($name) . '.php';
        $theme = locate_template(['fluko-region-maps/' . $name]);
        $file = $theme !== '' ? $theme : $this->info->dir() . 'templates/' . $name;

        $file = PublicHooks::string(PublicHooks::TEMPLATE, $file, null, $name);

        return is_readable($file) ? $file : '';
    }
}
