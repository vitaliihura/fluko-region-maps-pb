<?php

declare(strict_types=1);

namespace Fluko\Maps\Frontend;

use Fluko\Maps\Admin\Settings;
use Fluko\Maps\AssetFile;
use Fluko\Maps\Extension\PublicHooks;
use Fluko\Maps\Infrastructure\Maps\MapStore;
use Fluko\Maps\Kernel\Hooks;
use Fluko\Maps\Kernel\Module;
use Fluko\Maps\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * The [fluko_maps id="1"] shortcode, the Region map block and the widget
 * for Elementor. All load the assets only on a page that has a map.
 */
final class MapOutput implements Module
{
    public const SHORTCODE = 'fluko_maps';

    /** Name and setting of the Elementor widget. Its class cannot load without Elementor, so they live here. */
    public const WIDGET = 'fluko-maps-map';
    public const WIDGET_MAP = 'map';

    public const HANDLE = 'fluko-maps-storefront';
    private const EDITOR_HANDLE = 'fluko-maps-block';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly MapView $view,
        private readonly MapStore $store,
    ) {}

    public function register(): void
    {
        $this->hooks->action('init', [$this, 'registerBlock'], 20);
        $this->hooks->action('enqueue_block_editor_assets', [$this, 'offerMaps']);
        $this->hooks->action('elementor/widgets/register', [$this, 'registerWidget']);
        $this->hooks->filter('trp_skip_gettext_processing', [$this, 'leaveToTranslatePress'], 10, 4);
        $this->hooks->filter('trp_skip_selectors_from_dynamic_translation', [$this, 'keepFromTranslatePress']);
        add_shortcode(self::SHORTCODE, [$this, 'renderShortcode']);
    }

    /**
     * TranslatePress takes "Texas: 30 shops" for a finished translation of
     * "%1$s: %2$s" and never offers the words of the owner. Without the mark of
     * a gettext string it treats the line as a text of the page.
     */
    public function leaveToTranslatePress(mixed $isSkipped, mixed $translation = '', mixed $text = '', mixed $domain = ''): mixed
    {
        return $domain === 'fluko-region-maps' && in_array($text, ['%1$s: %2$s', '%1$s to %2$s'], true) ? true : $isSkipped;
    }

    /**
     * The script only moves texts that came translated with the page. Asked to
     * translate them again, TranslatePress sends requests from every visitor and
     * puts HTML into the labels, which hides them in its editor.
     */
    public function keepFromTranslatePress(mixed $selectors): mixed
    {
        return is_array($selectors) ? [...$selectors, '.fluko-maps-map'] : $selectors;
    }

    /** Site owners may bring their own styles. */
    public static function hasStyles(): bool
    {
        return PublicHooks::bool(PublicHooks::ENQUEUE_STYLES, ! empty(Settings::all()['load_styles']));
    }

    public function registerWidget(\Elementor\Widgets_Manager $widgets): void
    {
        $widgets->register(new ElementorWidget());
    }

    public function registerBlock(): void
    {
        $asset = AssetFile::read($this->info, 'storefront');
        wp_register_style(self::HANDLE, $this->info->url() . 'assets/dist/storefront.css', [], $asset['version']);
        wp_register_script(
            self::HANDLE,
            $this->info->url() . 'assets/dist/storefront.js',
            $asset['dependencies'],
            $asset['version'],
            ['strategy' => 'defer', 'in_footer' => true],
        );

        $asset = AssetFile::read($this->info, 'block');
        wp_register_script(
            self::EDITOR_HANDLE,
            $this->info->url() . 'assets/dist/block.js',
            ['wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render'],
            $asset['version'],
            ['in_footer' => true],
        );
        wp_set_script_translations(self::EDITOR_HANDLE, 'fluko-region-maps', $this->info->dir() . 'languages');

        register_block_type($this->info->dir() . 'blocks/map', [
            'render_callback' => [$this, 'renderBlock'],
        ]);
    }

    /** The block picks from this list, the editor asks for nothing else. */
    public function offerMaps(): void
    {
        $maps = [];

        foreach ($this->store->titles() as $id => $title) {
            $maps[] = ['value' => $id, 'label' => $title];
        }

        wp_add_inline_script(self::EDITOR_HANDLE, 'window.flukoMapsBlock = ' . wp_json_encode(['maps' => $maps, 'edit' => current_user_can($this->info->capability) ? $this->info->settingsUrl() : ''], JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');
    }

    /**
     * @param array<string, string>|string $atts
     */
    public function renderShortcode(array|string $atts = []): string
    {
        $atts = shortcode_atts(['id' => '0'], is_array($atts) ? $atts : [], self::SHORTCODE);

        return $this->render((int) $atts['id']);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function renderBlock(array $attributes): string
    {
        $html = $this->render((int) ($attributes['mapId'] ?? 0));

        return $html === '' ? '' : sprintf('<div %s>%s</div>', get_block_wrapper_attributes(), $html);
    }

    /** The map with its assets, or a note for editors when there is no such map. */
    public function render(int $id): string
    {
        $html = $this->view->render($id);

        if ($html === '') {
            // Visitors see nothing, whoever can fix the page sees why.
            return $id > 0 && current_user_can('edit_posts')
                ? '<p><em>' . esc_html(
                    /* translators: %d: map number. */
                    sprintf(__('Map %d does not exist or is in the trash. Only editors see this message.', 'fluko-region-maps'), $id),
                ) . '</em></p>'
                : '';
        }

        if (self::hasStyles()) {
            wp_enqueue_style(self::HANDLE);
        }

        wp_enqueue_script(self::HANDLE);

        return $html;
    }
}
