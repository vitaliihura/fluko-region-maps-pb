<?php

declare(strict_types=1);

namespace Fluko\Maps\Frontend;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use Fluko\Maps\Infrastructure\Maps\MapStore;
use Fluko\Maps\Kernel\PluginInfo;
use Fluko\Maps\Plugin;

defined('ABSPATH') || exit;

/**
 * The Region map widget. Loads only after Elementor asks for widgets.
 * Elementor creates widgets itself, so services come from the container.
 */
final class ElementorWidget extends Widget_Base
{
    public function get_name(): string
    {
        return MapOutput::WIDGET;
    }

    public function get_title(): string
    {
        return __('Region map', 'fluko-region-maps');
    }

    public function get_icon(): string
    {
        return 'eicon-google-maps';
    }

    /**
     * @return list<string>
     */
    public function get_categories(): array
    {
        return ['general'];
    }

    /**
     * @return list<string>
     */
    public function get_keywords(): array
    {
        return ['map', 'region', 'country', 'fluko'];
    }

    /**
     * @return list<string>
     */
    public function get_style_depends(): array
    {
        return MapOutput::hasStyles() ? [MapOutput::HANDLE] : [];
    }

    /**
     * @return list<string>
     */
    public function get_script_depends(): array
    {
        return [MapOutput::HANDLE];
    }

    public function has_widget_inner_wrapper(): bool
    {
        return false;
    }

    /** A map changes without the page being saved, so it stays out of the cache of Elementor. */
    protected function is_dynamic_content(): bool
    {
        return true;
    }

    protected function register_controls(): void
    {
        $container = Plugin::instance()->container();
        $info = $container->get(PluginInfo::class);

        $this->start_controls_section('fluko_maps', ['label' => __('Region map', 'fluko-region-maps')]);
        $this->add_control(MapOutput::WIDGET_MAP, [
            'label' => __('Map', 'fluko-region-maps'),
            'type' => Controls_Manager::SELECT2,
            'label_block' => true,
            'options' => array_map('esc_html', $container->get(MapStore::class)->titles()),
            'default' => '',
        ]);

        if (current_user_can($info->capability)) {
            $this->add_control('fluko_maps_edit', [
                'type' => Controls_Manager::RAW_HTML,
                'raw' => sprintf(
                    '<a href="%s" target="_blank" rel="noopener">%s</a>',
                    esc_url($info->settingsUrl()),
                    esc_html__('Create or edit maps', 'fluko-region-maps'),
                ),
            ]);
        }

        $this->end_controls_section();
    }

    protected function render(): void
    {
        $id = (int) ($this->get_settings_for_display(MapOutput::WIDGET_MAP) ?: 0);

        if ($id === 0) {
            // Only someone who edits the page has to know.
            if (current_user_can('edit_posts')) {
                echo '<p><em>' . esc_html__('Choose a map in the settings of the widget. Only editors see this message.', 'fluko-region-maps') . '</em></p>';
            }

            return;
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes its values.
        echo Plugin::instance()->container()->get(MapOutput::class)->render($id);
    }
}
