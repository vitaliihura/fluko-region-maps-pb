<?php

declare(strict_types=1);

namespace Fluko\Maps\Admin;

use Fluko\Maps\Domain\Map\MapSettings;
use Fluko\Maps\Frontend\MapOutput;
use Fluko\Maps\Infrastructure\Maps\MapCatalogue;
use Fluko\Maps\Infrastructure\Maps\MapStore;
use Fluko\Maps\Infrastructure\Maps\MapUsage;
use Fluko\Maps\Infrastructure\Maps\OutlineStore;
use Fluko\Maps\Kernel\Hooks;
use Fluko\Maps\Kernel\Module;
use Fluko\Maps\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * The first tab: the list of maps and its trash.
 */
final class MapsTab implements Module
{
    public const ACTION = 'fluko_maps_change';
    private const PER_PAGE = 20;

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly MapStore $store,
        private readonly MapCatalogue $catalogue,
        private readonly Thumbnail $thumbnail,
        private readonly MapEditor $editor,
        private readonly ImportScreen $import,
        private readonly Pager $pager,
        private readonly MapUsage $usage,
        private readonly NewMapScreen $newMap,
        private readonly OutlineStore $outlines,
    ) {}

    public function register(): void
    {
        $this->hooks->action('admin_post_' . self::ACTION, [$this, 'change'], 10, 0);
    }

    public function render(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read only, picks the screen.
        $id = isset($_GET['map']) ? absint($_GET['map']) : 0;
        $view = isset($_GET['view']) ? sanitize_key(wp_unslash($_GET['view'])) : '';
        $choice = isset($_GET['choice']) ? sanitize_key(wp_unslash($_GET['choice'])) : '';
        $page = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        // phpcs:enable

        Flash::render();

        if ($id > 0 && $this->editor->render($id)) {
            return;
        }

        if ($view === 'new') {
            $this->newMap->render($choice);

            return;
        }

        if ($view === ImportScreen::VIEW) {
            $this->import->render($page);

            return;
        }

        $this->renderList($page, $view === 'trash');
    }

    public function change(): void
    {
        check_admin_referer(self::ACTION);

        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-region-maps'), '', ['response' => 403]);
        }

        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $do = isset($_POST['do']) ? sanitize_key(wp_unslash($_POST['do'])) : '';
        $back = $this->info->settingsUrl();

        if ($do === 'create') {
            $id = $this->create(
                isset($_POST['geography']) ? sanitize_key(wp_unslash($_POST['geography'])) : '',
                isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '',
            );
            $this->go($id > 0 ? MapEditor::url($this->info, $id) : add_query_arg('view', 'new', $back), $id > 0, __('The map is created. Now choose regions on it.', 'fluko-region-maps'));
        }

        if ($do === 'delete-outlines') {
            $outlines = isset($_POST['outlines']) ? sanitize_key(wp_unslash($_POST['outlines'])) : '';
            $this->go(add_query_arg('view', 'new', $back), $this->outlines->delete($outlines), __('The outlines are deleted.', 'fluko-region-maps'));
        }

        match ($do) {
            'duplicate' => $this->go($back, $this->store->duplicate($id) > 0, __('The copy is created.', 'fluko-region-maps')),
            'trash' => $this->go($back, $this->store->trash($id), __('The map is in the trash. Pages with it show nothing in its place.', 'fluko-region-maps')),
            'restore' => $this->go($back, $this->store->restore($id), __('The map is restored.', 'fluko-region-maps')),
            'delete' => $this->go(add_query_arg('view', 'trash', $back), $this->store->delete($id), __('The map is deleted.', 'fluko-region-maps')),
            default => $this->go($back, false, ''),
        };
    }

    private function create(string $geography, string $title): int
    {
        $names = $this->catalogue->names();

        if (! isset($names[$geography])) {
            return 0;
        }

        return $this->store->save($title !== '' ? $title : $names[$geography], MapSettings::fromArray(['map' => $geography]));
    }

    private function go(string $url, bool $isDone, string $text): never
    {
        $isDone ? Flash::success($text) : Flash::error(__('That did not work. Reload the page and try again.', 'fluko-region-maps'));
        wp_safe_redirect($url);
        exit;
    }

    private function renderList(int $page, bool $isTrash): void
    {
        ['maps' => $maps, 'total' => $total] = $this->store->page($page, self::PER_PAGE, $isTrash);
        $trashed = $isTrash ? $total : $this->store->page(1, 1, true)['total'];
        $url = $this->info->settingsUrl();
        $canImport = ! $isTrash && $this->import->isUseful();
        ?>
        <section class="fluko-admin__card">
            <div class="fluko-admin__card-head">
                <div>
                    <h2 class="fluko-admin__card-title"><?php echo esc_html($isTrash ? __('Trash', 'fluko-region-maps') : __('Maps', 'fluko-region-maps')); ?></h2>
                    <p class="fluko-admin__hint">
                        <?php echo esc_html($isTrash
                            ? __('Pages show nothing in place of these maps. WordPress empties the trash after 30 days.', 'fluko-region-maps')
                            : __('Add a map to a page with the Region map block or its shortcode.', 'fluko-region-maps')); ?>
                    </p>
                </div>
                <?php if ($isTrash) : ?>
                    <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($url); ?>"><?php esc_html_e('Back to the maps', 'fluko-region-maps'); ?></a>
                <?php elseif ($maps !== []) : ?>
                    <div class="fluko-maps-list__actions">
                        <?php if ($canImport) : ?>
                            <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($this->import->url()); ?>"><?php esc_html_e('Transfer from MapGeo', 'fluko-region-maps'); ?></a>
                        <?php endif; ?>
                        <a class="fluko-btn fluko-btn--accent fluko-btn--sm" href="<?php echo esc_url(add_query_arg('view', 'new', $url)); ?>"><?php esc_html_e('New map', 'fluko-region-maps'); ?></a>
                    </div>
                <?php endif; ?>
            </div>
            <?php if ($maps !== []) : ?>
                <?php $this->renderRows($maps, $isTrash); ?>
                <?php $this->pager->render($page, self::PER_PAGE, $total, count($maps), $isTrash ? add_query_arg('view', 'trash', $url) : $url); ?>
            <?php else : ?>
                <div class="fluko-admin__empty">
                    <p><?php echo esc_html($isTrash ? __('The trash is empty.', 'fluko-region-maps') : __('There are no maps yet. Choose a country, color its regions and put the map on a page.', 'fluko-region-maps')); ?></p>
                    <?php if (! $isTrash) : ?>
                        <a class="fluko-btn fluko-btn--accent" href="<?php echo esc_url(add_query_arg('view', 'new', $url)); ?>"><?php esc_html_e('New map', 'fluko-region-maps'); ?></a>
                        <?php if ($canImport) : ?>
                            <a class="fluko-btn fluko-btn--line" href="<?php echo esc_url($this->import->url()); ?>"><?php esc_html_e('Transfer from MapGeo', 'fluko-region-maps'); ?></a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if (! $isTrash && $trashed > 0) : ?>
                <p class="fluko-admin__hint fluko-maps__trash">
                    <a href="<?php echo esc_url(add_query_arg('view', 'trash', $url)); ?>">
                        <?php
                        /* translators: %s: number of maps. */
                        echo esc_html(sprintf(__('Trash (%s)', 'fluko-region-maps'), number_format_i18n($trashed)));
                ?>
                    </a>
                </p>
            <?php endif; ?>
        </section>
        <?php
    }

    /**
     * @param list<array{id: int, title: string, settings: MapSettings, version: string}> $maps
     */
    private function renderRows(array $maps, bool $isTrash): void
    {
        $places = $this->usage->all();
        ?>
        <table class="fluko-rows fluko-maps-list">
            <thead>
                <tr>
                    <th><?php esc_html_e('Map', 'fluko-region-maps'); ?></th>
                    <th><?php esc_html_e('Shortcode', 'fluko-region-maps'); ?></th>
                    <th><span class="screen-reader-text"><?php esc_html_e('Actions', 'fluko-region-maps'); ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($maps as $map) : ?>
                    <?php
                    $shortcode = sprintf('[%s id="%d"]', MapOutput::SHORTCODE, $map['id']);
                    ?>
                    <tr>
                        <td>
                            <div class="fluko-maps-list__map">
                                <img class="fluko-maps-list__picture" src="<?php echo esc_url($this->thumbnail->url($map['id'], $map['version'])); ?>" alt="" width="96" height="72" loading="lazy">
                                <div>
                                    <?php if ($isTrash) : ?>
                                        <strong><?php echo esc_html($map['title']); ?></strong>
                                    <?php else : ?>
                                        <a href="<?php echo esc_url(MapEditor::url($this->info, $map['id'])); ?>"><?php echo esc_html($map['title']); ?></a>
                                    <?php endif; ?>
                                    <div class="fluko-admin__field-hint">
                                        <?php echo esc_html($this->catalogue->summary($map['settings'])); ?>
                                    </div>
                                    <?php UsageText::render($places[$map['id']] ?? []); ?>
                                    <?php $this->renderSheets($map['id'], $map['settings'], $isTrash); ?>
                                </div>
                            </div>
                        </td>
                        <td>
                            <?php if (! $isTrash) : ?>
                                <span class="fluko-maps-list__code">
                                    <code><?php echo esc_html($shortcode); ?></code>
                                    <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-fluko-copy="<?php echo esc_attr($shortcode); ?>"><?php esc_html_e('Copy', 'fluko-region-maps'); ?></button>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form class="fluko-maps-list__actions" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
                                <input type="hidden" name="id" value="<?php echo esc_attr((string) $map['id']); ?>">
                                <?php wp_nonce_field(self::ACTION, '_wpnonce', false); ?>
                                <?php if ($isTrash) : ?>
                                    <button type="submit" name="do" value="restore" class="fluko-btn fluko-btn--line fluko-btn--sm"><?php esc_html_e('Restore', 'fluko-region-maps'); ?></button>
                                    <button type="submit" name="do" value="delete" class="fluko-btn fluko-btn--line fluko-btn--sm"
                                        data-fluko-confirm="<?php esc_attr_e('Delete this map forever? This cannot be undone.', 'fluko-region-maps'); ?>"><?php esc_html_e('Delete forever', 'fluko-region-maps'); ?></button>
                                <?php else : ?>
                                    <button type="submit" name="do" value="duplicate" class="fluko-btn fluko-btn--line fluko-btn--sm"><?php esc_html_e('Duplicate', 'fluko-region-maps'); ?></button>
                                    <button type="submit" name="do" value="trash" class="fluko-btn fluko-btn--line fluko-btn--sm"
                                        <?php if (isset($places[$map['id']])) : ?>
                                            data-fluko-confirm="<?php esc_attr_e('This map is used on the site. Pages with it will show nothing in its place. Move it to the trash?', 'fluko-region-maps'); ?>"
                                        <?php endif; ?>><?php esc_html_e('To the trash', 'fluko-region-maps'); ?></button>
                                <?php endif; ?>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    private function renderSheets(int $id, MapSettings $settings, bool $isTrash): void
    {
        if ($isTrash || ! $settings->hasSheets()) {
            return;
        }

        $state = $this->store->sheetState($id);
        /* translators: %s: how the last check went, may be empty. */
        $text = trim(sprintf(__('Data from Google Sheets. %s', 'fluko-region-maps'), SheetText::status($state)));
        printf('<div class="%s">%s</div>', empty($state['problems']) ? 'fluko-admin__field-hint' : 'fluko-maps-editor__problem', esc_html($text));
    }
}
