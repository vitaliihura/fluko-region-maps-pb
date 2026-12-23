<?php

declare(strict_types=1);

namespace Fluko\Maps;

use Fluko\Maps\Kernel\Admin\AdminUi;
use Fluko\Maps\Kernel\Admin\Diagnostics;
use Fluko\Maps\Kernel\Container;
use Fluko\Maps\Kernel\Hooks;
use Fluko\Maps\Kernel\Kernel;
use Fluko\Maps\Kernel\Log\DebugMode;
use Fluko\Maps\Kernel\Log\Logger;
use Fluko\Maps\Kernel\Module;
use Fluko\Maps\Kernel\PluginInfo;
use Fluko\Maps\Kernel\SafeMode;

defined('ABSPATH') || exit;

/**
 * Every service of the plugin and the order modules start in. Adding a
 * feature means one factory here and one line in modules().
 */
final class Services
{
    public static function container(string $file): Container
    {
        $info = new PluginInfo(
            file: $file,
            version: VERSION,
            slug: 'fluko-region-maps',
            name: 'Fluko Region Maps',
            capability: 'manage_options',
            woo: false,
            settingsPage: Admin\SettingsPage::SLUG,
        );

        $c = new Container();

        Kernel::register($c, $info, logKeys: ['map', 'regions', 'markers', 'error', 'type']);

        $c->set(Infrastructure\Schema\Migrator::class, static fn(Container $c) => new Infrastructure\Schema\Migrator(
            $c->get(Logger::class),
        ));
        $c->set(Admin\SettingsPage::class, static fn(Container $c) => new Admin\SettingsPage(
            $c->get(PluginInfo::class),
            $c->get(AdminUi::class),
            $c->get(Admin\MapsTab::class),
            $c->get(SafeMode::class),
            $c->get(Diagnostics::class),
        ));
        $c->set(Frontend\TemplateLoader::class, static fn(Container $c) => new Frontend\TemplateLoader(
            $c->get(PluginInfo::class),
        ));
        $c->set(Infrastructure\Maps\MapCatalogue::class, static fn(Container $c) => new Infrastructure\Maps\MapCatalogue(
            $c->get(PluginInfo::class),
            $c->get(Logger::class),
            $c->get(Infrastructure\Maps\OutlineStore::class),
        ));
        $c->set(Infrastructure\Maps\OutlineStore::class, static fn(Container $c) => new Infrastructure\Maps\OutlineStore(
            $c->get(Hooks::class),
        ));
        $c->set(Api\OutlinesController::class, static fn(Container $c) => new Api\OutlinesController(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Maps\OutlineStore::class),
        ));
        $c->set(Admin\NewMapScreen::class, static fn(Container $c) => new Admin\NewMapScreen(
            $c->get(PluginInfo::class),
            $c->get(Infrastructure\Maps\MapCatalogue::class),
            $c->get(Admin\Thumbnail::class),
            $c->get(Infrastructure\Maps\OutlineStore::class),
        ));
        $c->set(Infrastructure\Maps\MapStore::class, static fn(Container $c) => new Infrastructure\Maps\MapStore(
            $c->get(Hooks::class),
        ));
        $c->set(Infrastructure\Maps\Pictures::class, static fn(Container $c) => new Infrastructure\Maps\Pictures());
        $c->set(Infrastructure\Maps\MapUsage::class, static fn(Container $c) => new Infrastructure\Maps\MapUsage());
        $c->set(Infrastructure\Sheets\SheetReader::class, static fn(Container $c) => new Infrastructure\Sheets\SheetReader(
            new Infrastructure\Sheets\SheetDownloader($c->get(Logger::class)),
            $c->get(Infrastructure\Maps\Pictures::class),
        ));
        $c->set(Infrastructure\Sheets\SheetUpdater::class, static fn(Container $c) => new Infrastructure\Sheets\SheetUpdater(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Maps\MapStore::class),
            $c->get(Infrastructure\Maps\MapCatalogue::class),
            $c->get(Infrastructure\Sheets\SheetReader::class),
            $c->get(Infrastructure\Maps\MapUsage::class),
            $c->get(Logger::class),
        ));
        $c->set(Frontend\MapView::class, static fn(Container $c) => new Frontend\MapView(
            $c->get(Infrastructure\Maps\MapStore::class),
            $c->get(Infrastructure\Maps\MapCatalogue::class),
            $c->get(Frontend\TemplateLoader::class),
        ));
        $c->set(Frontend\MapOutput::class, static fn(Container $c) => new Frontend\MapOutput(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Frontend\MapView::class),
            $c->get(Infrastructure\Maps\MapStore::class),
        ));
        $c->set(Api\MapsController::class, static fn(Container $c) => new Api\MapsController(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Maps\MapStore::class),
            $c->get(Infrastructure\Maps\MapCatalogue::class),
            $c->get(Frontend\MapView::class),
            $c->get(Infrastructure\Sheets\SheetReader::class),
            $c->get(Infrastructure\Maps\MapUsage::class),
            $c->get(Infrastructure\Maps\Pictures::class),
        ));
        $c->set(Admin\Thumbnail::class, static fn(Container $c) => new Admin\Thumbnail(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Maps\MapStore::class),
            $c->get(Infrastructure\Maps\MapCatalogue::class),
        ));
        $c->set(Admin\MapEditor::class, static fn(Container $c) => new Admin\MapEditor(
            $c->get(PluginInfo::class),
            $c->get(Infrastructure\Maps\MapStore::class),
            $c->get(Infrastructure\Maps\MapCatalogue::class),
            $c->get(Api\MapsController::class),
            $c->get(Infrastructure\Maps\MapUsage::class),
            $c->get(Infrastructure\Maps\Pictures::class),
        ));
        $c->set(Admin\MapsTab::class, static fn(Container $c) => new Admin\MapsTab(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Maps\MapStore::class),
            $c->get(Infrastructure\Maps\MapCatalogue::class),
            $c->get(Admin\Thumbnail::class),
            $c->get(Admin\MapEditor::class),
            $c->get(Admin\ImportScreen::class),
            $c->get(Admin\Pager::class),
            $c->get(Infrastructure\Maps\MapUsage::class),
            $c->get(Admin\NewMapScreen::class),
            $c->get(Infrastructure\Maps\OutlineStore::class),
        ));
        $c->set(Admin\Pager::class, static fn(Container $c) => new Admin\Pager());
        $c->set(Infrastructure\Import\MapGeoSource::class, static fn(Container $c) => new Infrastructure\Import\MapGeoSource());
        $c->set(Admin\ImportScreen::class, static fn(Container $c) => new Admin\ImportScreen(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Import\MapGeoSource::class),
            $c->get(Infrastructure\Maps\MapStore::class),
            $c->get(Infrastructure\Maps\MapCatalogue::class),
            $c->get(Admin\Thumbnail::class),
            $c->get(Admin\Pager::class),
            $c->get(Infrastructure\Maps\MapUsage::class),
            $c->get(Infrastructure\Maps\Pictures::class),
        ));
        $c->set(Api\StatusController::class, static fn(Container $c) => new Api\StatusController(
            $c->get(PluginInfo::class),
            $c->get(SafeMode::class),
            $c->get(DebugMode::class),
            $c->get(Logger::class),
        ));

        return $c;
    }

    /**
     * @return list<class-string<Module>>
     */
    public static function modules(PluginInfo $info): array
    {
        return [
            ...Kernel::modules($info),
            Infrastructure\Schema\Migrator::class,
            Admin\SettingsPage::class,
            Api\StatusController::class,
            Infrastructure\Maps\MapStore::class,
            Infrastructure\Maps\OutlineStore::class,
            Frontend\MapOutput::class,
            Api\MapsController::class,
            Api\OutlinesController::class,
            Admin\Thumbnail::class,
            Admin\MapsTab::class,
            Admin\ImportScreen::class,
            Infrastructure\Sheets\SheetUpdater::class,
        ];
    }
}
