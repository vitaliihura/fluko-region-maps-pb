<?php

declare(strict_types=1);

namespace Fluko\Maps\Admin;

use Fluko\Maps\Domain\Geo\Geography;
use Fluko\Maps\Domain\Import\ImportReading;
use Fluko\Maps\Domain\Import\MapGeoReader;
use Fluko\Maps\Frontend\MapOutput;
use Fluko\Maps\Infrastructure\Import\MapGeoSource;
use Fluko\Maps\Infrastructure\Maps\MapCatalogue;
use Fluko\Maps\Infrastructure\Maps\MapStore;
use Fluko\Maps\Infrastructure\Maps\MapUsage;
use Fluko\Maps\Infrastructure\Maps\Pictures;
use Fluko\Maps\Kernel\Hooks;
use Fluko\Maps\Kernel\Module;
use Fluko\Maps\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Transfer of maps from MapGeo: the owner first sees every map as it will look
 * and what stays behind, and only then chooses what to save.
 */
final class ImportScreen implements Module
{
    public const VIEW = 'import';

    private const ACTION = 'fluko_maps_import';
    private const PICTURE = 'fluko_maps_import_picture';
    private const PER_PAGE = 20;
    private const NAMES_SHOWN = 5;

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly MapGeoSource $source,
        private readonly MapStore $store,
        private readonly MapCatalogue $catalogue,
        private readonly Thumbnail $thumbnail,
        private readonly Pager $pager,
        private readonly MapUsage $usage,
        private readonly Pictures $pictures,
    ) {}

    public function register(): void
    {
        $this->hooks->action('admin_post_' . self::ACTION, [$this, 'import'], 10, 0);
        $this->hooks->action('admin_post_' . self::PICTURE, [$this, 'sendPicture'], 10, 0);
    }

    public function url(): string
    {
        return add_query_arg('view', self::VIEW, $this->info->settingsUrl());
    }

    public function isUseful(): bool
    {
        return $this->source->hasMaps();
    }

    public function import(): void
    {
        check_admin_referer(self::ACTION);

        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-region-maps'), '', ['response' => 403]);
        }

        $ids = isset($_POST['maps']) && is_array($_POST['maps']) ? array_unique(array_map('absint', wp_unslash($_POST['maps']))) : [];
        $page = isset($_POST['paged']) ? max(1, absint($_POST['paged'])) : 1;
        $done = 0;

        foreach (array_slice($ids, 0, self::PER_PAGE) as $id) {
            $done += $this->transfer($id) ? 1 : 0;
        }

        if ($ids === []) {
            Flash::error(__('Choose at least one map.', 'fluko-region-maps'));
        } elseif ($done < count($ids)) {
            /* translators: 1: number of transferred maps, 2: number of chosen maps. */
            Flash::error(sprintf(__('Transferred %1$d of %2$d maps. Try again with the rest.', 'fluko-region-maps'), $done, count($ids)));
        } else {
            /* translators: %d: number of maps. */
            Flash::success(sprintf(_n('%d map is transferred. Now replace the old shortcode on pages with the new one.', '%d maps are transferred. Now replace the old shortcodes on pages with the new ones.', $done, 'fluko-region-maps'), $done));
        }

        wp_safe_redirect($page > 1 ? add_query_arg('paged', $page, $this->url()) : $this->url());
        exit;
    }

    /** Picture of a map as it will look, before it is saved. */
    public function sendPicture(): void
    {
        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to open this page.', 'fluko-region-maps'), '', ['response' => 403]);
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, the address has to stay the same for the browser cache.
        $map = $this->source->find(isset($_GET['id']) ? absint($_GET['id']) : 0);
        $settings = $map === null ? null : $this->read($map['info'])->settings;
        $this->thumbnail->output($settings === null ? '' : $this->thumbnail->svg($settings));
    }

    public function render(int $page): void
    {
        ['maps' => $maps, 'total' => $total] = $this->source->page($page, self::PER_PAGE);
        $copies = $this->store->bySource(array_map(static fn(array $map): string => self::sourceKey($map['id']), $maps));
        $readings = array_map(fn(array $map): ImportReading => $this->read($map['info']), $maps);
        $canImport = array_filter($readings, static fn(ImportReading $reading): bool => $reading->settings !== null) !== [];
        ?>
        <form class="fluko-admin__card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
            <input type="hidden" name="paged" value="<?php echo esc_attr((string) $page); ?>">
            <?php wp_nonce_field(self::ACTION, '_wpnonce', false); ?>
            <div class="fluko-admin__card-head">
                <div>
                    <h2 class="fluko-admin__card-title"><?php esc_html_e('Transfer from MapGeo', 'fluko-region-maps'); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('Regions with their colors, hints and links and all markers become new maps here. Hints keep bold, italic and links, hover colors stay behind. Nothing changes in MapGeo.', 'fluko-region-maps'); ?></p>
                </div>
                <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($this->info->settingsUrl()); ?>"><?php esc_html_e('Back to the maps', 'fluko-region-maps'); ?></a>
            </div>
            <?php if ($maps === []) : ?>
                <div class="fluko-admin__empty"><p><?php esc_html_e('There are no MapGeo maps on this site.', 'fluko-region-maps'); ?></p></div>
            <?php else : ?>
                <table class="fluko-rows fluko-maps-list fluko-maps-import">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Map', 'fluko-region-maps'); ?></th>
                            <th><?php esc_html_e('What to check', 'fluko-region-maps'); ?></th>
                            <th><?php esc_html_e('New shortcode', 'fluko-region-maps'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        foreach ($maps as $i => $map) {
                            $this->renderRow($map, $readings[$i], $copies[self::sourceKey($map['id'])] ?? 0);
                        }
                ?>
                    </tbody>
                </table>
                <?php $this->pager->render($page, self::PER_PAGE, $total, count($maps), $this->url()); ?>
                <?php if ($canImport) : ?>
                    <div class="fluko-admin__actions">
                        <button type="submit" class="fluko-btn fluko-btn--accent"><?php esc_html_e('Transfer the chosen maps', 'fluko-region-maps'); ?></button>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </form>
        <?php
    }

    /**
     * @param array{id: int, title: string, info: array<array-key, mixed>} $map
     */
    private function renderRow(array $map, ImportReading $reading, int $copy): void
    {
        $settings = $reading->settings;
        $geography = $settings === null ? null : $this->catalogue->get($settings->map);
        $shortcode = sprintf('[%s id="%d"]', MapOutput::SHORTCODE, $copy);
        ?>
        <tr>
            <td>
                <label class="fluko-check fluko-maps-import__map">
                    <input type="checkbox" class="fluko-check__input" name="maps[]" value="<?php echo esc_attr((string) $map['id']); ?>"
                        <?php checked($settings !== null && $copy === 0); ?> <?php disabled($settings === null); ?>>
                    <?php if ($settings !== null) : ?>
                        <img class="fluko-maps-list__picture" src="<?php echo esc_url($this->pictureUrl($map['id'], $settings->toArray())); ?>" alt="" width="96" height="72" loading="lazy">
                    <?php else : ?>
                        <span class="fluko-maps-list__picture"></span>
                    <?php endif; ?>
                    <span>
                        <strong><?php echo esc_html($map['title']); ?></strong>
                        <?php UsageText::render($this->usage->search('display-map', '', '')[$map['id']] ?? []); ?>
                        <?php if ($settings !== null) : ?>
                            <span class="fluko-admin__field-hint">
                                <?php echo esc_html($this->catalogue->summary($settings)); ?>
                            </span>
                        <?php endif; ?>
                    </span>
                </label>
            </td>
            <td>
                <?php if ($settings === null) : ?>
                    <?php
                    $name = is_string($map['info']['map'] ?? null) ? $map['info']['map'] : '';
                    /* translators: %s: name of a MapGeo map, for example ukCountiesLow. */
                    echo esc_html($name === '' ? __('The map has no country, there is nothing to transfer.', 'fluko-region-maps') : sprintf(__('This plugin has no map like "%s", so it cannot be transferred.', 'fluko-region-maps'), $name));
                    ?>
                <?php elseif ($reading->notes === []) : ?>
                    <span class="fluko-status fluko-status--ok"><?php esc_html_e('Everything transfers', 'fluko-region-maps'); ?></span>
                <?php else : ?>
                    <ul class="fluko-maps-import__notes">
                        <?php foreach ($reading->notes as $problem => $regions) : ?>
                            <li><?php echo esc_html(self::note($problem, $reading->counts[$problem] ?? 0) . $this->regionNames($regions, $geography)); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </td>
            <td>
                <?php if ($copy > 0) : ?>
                    <span class="fluko-maps-list__code">
                        <code><?php echo esc_html($shortcode); ?></code>
                        <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-fluko-copy="<?php echo esc_attr($shortcode); ?>"><?php esc_html_e('Copy', 'fluko-region-maps'); ?></button>
                    </span>
                    <div class="fluko-admin__field-hint">
                        <?php
                        /* translators: %s: shortcode of the MapGeo map. */
                        echo esc_html(sprintf(__('Instead of %s', 'fluko-region-maps'), '[display-map id="' . $map['id'] . '"]'));
                    ?>
                    </div>
                    <a href="<?php echo esc_url(MapEditor::url($this->info, $copy)); ?>"><?php esc_html_e('Open the map', 'fluko-region-maps'); ?></a>
                <?php endif; ?>
            </td>
        </tr>
        <?php
    }

    private function transfer(int $id): bool
    {
        $map = $this->source->find($id);
        $settings = $map === null ? null : $this->read($map['info'])->settings;

        if ($map === null || $settings === null) {
            return false;
        }

        $saved = $this->store->save($map['title'], $settings);

        if ($saved === 0) {
            return false;
        }

        $this->store->rememberSource($saved, self::sourceKey($id));

        return true;
    }

    /**
     * @param array<array-key, mixed> $info
     */
    private function read(array $info): ImportReading
    {
        $geography = MapGeoReader::geography($info);

        return MapGeoReader::read($info, $geography === null ? null : $this->catalogue->get($geography), $this->pictures->find(...));
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function pictureUrl(int $id, array $settings): string
    {
        return add_query_arg(
            ['action' => self::PICTURE, 'id' => $id, 'v' => $this->info->version . '-' . md5((string) wp_json_encode($settings))],
            admin_url('admin-post.php'),
        );
    }

    private static function sourceKey(int $id): string
    {
        return 'mapgeo-' . $id;
    }

    /**
     * @param list<string> $regions
     */
    private function regionNames(array $regions, ?Geography $map): string
    {
        if ($regions === []) {
            return '';
        }

        $locale = determine_locale();
        $names = array_map(static fn(string $region): string => $map?->name($region, $locale) ?? $region, array_slice($regions, 0, self::NAMES_SHOWN));
        $list = implode(', ', $names);
        $more = count($regions) - count($names);

        if ($more > 0) {
            /* translators: 1: names of regions, 2: number of regions not named. */
            $list = sprintf(__('%1$s and %2$d more', 'fluko-region-maps'), $list, $more);
        }

        return ' ' . $list . '.';
    }

    private static function note(string $problem, int $count): string
    {
        return match ($problem) {
            ImportReading::UNKNOWN_REGION => __('Not on our map, skipped:', 'fluko-region-maps'),
            ImportReading::REPEATED_REGION => __('Listed more than once, the last entry counts:', 'fluko-region-maps'),
            ImportReading::HINT_MEDIA => __('Tables, videos and pictures from other sites leave the hints, the text stays:', 'fluko-region-maps'),
            ImportReading::HINT_CUT => __('The hint is too long and will be cut:', 'fluko-region-maps'),
            ImportReading::BAD_LINK => __('Opens an address that is not a link, no link is set:', 'fluko-region-maps'),
            ImportReading::BAD_COLOR => __('A color could not be read, the usual one is used.', 'fluko-region-maps'),
            ImportReading::CLICK_CONTENT => __('Shows content on click, only links transfer:', 'fluko-region-maps'),
            ImportReading::MIXED_TABS => __('Some links opened in a new tab, now all of them will.', 'fluko-region-maps'),
            ImportReading::GROUPS => __('Groups of regions become separate regions with the same data.', 'fluko-region-maps'),
            ImportReading::HIDDEN_REGIONS => __('Some regions were hidden, here the whole map is visible.', 'fluko-region-maps'),
            ImportReading::OTHER_BORDERS => __('It was a world map with borders as one country sees them. Compare disputed areas.', 'fluko-region-maps'),
            ImportReading::COLOR_RANGES => __('Ranges of values become groups with the same colors. A new value does not move a region to another group.', 'fluko-region-maps'),
            ImportReading::COLOR_SOURCE => __('Colors depended on data outside the map, regions get the usual color.', 'fluko-region-maps'),
            ImportReading::DATA_SOURCE => __('Data came from an outside table, for example Google Sheets. Only what is stored in the map transfers, upload the rest as CSV.', 'fluko-region-maps'),
            /* translators: %d: number of markers. */
            ImportReading::MARKER_PICTURES => sprintf(_n('%d marker with an icon or a picture becomes a usual pin.', '%d markers with an icon or a picture become usual pins.', $count, 'fluko-region-maps'), $count),
            ImportReading::MARKER_PLACE => __('Outside this map, visitors will not see these markers:', 'fluko-region-maps'),
            ImportReading::LABEL_SOURCE => __('Regions had texts of an own kind on them, choose other labels in the editor.', 'fluko-region-maps'),
            /* translators: %d: number of labels. */
            ImportReading::LABELS => sprintf(_n('%d label does not transfer.', '%d labels do not transfer.', $count, 'fluko-region-maps'), $count),
            /* translators: %d: number of lines. */
            ImportReading::LINES => sprintf(_n('%d line does not transfer.', '%d lines do not transfer.', $count, 'fluko-region-maps'), $count),
            /* translators: %d: number of maps. */
            ImportReading::OVERLAYS => sprintf(_n('%d map drawn on top does not transfer.', '%d maps drawn on top do not transfer.', $count, 'fluko-region-maps'), $count),
            ImportReading::DRILL_DOWN => __('A click no longer opens a map of the region.', 'fluko-region-maps'),
            ImportReading::DESCRIPTION => __('The description of the map stays behind.', 'fluko-region-maps'),
            default => '',
        };
    }
}
