<?php

declare(strict_types=1);

namespace Fluko\Maps\Admin;

use Fluko\Maps\Api\MapsController;
use Fluko\Maps\Api\StatusController;
use Fluko\Maps\Domain\Geo\Geography;
use Fluko\Maps\Domain\Geo\RegionFinder;
use Fluko\Maps\Domain\Map\HintText;
use Fluko\Maps\Domain\Map\MapSettings;
use Fluko\Maps\Frontend\MapOutput;
use Fluko\Maps\Infrastructure\Maps\MapCatalogue;
use Fluko\Maps\Infrastructure\Maps\MapStore;
use Fluko\Maps\Infrastructure\Maps\MapUsage;
use Fluko\Maps\Infrastructure\Maps\Pictures;
use Fluko\Maps\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Editor of one map: the drawing on the left, the data of the chosen regions
 * or the look of the map on the right, all regions as a table below. The
 * page holds the markup, assets/src/js/_editor.js keeps the data.
 */
final class MapEditor
{
    public function __construct(
        private readonly PluginInfo $info,
        private readonly MapStore $store,
        private readonly MapCatalogue $catalogue,
        private readonly MapsController $api,
        private readonly MapUsage $usage,
        private readonly Pictures $pictures,
    ) {}

    public static function url(PluginInfo $info, int $id): string
    {
        return add_query_arg('map', $id, $info->settingsUrl());
    }

    /** False when there is no such map. */
    public function render(int $id): bool
    {
        $settings = $this->store->find($id);
        $map = $settings === null ? null : $this->catalogue->get($settings->map);

        if ($settings === null || $map === null) {
            printf('<div class="fluko-admin__message fluko-admin__message--error" role="status"><p>%s</p></div>', esc_html__('This map does not exist or is in the trash.', 'fluko-region-maps'));

            return false;
        }

        $shortcode = sprintf('[%s id="%d"]', MapOutput::SHORTCODE, $id);
        ?>
        <form class="fluko-maps-editor" data-fluko-maps-editor data-state="<?php echo esc_attr((string) wp_json_encode($this->state($id, $settings, $map))); ?>" novalidate>
            <noscript><div class="fluko-admin__message fluko-admin__message--warning"><p><?php esc_html_e('The editor needs JavaScript. The map on the site works without it.', 'fluko-region-maps'); ?></p></div></noscript>
            <section class="fluko-admin__card">
                <div class="fluko-admin__card-head">
                    <div class="fluko-admin__field">
                        <label class="fluko-label" for="fluko-maps-title"><?php esc_html_e('Name', 'fluko-region-maps'); ?></label>
                        <input class="fluko-field" type="text" id="fluko-maps-title" value="<?php echo esc_attr(get_post_field('post_title', $id, 'raw')); ?>" maxlength="190" required data-title>
                    </div>
                    <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($this->info->settingsUrl()); ?>"><?php esc_html_e('Back to the maps', 'fluko-region-maps'); ?></a>
                </div>
                <div class="fluko-maps-editor__bar">
                    <fieldset class="fluko-segment">
                        <legend class="screen-reader-text"><?php esc_html_e('What to edit', 'fluko-region-maps'); ?></legend>
                        <?php foreach (['regions' => __('Regions', 'fluko-region-maps'), 'markers' => __('Markers', 'fluko-region-maps'), 'table' => __('Table', 'fluko-region-maps'), 'sheets' => __('Google Sheets', 'fluko-region-maps'), 'look' => __('Appearance', 'fluko-region-maps')] as $view => $label) : ?>
                            <label><input type="radio" name="view" value="<?php echo esc_attr($view); ?>" autocomplete="off" <?php checked($view, 'regions'); ?>><span><?php echo esc_html($label); ?></span></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <span class="fluko-maps-list__code">
                        <code><?php echo esc_html($shortcode); ?></code>
                        <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-fluko-copy="<?php echo esc_attr($shortcode); ?>"><?php esc_html_e('Copy', 'fluko-region-maps'); ?></button>
                    </span>
                </div>
                <?php UsageText::render($this->usage->all()[$id] ?? []); ?>
            </section>

            <div class="fluko-maps-editor__split" data-view="regions markers sheets look">
                <section class="fluko-admin__card fluko-maps-editor__map">
                    <div class="fluko-maps-editor__stage" data-stage>
                        <?php $this->renderDrawing($map, $settings); ?>
                        <div class="fluko-maps-editor__zoom" data-zoom-bar="1" hidden="hidden">
                            <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-zoom="in" aria-label="<?php esc_attr_e('Zoom in', 'fluko-region-maps'); ?>" title="<?php esc_attr_e('Zoom in', 'fluko-region-maps'); ?>"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M12 5v14"/></svg></button>
                            <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-zoom="out" aria-label="<?php esc_attr_e('Zoom out', 'fluko-region-maps'); ?>" title="<?php esc_attr_e('Zoom out', 'fluko-region-maps'); ?>" hidden="hidden"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/></svg></button>
                            <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-zoom="all" aria-label="<?php esc_attr_e('Show the whole map', 'fluko-region-maps'); ?>" title="<?php esc_attr_e('Show the whole map', 'fluko-region-maps'); ?>" hidden="hidden"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3H5a2 2 0 0 0-2 2v3M21 8V5a2 2 0 0 0-2-2h-3M3 16v3a2 2 0 0 0 2 2h3M16 21h3a2 2 0 0 0 2-2v-3"/></svg></button>
                        </div>
                    </div>
                    <ul class="fluko-maps-editor__legend" data-legend aria-label="<?php esc_attr_e('Legend', 'fluko-region-maps'); ?>"></ul>
                    <p class="fluko-admin__field-hint" data-view="regions"><?php esc_html_e('Click a region to edit it. Hold Ctrl or Shift to choose several.', 'fluko-region-maps'); ?></p>
                    <p class="fluko-admin__field-hint" data-view="markers" hidden><?php esc_html_e('Click the map to add a marker. Drag a marker to move it.', 'fluko-region-maps'); ?></p>
                </section>
                <div class="fluko-admin__stack" data-view="regions"><?php $this->renderRegions(); ?></div>
                <div class="fluko-admin__stack" data-view="markers" hidden><?php $this->renderMarkers(); ?></div>
                <div class="fluko-admin__stack" data-view="sheets" hidden><?php $this->renderSheets($id, $settings); ?></div>
                <div class="fluko-admin__stack" data-view="look" hidden><?php $this->renderLook($settings); ?></div>
            </div>
            <section class="fluko-admin__card" data-view="table" hidden><?php $this->renderTable(); ?></section>

            <div class="fluko-admin__message fluko-admin__message--error" data-error role="alert" hidden><p></p></div>
            <div class="fluko-admin__savebar" data-fluko-state="clean" data-savebar>
                <span class="fluko-status fluko-status--ok" data-status role="status"><?php esc_html_e('All changes saved', 'fluko-region-maps'); ?></span>
                <button type="submit" class="fluko-btn fluko-btn--accent"><?php esc_html_e('Save', 'fluko-region-maps'); ?></button>
            </div>
        </form>
        <?php
        $this->renderUpload(false);
        $this->renderUpload(true);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function state(int $id, MapSettings $settings, Geography $map): array
    {
        $names = [];

        foreach (array_keys($map->regions) as $code) {
            $names[(string) $code] = $map->name((string) $code, determine_locale());
        }

        uasort($names, static fn(string $a, string $b): int => RegionFinder::key($a) <=> RegionFinder::key($b));

        return [
            'id' => $id,
            'version' => $this->store->version($id),
            'api' => rest_url(StatusController::NAMESPACE),
            'map' => ['w' => $map->width, 'h' => $map->height, 'g' => $map->lookups],
            'nonce' => wp_create_nonce('wp_rest'),
            'settings' => ['regions' => (object) $settings->regions] + $settings->toArray(),
            'images' => (object) $this->pictures->thumbnails($settings->images()),
            'palette' => MapSettings::PALETTE,
            'groupLimit' => MapSettings::GROUP_LIMIT,
            // Pairs, because JavaScript would sort numeric keys first.
            'names' => array_map(null, array_map('strval', array_keys($names)), array_values($names)),
        ] + $this->api->look($settings);
    }

    /** The mouse way to choose regions, the list next to it does the same for the keyboard. */
    private function renderDrawing(Geography $map, MapSettings $settings): void
    {
        $colors = $settings->colors();
        ?>
        <svg class="fluko-maps-editor__drawing" viewBox="0 0 <?php echo esc_attr($map->width . ' ' . $map->height); ?>" aria-hidden="true" data-drawing
            style="--fluko-maps-line: <?php echo esc_attr((string) round($map->width / 1300, 2)); ?>" stroke="<?php echo esc_attr($settings->borderColor); ?>">
            <?php foreach ($map->frames as $frame) : ?>
                <rect x="<?php echo esc_attr((string) $frame[0]); ?>" y="<?php echo esc_attr((string) $frame[1]); ?>" width="<?php echo esc_attr((string) $frame[2]); ?>" height="<?php echo esc_attr((string) $frame[3]); ?>"/>
            <?php endforeach; ?>
            <?php foreach ($map->regions as $code => $region) : ?>
                <g data-region="<?php echo esc_attr((string) $code); ?>" fill="<?php echo esc_attr($colors[$code] ?? $settings->emptyColor); ?>">
                    <path d="<?php echo esc_attr($region['d']); ?>"/>
                    <?php if (! empty($region['s'])) : ?>
                        <circle cx="<?php echo esc_attr((string) $region['c'][0]); ?>" cy="<?php echo esc_attr((string) $region['c'][1]); ?>" r="<?php echo esc_attr((string) round($map->width / 170, 1)); ?>"/>
                    <?php endif; ?>
                </g>
            <?php endforeach; ?>
            <g data-labels></g>
            <g data-markers></g>
        </svg>
        <?php
    }

    private function renderRegions(): void
    {
        ?>
        <section class="fluko-admin__card">
            <div class="fluko-admin__field">
                <label class="fluko-label" for="fluko-maps-find"><?php esc_html_e('Find a region', 'fluko-region-maps'); ?></label>
                <input class="fluko-field fluko-field--sm" type="search" id="fluko-maps-find" autocomplete="off" data-find>
            </div>
            <div class="fluko-maps-editor__list" data-list role="group" aria-label="<?php esc_attr_e('Regions', 'fluko-region-maps'); ?>"></div>
            <p class="fluko-admin__field-hint" data-nothing hidden><?php esc_html_e('No region with this name.', 'fluko-region-maps'); ?></p>
        </section>
        <section class="fluko-admin__card" data-region-form>
            <div class="fluko-admin__card-head">
                <h2 class="fluko-admin__card-title" data-chosen aria-live="polite"><?php esc_html_e('No region chosen', 'fluko-region-maps'); ?></h2>
                <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-unselect hidden><?php esc_html_e('Deselect', 'fluko-region-maps'); ?></button>
            </div>
            <p class="fluko-admin__hint" data-region-hint><?php esc_html_e('Choose regions on the map or in the list. A color or a hint given to several regions goes to all of them.', 'fluko-region-maps'); ?></p>
            <div class="fluko-admin__fields" data-region-fields hidden>
                <label class="fluko-check">
                    <input type="checkbox" class="fluko-check__input" data-field="show">
                    <span><?php esc_html_e('Highlight on the map', 'fluko-region-maps'); ?></span>
                </label>
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-maps-value"><?php esc_html_e('Value', 'fluko-region-maps'); ?></label>
                    <input class="fluko-field" type="text" inputmode="decimal" id="fluko-maps-value" autocomplete="off" data-field="value" aria-describedby="fluko-maps-value-hint">
                    <p class="fluko-admin__field-hint" id="fluko-maps-value-hint"><?php esc_html_e('A number. It sets the color and shows in the hint.', 'fluko-region-maps'); ?></p>
                </div>
                <?php $this->renderPicks('data-region-group'); ?>
                <div class="fluko-admin__field">
                    <label class="fluko-check">
                        <input type="checkbox" class="fluko-check__input" data-field="own-color">
                        <span><?php esc_html_e('Own color', 'fluko-region-maps'); ?></span>
                    </label>
                    <input class="fluko-field fluko-maps-color" type="color" data-field="color" aria-label="<?php esc_attr_e('Color of the region', 'fluko-region-maps'); ?>" hidden>
                </div>
                <?php $this->renderHint('data-field="text"', __('Text of the hint', 'fluko-region-maps')); ?>
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-maps-link"><?php esc_html_e('Link', 'fluko-region-maps'); ?></label>
                    <input class="fluko-field" type="text" inputmode="url" id="fluko-maps-link" autocomplete="off" placeholder="https://" data-field="link">
                </div>
                <p class="fluko-maps-editor__problem" data-field-problem role="alert" hidden></p>
            </div>
            <div class="fluko-admin__actions" data-region-actions hidden>
                <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-clear><?php esc_html_e('Clear the data', 'fluko-region-maps'); ?></button>
            </div>
        </section>
        <?php
    }

    private function renderHint(string $attribute, string $label): void
    {
        $id = 'fluko-maps-' . trim(str_replace(['data-', '="', '"'], ['', '-', ''], $attribute));
        ?>
        <div class="fluko-admin__field fluko-maps-editor__hint-field" data-hint-box>
            <label class="fluko-label" for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
            <div class="fluko-maps-editor__marks">
                <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-mark="bold" aria-label="<?php esc_attr_e('Bold', 'fluko-region-maps'); ?>" title="<?php esc_attr_e('Bold', 'fluko-region-maps'); ?>"><b>B</b></button>
                <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-mark="italic" aria-label="<?php esc_attr_e('Italic', 'fluko-region-maps'); ?>" title="<?php esc_attr_e('Italic', 'fluko-region-maps'); ?>"><i>I</i></button>
                <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-mark="link"><?php esc_html_e('Link', 'fluko-region-maps'); ?></button>
            </div>
            <textarea class="fluko-field" id="<?php echo esc_attr($id); ?>" rows="3" maxlength="<?php echo esc_attr((string) HintText::LIMIT); ?>" <?php echo $attribute; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed string from this class.?>></textarea>
            <div class="fluko-maps-editor__picture">
                <img src="" alt="" width="56" height="56" data-picture hidden>
                <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-picture-choose><?php esc_html_e('Add a picture', 'fluko-region-maps'); ?></button>
                <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-picture-remove hidden><?php esc_html_e('Remove', 'fluko-region-maps'); ?></button>
            </div>
        </div>
        <?php
    }

    private function renderPicks(string $attribute): void
    {
        ?>
        <div class="fluko-admin__field fluko-maps-editor__picks">
            <span class="fluko-label"><?php esc_html_e('Group', 'fluko-region-maps'); ?></span>
            <div role="group" aria-label="<?php esc_attr_e('Group', 'fluko-region-maps'); ?>" <?php echo esc_attr($attribute); ?>></div>
            <p class="fluko-admin__field-hint"><?php esc_html_e('Groups give colors a name in the legend. Create them on the Appearance tab.', 'fluko-region-maps'); ?></p>
        </div>
        <?php
    }

    private function renderMarkers(): void
    {
        ?>
        <section class="fluko-admin__card">
            <div class="fluko-admin__card-head">
                <h2 class="fluko-admin__card-title"><?php esc_html_e('Markers', 'fluko-region-maps'); ?> <span class="fluko-maps-editor__count" data-marker-count></span></h2>
                <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-marker-add><?php esc_html_e('Add a marker', 'fluko-region-maps'); ?></button>
            </div>
            <p class="fluko-admin__hint" data-marker-empty><?php esc_html_e('Branches, shops, dealers: a marker shows a name and an address and can lead to a page.', 'fluko-region-maps'); ?></p>
            <div class="fluko-admin__field" data-marker-filter hidden>
                <label class="fluko-label" for="fluko-maps-marker-find"><?php esc_html_e('Find a marker', 'fluko-region-maps'); ?></label>
                <input class="fluko-field fluko-field--sm" type="search" id="fluko-maps-marker-find" autocomplete="off" data-marker-find>
            </div>
            <div class="fluko-maps-editor__list" data-marker-list role="group" aria-label="<?php esc_attr_e('Markers', 'fluko-region-maps'); ?>"></div>
            <p class="fluko-admin__field-hint" data-marker-nothing hidden><?php esc_html_e('No marker with this name.', 'fluko-region-maps'); ?></p>
            <div class="fluko-admin__actions">
                <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-download-markers><?php esc_html_e('Download CSV', 'fluko-region-maps'); ?></button>
                <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-fluko-dialog-open="fluko-maps-upload-markers"><?php esc_html_e('Upload CSV', 'fluko-region-maps'); ?></button>
            </div>
        </section>
        <section class="fluko-admin__card" data-marker-form hidden>
            <h2 class="fluko-admin__card-title" data-marker-name></h2>
            <div class="fluko-admin__fields" data-marker-fields>
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-maps-marker-title"><?php esc_html_e('Name', 'fluko-region-maps'); ?></label>
                    <input class="fluko-field" type="text" id="fluko-maps-marker-title" maxlength="120" autocomplete="off" data-marker="title">
                </div>
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-maps-marker-place"><?php esc_html_e('Latitude and longitude', 'fluko-region-maps'); ?></label>
                    <input class="fluko-field" type="text" id="fluko-maps-marker-place" autocomplete="off" data-marker="place" aria-describedby="fluko-maps-marker-place-hint">
                    <p class="fluko-admin__field-hint" id="fluko-maps-marker-place-hint"><?php esc_html_e('Click the map, or paste the numbers or a link from an online map.', 'fluko-region-maps'); ?></p>
                    <p class="fluko-maps-editor__problem" data-marker-outside hidden><?php esc_html_e('This place is outside the map, visitors will not see the marker.', 'fluko-region-maps'); ?></p>
                </div>
                <?php $this->renderHint('data-marker="text"', __('Address or other text', 'fluko-region-maps')); ?>
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-maps-marker-link"><?php esc_html_e('Link', 'fluko-region-maps'); ?></label>
                    <input class="fluko-field" type="text" inputmode="url" id="fluko-maps-marker-link" autocomplete="off" placeholder="https://" data-marker="link">
                </div>
                <?php $this->renderPicks('data-marker-group'); ?>
                <div class="fluko-admin__field">
                    <label class="fluko-check">
                        <input type="checkbox" class="fluko-check__input" autocomplete="off" data-marker="own-color">
                        <span><?php esc_html_e('Own color', 'fluko-region-maps'); ?></span>
                    </label>
                    <input class="fluko-field fluko-maps-color" type="color" data-marker="color" aria-label="<?php esc_attr_e('Color of the marker', 'fluko-region-maps'); ?>" hidden>
                </div>
                <p class="fluko-maps-editor__problem" data-marker-problem role="alert" hidden></p>
            </div>
            <div class="fluko-admin__actions">
                <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-marker-delete><?php esc_html_e('Delete the marker', 'fluko-region-maps'); ?></button>
            </div>
        </section>
        <?php
    }

    private function renderSheets(int $id, MapSettings $settings): void
    {
        $status = SheetText::status($this->store->sheetState($id));
        $links = [
            'regions_sheet' => [__('Sheet with regions', 'fluko-region-maps'), $settings->regionsSheet, __('Columns: Region, Value, Group, Color, Text, Link, Image. Regions that are not in the sheet are not highlighted.', 'fluko-region-maps')],
            'markers_sheet' => [__('Sheet with markers', 'fluko-region-maps'), $settings->markersSheet, __('Columns: Name, Latitude, Longitude, Address, Group, Color, Link, Image. The sheet replaces the markers of the map.', 'fluko-region-maps')],
        ];
        ?>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Google Sheets', 'fluko-region-maps'); ?></h2>
            <p class="fluko-admin__hint"><?php esc_html_e('Keep the data in a sheet and the map follows it. Open the sheet to anyone with the link and paste the link here. If Google does not answer, the map keeps its data.', 'fluko-region-maps'); ?></p>
            <div class="fluko-admin__fields">
                <?php foreach ($links as $key => [$label, $value, $hint]) : ?>
                    <div class="fluko-admin__field">
                        <label class="fluko-label" for="fluko-maps-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label>
                        <input class="fluko-field" type="text" inputmode="url" id="fluko-maps-<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($value); ?>" maxlength="500" autocomplete="off" placeholder="https://docs.google.com/spreadsheets/" data-sheet="<?php echo esc_attr($key); ?>" aria-describedby="fluko-maps-<?php echo esc_attr($key); ?>-hint">
                        <p class="fluko-admin__field-hint" id="fluko-maps-<?php echo esc_attr($key); ?>-hint"><?php echo esc_html($hint); ?></p>
                    </div>
                <?php endforeach; ?>
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-maps-sheets-every"><?php esc_html_e('Update the map', 'fluko-region-maps'); ?></label>
                    <select class="fluko-field" id="fluko-maps-sheets-every" autocomplete="off" data-setting="sheets_every">
                        <?php foreach ([MapSettings::EVERY_HOUR => __('Every hour', 'fluko-region-maps'), MapSettings::EVERY_DAY => __('Once a day', 'fluko-region-maps'), MapSettings::NEVER => __('Only with the button below', 'fluko-region-maps')] as $value => $label) : ?>
                            <option value="<?php echo esc_attr($value); ?>" <?php selected($value, $settings->sheetsEvery); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($status !== '') : ?>
                        <p class="fluko-admin__field-hint"><?php echo esc_html($status); ?></p>
                    <?php endif; ?>
                </div>
                <p class="fluko-maps-editor__problem" data-sheet-problem role="alert" hidden></p>
            </div>
            <div class="fluko-admin__actions">
                <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-sheets-read><?php esc_html_e('Get the data now', 'fluko-region-maps'); ?></button>
            </div>
            <div data-sheets-report role="status"></div>
        </section>
        <?php
    }

    private function renderTable(): void
    {
        ?>
        <div class="fluko-admin__card-head">
            <div>
                <h2 class="fluko-admin__card-title"><?php esc_html_e('All regions', 'fluko-region-maps'); ?></h2>
                <p class="fluko-admin__hint"><?php esc_html_e('Download the table, fill it in a spreadsheet and upload it back.', 'fluko-region-maps'); ?></p>
            </div>
            <div class="fluko-admin__actions">
                <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-download><?php esc_html_e('Download CSV', 'fluko-region-maps'); ?></button>
                <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-fluko-dialog-open="fluko-maps-upload"><?php esc_html_e('Upload CSV', 'fluko-region-maps'); ?></button>
            </div>
        </div>
        <div class="fluko-admin__filters">
            <div class="fluko-admin__field">
                <label class="fluko-label" for="fluko-maps-table-find"><?php esc_html_e('Find a region', 'fluko-region-maps'); ?></label>
                <input class="fluko-field fluko-field--sm" type="search" id="fluko-maps-table-find" autocomplete="off" data-table-find>
            </div>
            <label class="fluko-check">
                <input type="checkbox" class="fluko-check__input" autocomplete="off" data-table-filled>
                <span><?php esc_html_e('Highlighted only', 'fluko-region-maps'); ?></span>
            </label>
        </div>
        <table class="fluko-rows fluko-maps-table">
            <thead>
                <tr>
                    <th><?php esc_html_e('Region', 'fluko-region-maps'); ?></th>
                    <th><?php esc_html_e('Value', 'fluko-region-maps'); ?></th>
                    <th><?php esc_html_e('Group', 'fluko-region-maps'); ?></th>
                    <th><?php esc_html_e('Color', 'fluko-region-maps'); ?></th>
                    <th><?php esc_html_e('Text of the hint', 'fluko-region-maps'); ?></th>
                    <th><?php esc_html_e('Link', 'fluko-region-maps'); ?></th>
                </tr>
            </thead>
            <tbody data-table></tbody>
        </table>
        <datalist id="fluko-maps-group-names" data-group-names></datalist>
        <?php
    }

    private function renderLook(MapSettings $settings): void
    {
        $data = $settings->toArray();
        $color = static function (string $key, string $label) use ($data): void {
            printf(
                '<div class="fluko-admin__field"><label class="fluko-label" for="fluko-maps-%1$s">%2$s</label><input class="fluko-field fluko-maps-color" type="color" id="fluko-maps-%1$s" value="%3$s" data-setting="%1$s"></div>',
                esc_attr($key),
                esc_html($label),
                esc_attr((string) $data[$key]),
            );
        };
        $check = static function (string $key, string $label) use ($data): void {
            printf(
                '<label class="fluko-check"><input type="checkbox" class="fluko-check__input" data-setting="%s" autocomplete="off" %s><span>%s</span></label>',
                esc_attr($key),
                checked(! empty($data[$key]), true, false),
                esc_html($label),
            );
        };
        ?>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Colors', 'fluko-region-maps'); ?></h2>
            <div class="fluko-maps-editor__colors">
                <?php $color('region_color', __('Highlighted', 'fluko-region-maps')); ?>
                <?php $color('empty_color', __('Other regions', 'fluko-region-maps')); ?>
                <?php $color('border_color', __('Borders', 'fluko-region-maps')); ?>
            </div>
        </section>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Color by value', 'fluko-region-maps'); ?></h2>
            <p class="fluko-admin__hint"><?php esc_html_e('Works for regions that have a value and no color of their own.', 'fluko-region-maps'); ?></p>
            <div class="fluko-admin__fields">
                <div class="fluko-maps-editor__colors">
                    <?php $color('from_color', __('Lowest', 'fluko-region-maps')); ?>
                    <?php $color('to_color', __('Highest', 'fluko-region-maps')); ?>
                    <div class="fluko-admin__field">
                        <label class="fluko-label" for="fluko-maps-steps"><?php esc_html_e('Steps', 'fluko-region-maps'); ?></label>
                        <select class="fluko-field" id="fluko-maps-steps" autocomplete="off" data-setting="steps">
                            <?php foreach (range(2, 7) as $steps) : ?>
                                <option value="<?php echo esc_attr((string) $steps); ?>" <?php selected($steps, $settings->steps); ?>><?php echo esc_html((string) $steps); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-maps-method"><?php esc_html_e('How to divide', 'fluko-region-maps'); ?></label>
                    <select class="fluko-field" id="fluko-maps-method" autocomplete="off" data-setting="equal_count" aria-describedby="fluko-maps-method-hint">
                        <option value="0" <?php selected($settings->equalCount, false); ?>><?php esc_html_e('Equal ranges', 'fluko-region-maps'); ?></option>
                        <option value="1" <?php selected($settings->equalCount, true); ?>><?php esc_html_e('Equal number of regions', 'fluko-region-maps'); ?></option>
                    </select>
                    <p class="fluko-admin__field-hint" id="fluko-maps-method-hint"><?php esc_html_e('Choose the second one when a few regions are far ahead of the rest.', 'fluko-region-maps'); ?></p>
                </div>
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-maps-unit"><?php esc_html_e('Unit after the number', 'fluko-region-maps'); ?></label>
                    <input class="fluko-field" type="text" id="fluko-maps-unit" value="<?php echo esc_attr($settings->unit); ?>" maxlength="30" autocomplete="off" data-setting="unit">
                </div>
            </div>
        </section>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Groups and legend', 'fluko-region-maps'); ?></h2>
            <p class="fluko-admin__hint"><?php esc_html_e('Tell visitors what colors mean, for example "Office" and "Opens soon". Then choose a group for a region or a marker.', 'fluko-region-maps'); ?></p>
            <div class="fluko-admin__fields">
                <div class="fluko-maps-editor__groups" data-groups></div>
                <div><button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-group-add><?php esc_html_e('Add a group', 'fluko-region-maps'); ?></button></div>
                <?php $check('legend', __('Show the legend', 'fluko-region-maps')); ?>
                <?php $check('filter', __('Buttons to show markers of one group', 'fluko-region-maps')); ?>
            </div>
        </section>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Labels on the map', 'fluko-region-maps'); ?></h2>
            <div class="fluko-admin__fields">
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-maps-labels"><?php esc_html_e('What to write on regions', 'fluko-region-maps'); ?></label>
                    <select class="fluko-field" id="fluko-maps-labels" autocomplete="off" data-setting="labels" aria-describedby="fluko-maps-labels-hint">
                        <?php foreach ([MapSettings::LABELS_NONE => __('Nothing', 'fluko-region-maps'), MapSettings::LABELS_NAME => __('Names', 'fluko-region-maps'), MapSettings::LABELS_CODE => __('Codes, for example TX', 'fluko-region-maps'), MapSettings::LABELS_VALUE => __('Values', 'fluko-region-maps')] as $value => $label) : ?>
                            <option value="<?php echo esc_attr($value); ?>" <?php selected($value, $settings->labels); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="fluko-admin__field-hint" id="fluko-maps-labels-hint"><?php esc_html_e('A label that does not fit its region is left out. A wider map has more of them than a phone.', 'fluko-region-maps'); ?></p>
                </div>
                <?php $check('labels_all', __('Also on regions that are not highlighted', 'fluko-region-maps')); ?>
            </div>
        </section>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Markers', 'fluko-region-maps'); ?></h2>
            <div class="fluko-maps-editor__colors">
                <?php $color('marker_color', __('Color', 'fluko-region-maps')); ?>
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-maps-marker-shape"><?php esc_html_e('Shape', 'fluko-region-maps'); ?></label>
                    <select class="fluko-field" id="fluko-maps-marker-shape" autocomplete="off" data-setting="marker_shape">
                        <option value="<?php echo esc_attr(MapSettings::PIN); ?>" <?php selected($settings->markerShape, MapSettings::PIN); ?>><?php esc_html_e('Pin', 'fluko-region-maps'); ?></option>
                        <option value="<?php echo esc_attr(MapSettings::DOT); ?>" <?php selected($settings->markerShape, MapSettings::DOT); ?>><?php esc_html_e('Dot', 'fluko-region-maps'); ?></option>
                    </select>
                </div>
            </div>
        </section>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('On the page', 'fluko-region-maps'); ?></h2>
            <div class="fluko-admin__fields">
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-maps-regions-list"><?php esc_html_e('Lists of regions and markers', 'fluko-region-maps'); ?></label>
                    <select class="fluko-field" id="fluko-maps-regions-list" autocomplete="off" data-setting="list" aria-describedby="fluko-maps-regions-list-hint">
                        <?php foreach ([MapSettings::LIST_CLOSED => __('Closed, opens on click', 'fluko-region-maps'), MapSettings::LIST_OPEN => __('Open', 'fluko-region-maps'), MapSettings::LIST_HIDDEN => __('Hidden', 'fluko-region-maps')] as $value => $label) : ?>
                            <option value="<?php echo esc_attr($value); ?>" <?php selected($value, $settings->list); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="fluko-admin__field-hint" id="fluko-maps-regions-list-hint"><?php esc_html_e('They stand under the map. On a phone small regions are hard to tap, a list helps there.', 'fluko-region-maps'); ?></p>
                </div>
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-maps-width"><?php esc_html_e('Greatest width, px', 'fluko-region-maps'); ?></label>
                    <input class="fluko-field" type="number" min="0" max="4000" step="10" id="fluko-maps-width" value="<?php echo esc_attr($settings->maxWidth > 0 ? (string) $settings->maxWidth : ''); ?>" autocomplete="off" data-setting="max_width" aria-describedby="fluko-maps-width-hint">
                    <p class="fluko-admin__field-hint" id="fluko-maps-width-hint"><?php esc_html_e('Empty: as wide as the content of the page.', 'fluko-region-maps'); ?></p>
                </div>
                <?php $check('zoom', __('Let visitors zoom in', 'fluko-region-maps')); ?>
                <?php $check('new_tab', __('Open links in a new tab', 'fluko-region-maps')); ?>
            </div>
        </section>
        <?php
    }

    private function renderUpload(bool $isMarkers): void
    {
        $id = $isMarkers ? 'fluko-maps-upload-markers' : 'fluko-maps-upload';
        ?>
        <dialog class="fluko-admin fluko-dialog" id="<?php echo esc_attr($id); ?>" aria-labelledby="<?php echo esc_attr($id); ?>-title">
            <div class="fluko-dialog__head">
                <div>
                    <h2 class="fluko-dialog__title" id="<?php echo esc_attr($id); ?>-title"><?php esc_html_e('Upload CSV', 'fluko-region-maps'); ?></h2>
                    <p class="fluko-dialog__lead"><?php esc_html_e('Nothing changes until you apply the table.', 'fluko-region-maps'); ?></p>
                </div>
                <button type="button" class="fluko-dialog__close" data-fluko-dialog-close aria-label="<?php esc_attr_e('Close', 'fluko-region-maps'); ?>">
                    <svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M3.5 3.5l9 9m0-9l-9 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" fill="none"/></svg>
                </button>
            </div>
            <div class="fluko-dialog__body">
                <div class="fluko-admin__fields">
                    <div class="fluko-admin__field">
                        <label class="fluko-label" for="<?php echo esc_attr($id); ?>-file"><?php esc_html_e('File', 'fluko-region-maps'); ?></label>
                        <input class="fluko-field fluko-field--file" type="file" id="<?php echo esc_attr($id); ?>-file" accept=".csv,.tsv,.txt,text/csv,text/plain" data-file>
                    </div>
                    <div class="fluko-admin__field">
                        <label class="fluko-label" for="<?php echo esc_attr($id); ?>-paste"><?php esc_html_e('Or paste cells from a spreadsheet', 'fluko-region-maps'); ?></label>
                        <textarea class="fluko-field" id="<?php echo esc_attr($id); ?>-paste" rows="4" data-paste aria-describedby="<?php echo esc_attr($id); ?>-paste-hint"></textarea>
                        <p class="fluko-admin__field-hint" id="<?php echo esc_attr($id); ?>-paste-hint"><?php
                            echo $isMarkers
                                ? esc_html__('The first line holds the titles of the columns: Name, Latitude, Longitude, Address, Group, Color, Link, Image.', 'fluko-region-maps')
                                : esc_html__('A region is found by its code or name. The first line can hold the titles of the columns: Region, Value, Group, Color, Text, Link, Image.', 'fluko-region-maps');
        ?></p>
                    </div>
                    <label class="fluko-check">
                        <input type="checkbox" class="fluko-check__input" autocomplete="off" data-replace <?php checked($isMarkers); ?>>
                        <span><?php echo $isMarkers ? esc_html__('Remove the markers the map has now', 'fluko-region-maps') : esc_html__('Remove regions that are not in the table', 'fluko-region-maps'); ?></span>
                    </label>
                </div>
                <div data-report role="status"></div>
            </div>
            <div class="fluko-dialog__foot">
                <button type="button" class="fluko-btn fluko-btn--line" data-fluko-dialog-close><?php esc_html_e('Cancel', 'fluko-region-maps'); ?></button>
                <button type="button" class="fluko-btn fluko-btn--accent" data-apply disabled><?php esc_html_e('Apply', 'fluko-region-maps'); ?></button>
            </div>
        </dialog>
        <?php
    }
}
