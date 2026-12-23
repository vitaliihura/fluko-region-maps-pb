<?php

declare(strict_types=1);

namespace Fluko\Maps\Infrastructure\Sheets;

use Fluko\Maps\Domain\Map\MapSettings;
use Fluko\Maps\Infrastructure\Maps\MapCatalogue;
use Fluko\Maps\Infrastructure\Maps\MapStore;
use Fluko\Maps\Infrastructure\Maps\MapUsage;
use Fluko\Maps\Kernel\DailyCron;
use Fluko\Maps\Kernel\Hooks;
use Fluko\Maps\Kernel\Log\Logger;
use Fluko\Maps\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Updates maps from their sheets. The hourly event exists only while some map
 * has a sheet with a schedule. The main file clears it on deactivation.
 */
final class SheetUpdater implements Module
{
    public const HOOK = 'fluko_maps_sheets';

    /** One run stops starting new maps after this many seconds. */
    private const BUDGET = 25;

    /** Events come a little early or late, a map must not wait another turn. */
    private const EARLY = 10 * MINUTE_IN_SECONDS;

    public function __construct(
        private readonly Hooks $hooks,
        private readonly MapStore $store,
        private readonly MapCatalogue $catalogue,
        private readonly SheetReader $reader,
        private readonly MapUsage $usage,
        private readonly Logger $logger,
    ) {}

    public function register(): void
    {
        $this->hooks->action(self::HOOK, [$this, 'run'], 10, 0);
        $this->hooks->action('save_post_' . MapStore::POST_TYPE, [$this, 'plan'], 10, 0);
        // After a new activation the event is missing.
        $this->hooks->action(DailyCron::HOOK, [$this, 'plan'], 10, 0);

        foreach (['added_post_meta', 'deleted_post_meta'] as $hook) {
            $this->hooks->action($hook, [$this, 'planAfterMeta'], 10, 3);
        }
    }

    /**
     * @param int|list<int|string> $meta
     */
    public function planAfterMeta(int|array $meta, int $id, string $key): void
    {
        if ($key === MapStore::CHECKED) {
            $this->plan();
        }
    }

    public function plan(): void
    {
        $isNeeded = $this->store->withSchedule(1) !== [];
        $isPlanned = wp_next_scheduled(self::HOOK) !== false;

        if ($isNeeded && ! $isPlanned) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::HOOK);
        } elseif (! $isNeeded && $isPlanned) {
            wp_clear_scheduled_hook(self::HOOK);
        }
    }

    public function run(): void
    {
        $started = time();

        // Longest unchecked first, so a slow sheet does not stop the others for good.
        foreach ($this->store->withSchedule(500) as $id => $checked) {
            if (time() - $started >= self::BUDGET) {
                break;
            }

            $settings = $this->store->find($id);
            $pause = $settings?->sheetsEvery === MapSettings::EVERY_HOUR ? HOUR_IN_SECONDS : DAY_IN_SECONDS;

            if ($settings !== null && $checked <= $started - $pause + self::EARLY) {
                $this->update($id, $settings);
            }
        }

        $this->plan();
    }

    private function update(int $id, MapSettings $settings): void
    {
        $map = $this->catalogue->get($settings->map);
        $this->store->markChecked($id, time());

        if ($map === null) {
            return;
        }

        $result = $this->reader->read($settings, $map);
        // Someone may have saved the map while Google was answering.
        $current = $this->store->find($id);

        if ($current === null || $current->regionsSheet !== $settings->regionsSheet || $current->markersSheet !== $settings->markersSheet) {
            return;
        }

        $changed = $result->applyTo($current);

        if ($this->store->update($id, $changed)) {
            $this->usage->clearCaches($id);
        }

        $before = $this->store->sheetState($id)['problems'] ?? [];
        $problems = array_map(static fn($problem): string => $problem->value, $result->problems);

        if ($problems !== [] && $problems !== $before) {
            $this->logger->warning('A map could not be updated from Google Sheets, it keeps its data.', ['map' => $id] + $problems);
        }

        $this->store->rememberSheetState($id, ['at' => time(), 'problems' => $problems, 'skipped' => $result->skipped()]);
    }
}
