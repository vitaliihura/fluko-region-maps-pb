<?php

declare(strict_types=1);

namespace Fluko\Maps\Admin;

use Fluko\Maps\AssetFile;
use Fluko\Maps\Kernel\Admin\AdminUi;
use Fluko\Maps\Kernel\Admin\Diagnostics;
use Fluko\Maps\Kernel\PluginInfo;
use Fluko\Maps\Kernel\RunsInSafeMode;
use Fluko\Maps\Kernel\SafeMode;

defined('ABSPATH') || exit;

/**
 * The plugin screen with its own menu item: maps, settings and diagnostics.
 *
 * Every translated string is produced on or after init: calling translation
 * functions earlier triggers the _load_textdomain_just_in_time notice.
 */
final class SettingsPage implements RunsInSafeMode
{
    public const SLUG = 'fluko-maps-settings';

    private const OPTION_GROUP = 'fluko_maps_settings';

    /** After Fluko Doc Import and before the block of appearance. */
    private const MENU_POSITION = 27;

    /** WordPress repaints the fill in the colours of the admin, strokes would stay as they are. */
    private const MENU_ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="#a7aaad" fill-rule="evenodd" d="M9 2.6l6 2.2 6.6-2.4v16.8L15 21.6l-6-2.2-6.6 2.4V5zM4.2 6.2v13l3.9-1.4V4.8zM9.9 4.8v13l4.2 1.5v-13zM15.9 6.3v13l3.9-1.4V5z"/></svg>';

    private string $hook = '';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly AdminUi $adminUi,
        private readonly MapsTab $maps,
        private readonly SafeMode $safeMode,
        private readonly Diagnostics $diagnostics,
    ) {}

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addPage']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        add_filter('plugin_action_links_' . plugin_basename($this->info->file), [$this, 'addActionLink']);
    }

    public function addPage(): void
    {
        $this->hook = add_menu_page(
            'Fluko Region Maps',
            // Always "Fluko <Function>", as with the other Fluko plugins.
            'Fluko Maps',
            $this->info->capability,
            self::SLUG,
            [$this, 'render'],
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the only form of an own icon WordPress repaints.
            'data:image/svg+xml;base64,' . base64_encode(self::MENU_ICON),
            self::MENU_POSITION,
        );
    }

    /**
     * @param array<string, string> $links
     *
     * @return array<string, string>
     */
    public function addActionLink(array $links): array
    {
        $settings = sprintf('<a href="%s">%s</a>', esc_url($this->info->settingsUrl()), esc_html__('Maps', 'fluko-region-maps'));

        return ['maps' => $settings] + $links;
    }

    public function registerSettings(): void
    {
        register_setting(
            self::OPTION_GROUP,
            Settings::OPTION,
            [
                'type' => 'array',
                'sanitize_callback' => [Settings::class, 'sanitize'],
                'default' => Settings::defaults(),
            ],
        );
    }

    /**
     * Assets load on this screen only. A plugin that enqueues globally slows
     * down every other admin page for no reason.
     */
    public function enqueueAssets(string $hook): void
    {
        if ($hook !== $this->hook) {
            return;
        }

        $this->adminUi->enqueue();
        // Pictures of hints come from the media library.
        wp_enqueue_media();
        $asset = AssetFile::read($this->info, 'manage');

        wp_enqueue_style(
            'fluko-maps-admin',
            $this->info->url() . 'assets/dist/manage.css',
            [AdminUi::HANDLE],
            $asset['version'],
        );
        wp_enqueue_script(
            'fluko-maps-admin',
            $this->info->url() . 'assets/dist/manage.js',
            $asset['dependencies'],
            $asset['version'],
            ['in_footer' => true, 'strategy' => 'defer'],
        );
        wp_set_script_translations('fluko-maps-admin', 'fluko-region-maps', $this->info->dir() . 'languages');
    }

    public function render(): void
    {
        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to open this page.', 'fluko-region-maps'));
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, picks the tab.
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'maps';
        $tabs = [
            'maps' => __('Maps', 'fluko-region-maps'),
            'general' => __('Settings', 'fluko-region-maps'),
            'diagnostics' => __('Diagnostics', 'fluko-region-maps'),
        ];
        $tab = isset($tabs[$tab]) ? $tab : 'maps';
        ?>
        <div class="wrap fluko-admin fluko-maps">
            <header class="fluko-admin__hero">
                <div class="fluko-admin__hero-text">
                    <span class="fluko-admin__brand">Fluko</span>
                    <h1 class="fluko-admin__title"><?php esc_html_e('Region Maps', 'fluko-region-maps'); ?></h1>
                    <p class="fluko-admin__lead"><?php esc_html_e('Colors, hints and links for regions', 'fluko-region-maps'); ?></p>
                </div>
                <div class="fluko-admin__hero-side">
                    <?php if ($this->safeMode->active()) : ?>
                        <span class="fluko-status fluko-status--warning"><?php esc_html_e('Safe mode', 'fluko-region-maps'); ?></span>
                    <?php else : ?>
                        <span class="fluko-status fluko-status--ok"><?php esc_html_e('Running', 'fluko-region-maps'); ?></span>
                    <?php endif; ?>
                </div>
            </header>
            <hr class="wp-header-end">

            <nav class="fluko-admin__tabs" aria-label="<?php esc_attr_e('Plugin sections', 'fluko-region-maps'); ?>">
                <?php foreach ($tabs as $id => $label) : ?>
                    <a href="<?php echo esc_url($this->info->settingsUrl($id === 'maps' ? '' : $id)); ?>"
                        <?php echo $id === $tab ? 'aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </nav>

            <?php if ($tab === 'diagnostics') : ?>
                <?php $this->renderDiagnosticsSaved(); ?>
                <?php $this->diagnostics->render(); ?>
            <?php elseif ($tab === 'general') : ?>
                <?php $this->renderSettings(); ?>
            <?php else : ?>
                <div class="fluko-admin__stack">
                    <?php $this->renderMaps(); ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    private function renderMaps(): void
    {
        // The parts that keep maps do not run in safe mode.
        if ($this->safeMode->active()) {
            printf(
                '<div class="fluko-admin__message fluko-admin__message--warning" role="status"><p>%s <a href="%s">%s</a></p></div>',
                esc_html__('Maps are off, because the plugin is in safe mode after an error. Nothing is lost.', 'fluko-region-maps'),
                esc_url($this->info->settingsUrl('diagnostics')),
                esc_html__('Open diagnostics', 'fluko-region-maps'),
            );

            return;
        }

        $this->maps->render();
    }

    /**
     * The diagnostics forms post to admin-post.php and come back with
     * updated=1: debug logging, the digest, clearing the list or leaving
     * safe mode.
     */
    private function renderDiagnosticsSaved(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only flag set by the diagnostics redirect.
        if (! isset($_GET['updated'])) {
            return;
        }

        printf(
            '<div class="fluko-admin__message fluko-admin__message--success" role="status"><p>%s</p></div>',
            esc_html__('Saved.', 'fluko-region-maps'),
        );
    }

    private function renderSettings(): void
    {
        $settings = Settings::all();
        $fields = [
            'load_styles' => __('Load the styles of the plugin on pages with a map. Turn off if the theme has its own', 'fluko-region-maps'),
            'delete_data' => __('Delete all maps, settings and logs when the plugin is deleted', 'fluko-region-maps'),
        ];

        // Core prints the result of saving only on screens under Settings.
        settings_errors();
        ?>
        <form action="options.php" method="post" class="fluko-admin__card fluko-maps__settings">
            <?php settings_fields(self::OPTION_GROUP); ?>
            <h2 class="fluko-admin__card-title"><?php esc_html_e('General', 'fluko-region-maps'); ?></h2>
            <p class="fluko-admin__hint"><?php esc_html_e('Changes apply right after saving.', 'fluko-region-maps'); ?></p>
            <div class="fluko-admin__fields">
                <?php foreach ($fields as $key => $label) : ?>
                    <label class="fluko-check">
                        <input type="checkbox" class="fluko-check__input" id="<?php echo esc_attr('fluko-maps-' . str_replace('_', '-', $key)); ?>"
                            name="<?php echo esc_attr(Settings::OPTION . '[' . $key . ']'); ?>" value="1" <?php checked(! empty($settings[$key])); ?>>
                        <span><?php echo esc_html($label); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="fluko-admin__actions">
                <button type="submit" class="fluko-btn fluko-btn--accent"><?php esc_html_e('Save changes', 'fluko-region-maps'); ?></button>
            </div>
        </form>
        <?php
    }
}
