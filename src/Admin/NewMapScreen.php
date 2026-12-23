<?php

declare(strict_types=1);

namespace Fluko\Maps\Admin;

use Fluko\Maps\Api\StatusController;
use Fluko\Maps\Infrastructure\Maps\MapCatalogue;
use Fluko\Maps\Infrastructure\Maps\OutlineStore;
use Fluko\Maps\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * The form of a new map: bundled countries and outlines the owner uploads.
 */
final class NewMapScreen
{
    public function __construct(
        private readonly PluginInfo $info,
        private readonly MapCatalogue $catalogue,
        private readonly Thumbnail $thumbnail,
        private readonly OutlineStore $outlines,
    ) {}

    /** @param string $choice Code of the map that is chosen at first. */
    public function render(string $choice): void
    {
        $choices = $this->catalogue->choices();
        $choice = isset($choices[$choice]) ? $choice : 'world';
        ?>
        <form class="fluko-admin__card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr(MapsTab::ACTION); ?>">
            <input type="hidden" name="do" value="create">
            <?php wp_nonce_field(MapsTab::ACTION, '_wpnonce', false); ?>
            <div class="fluko-admin__card-head">
                <div>
                    <h2 class="fluko-admin__card-title"><?php esc_html_e('New map', 'fluko-region-maps'); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('The country cannot be changed later, colors and data can.', 'fluko-region-maps'); ?></p>
                </div>
                <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($this->info->settingsUrl()); ?>"><?php esc_html_e('Back to the maps', 'fluko-region-maps'); ?></a>
            </div>
            <div class="fluko-admin__fields">
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-maps-title"><?php esc_html_e('Name', 'fluko-region-maps'); ?></label>
                    <input class="fluko-field" type="text" id="fluko-maps-title" name="title" maxlength="190" aria-describedby="fluko-maps-title-hint">
                    <p class="fluko-admin__field-hint" id="fluko-maps-title-hint"><?php esc_html_e('Screen readers announce it as the title of the map. Empty: the name of the country.', 'fluko-region-maps'); ?></p>
                </div>
                <div class="fluko-maps-choice-box" data-choice>
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-maps-choice-find"><?php esc_html_e('Find a country', 'fluko-region-maps'); ?></label>
                    <div class="fluko-maps-choice-box__row">
                        <input class="fluko-field fluko-field--sm" type="search" id="fluko-maps-choice-find" autocomplete="off" data-choice-search>
                        <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-fluko-dialog-open="fluko-maps-own"><?php esc_html_e('Upload outlines', 'fluko-region-maps'); ?></button>
                    </div>
                </div>
                <div class="fluko-tiles fluko-maps-choice" role="radiogroup" aria-label="<?php esc_attr_e('Map', 'fluko-region-maps'); ?>">
                    <?php foreach ($choices as $id => $name) : ?>
                        <label class="fluko-tile">
                            <input class="fluko-tile__input" type="radio" name="geography" value="<?php echo esc_attr($id); ?>" required <?php checked($id, $choice); ?>>
                            <img class="fluko-tile__media" src="<?php echo esc_url($this->thumbnail->blankUrl($id)); ?>" alt="" loading="lazy">
                            <span class="fluko-tile__title"><?php echo esc_html($name); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="fluko-admin__field-hint" data-choice-nothing hidden><?php esc_html_e('No map with this name.', 'fluko-region-maps'); ?></p>
                </div>
            </div>
            <div class="fluko-admin__actions">
                <button type="submit" class="fluko-btn fluko-btn--accent"><?php esc_html_e('Create the map', 'fluko-region-maps'); ?></button>
            </div>
        </form>
        <?php
        $this->renderOwn();
        $this->renderDialog();
    }

    private function renderOwn(): void
    {
        $own = $this->outlines->titles();

        if ($own === []) {
            return;
        }
        ?>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Your outlines', 'fluko-region-maps'); ?></h2>
            <ul class="fluko-maps-own">
                <?php foreach ($own as $map => $title) : ?>
                    <?php $uses = $this->outlines->uses($map); ?>
                    <li>
                        <span><?php echo esc_html($title); ?></span>
                        <?php if ($uses > 0) : ?>
                            <span class="fluko-admin__field-hint"><?php
                                /* translators: %s: number of maps. */
                                echo esc_html(sprintf(_n('Used by %s map', 'Used by %s maps', $uses, 'fluko-region-maps'), number_format_i18n($uses)));
                            ?></span>
                        <?php else : ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <input type="hidden" name="action" value="<?php echo esc_attr(MapsTab::ACTION); ?>">
                                <input type="hidden" name="outlines" value="<?php echo esc_attr($map); ?>">
                                <?php wp_nonce_field(MapsTab::ACTION, '_wpnonce', false); ?>
                                <button type="submit" name="do" value="delete-outlines" class="fluko-btn fluko-btn--line fluko-btn--sm"
                                    data-fluko-confirm="<?php esc_attr_e('Delete these outlines forever? This cannot be undone.', 'fluko-region-maps'); ?>"
                                    aria-label="<?php
                                    /* translators: %s: name of the outlines. */
                                    echo esc_attr(sprintf(__('Delete %s', 'fluko-region-maps'), $title)); ?>"><?php esc_html_e('Delete', 'fluko-region-maps'); ?></button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php
    }

    private function renderDialog(): void
    {
        ?>
        <dialog class="fluko-admin fluko-dialog" id="fluko-maps-own" aria-labelledby="fluko-maps-own-heading" data-own
            data-api="<?php echo esc_url(rest_url(StatusController::NAMESPACE . '/outlines')); ?>"
            data-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>"
            data-next="<?php echo esc_url(add_query_arg('view', 'new', $this->info->settingsUrl())); ?>">
            <div class="fluko-dialog__head">
                <div>
                    <h2 class="fluko-dialog__title" id="fluko-maps-own-heading"><?php esc_html_e('Upload outlines', 'fluko-region-maps'); ?></h2>
                    <p class="fluko-dialog__lead"><?php esc_html_e('For a country that is not in the list, districts, or your sales areas.', 'fluko-region-maps'); ?></p>
                </div>
                <button type="button" class="fluko-dialog__close" data-fluko-dialog-close aria-label="<?php esc_attr_e('Close', 'fluko-region-maps'); ?>">
                    <svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M3.5 3.5l9 9m0-9l-9 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" fill="none"/></svg>
                </button>
            </div>
            <div class="fluko-dialog__body">
                <div class="fluko-admin__fields">
                    <div class="fluko-admin__field">
                        <label class="fluko-label" for="fluko-maps-own-file"><?php esc_html_e('GeoJSON file', 'fluko-region-maps'); ?></label>
                        <input class="fluko-field fluko-field--file" type="file" id="fluko-maps-own-file" accept=".geojson,.json,application/geo+json,application/json" aria-describedby="fluko-maps-own-file-hint" data-own-file>
                        <p class="fluko-admin__field-hint" id="fluko-maps-own-file-hint"><?php esc_html_e('Up to 1000 regions with longitude and latitude. The file stays on your computer, only simplified outlines are saved. Check that its license lets you publish it.', 'fluko-region-maps'); ?></p>
                    </div>
                    <div class="fluko-maps-own-fields" data-own-fields hidden>
                        <div class="fluko-admin__field">
                            <label class="fluko-label" for="fluko-maps-own-title"><?php esc_html_e('Name', 'fluko-region-maps'); ?></label>
                            <input class="fluko-field" type="text" id="fluko-maps-own-title" maxlength="190" autocomplete="off" data-own-title>
                        </div>
                        <div class="fluko-admin__field">
                            <label class="fluko-label" for="fluko-maps-own-name"><?php esc_html_e('Names of regions', 'fluko-region-maps'); ?></label>
                            <select class="fluko-field" id="fluko-maps-own-name" data-own-name></select>
                        </div>
                        <div class="fluko-admin__field">
                            <label class="fluko-label" for="fluko-maps-own-code"><?php esc_html_e('Codes of regions', 'fluko-region-maps'); ?></label>
                            <select class="fluko-field" id="fluko-maps-own-code" aria-describedby="fluko-maps-own-code-hint" data-own-code></select>
                            <p class="fluko-admin__field-hint" id="fluko-maps-own-code-hint"><?php esc_html_e('Tables find a region by its code or name.', 'fluko-region-maps'); ?></p>
                        </div>
                        <label class="fluko-check" hidden>
                            <input type="checkbox" class="fluko-check__input" autocomplete="off" data-own-near>
                            <span><?php esc_html_e('Leave out remote islands, they make the map small', 'fluko-region-maps'); ?></span>
                        </label>
                    </div>
                </div>
                <div data-own-report role="status"></div>
                <div class="fluko-maps-own-preview" data-own-preview hidden></div>
            </div>
            <div class="fluko-dialog__foot">
                <button type="button" class="fluko-btn fluko-btn--line" data-fluko-dialog-close><?php esc_html_e('Cancel', 'fluko-region-maps'); ?></button>
                <button type="button" class="fluko-btn fluko-btn--accent" data-own-save disabled><?php esc_html_e('Save the outlines', 'fluko-region-maps'); ?></button>
            </div>
        </dialog>
        <?php
    }
}
