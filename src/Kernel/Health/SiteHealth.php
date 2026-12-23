<?php

declare(strict_types=1);

namespace Fluko\Maps\Kernel\Health;

use Fluko\Maps\Kernel\Log\DebugMode;
use Fluko\Maps\Kernel\Log\LogDirectory;
use Fluko\Maps\Kernel\Log\LogLevel;
use Fluko\Maps\Kernel\Log\RecentErrors;
use Fluko\Maps\Kernel\PluginInfo;
use Fluko\Maps\Kernel\RunsInSafeMode;
use Fluko\Maps\Kernel\SafeMode;

defined('ABSPATH') || exit;

/**
 * Reports plugin errors in Tools > Site Health, which WordPress checks weekly
 * and summarises on the dashboard.
 */
final class SiteHealth implements RunsInSafeMode
{
    public function __construct(
        private readonly PluginInfo $info,
        private readonly RecentErrors $recentErrors,
        private readonly DebugMode $debugMode,
        private readonly SafeMode $safeMode,
        private readonly ?LogDirectory $directory,
    ) {}

    public function register(): void
    {
        add_filter('site_status_tests', [$this, 'addTests']);
        add_filter('debug_information', [$this, 'addInfo']);
    }

    /**
     * @param array<string, mixed> $tests
     *
     * @return array<string, mixed>
     */
    public function addTests(array $tests): array
    {
        $tests['direct']['fluko_maps_errors'] = [
            'label' => $this->info->name,
            'test' => [$this, 'errorsTest'],
        ];

        return $tests;
    }

    /**
     * @return array<string, mixed>
     */
    public function errorsTest(): array
    {
        $since = time() - DAY_IN_SECONDS;
        $worst = $this->safeMode->active() ? LogLevel::Critical : $this->recentErrors->worstSince($since);
        $latest = $this->recentErrors->since($since, LogLevel::Warning)[0] ?? null;

        $status = match (true) {
            $worst === null => 'good',
            $worst->isAtLeast(LogLevel::Error) => 'critical',
            default => 'recommended',
        };

        $label = match ($status) {
            /* translators: %s: plugin name */
            'good' => sprintf(__('%s reports no errors', 'fluko-region-maps'), $this->info->name),
            /* translators: %s: plugin name */
            'critical' => sprintf(__('%s reported errors in the last 24 hours', 'fluko-region-maps'), $this->info->name),
            /* translators: %s: plugin name */
            default => sprintf(__('%s reported warnings in the last 24 hours', 'fluko-region-maps'), $this->info->name),
        };

        $description = '<p>' . esc_html__('The plugin keeps its own log of errors and warnings.', 'fluko-region-maps') . '</p>';

        if ($this->safeMode->active()) {
            $description .= '<p>' . esc_html__('Safe mode is on: storefront features are off until the cause is fixed and safe mode is turned off on the diagnostics screen.', 'fluko-region-maps') . '</p>';
        }

        if ($latest !== null) {
            $description .= '<p>' . esc_html(sprintf(
                /* translators: %s: error message */
                __('Latest: %s', 'fluko-region-maps'),
                $latest['message'],
            )) . '</p>';
        }

        return [
            'label' => $label,
            'status' => $status,
            'badge' => ['label' => $this->info->name, 'color' => $status === 'good' ? 'blue' : 'red'],
            'description' => $description,
            'actions' => sprintf(
                '<p><a href="%s">%s</a></p>',
                esc_url($this->info->settingsUrl('diagnostics')),
                esc_html__('Open diagnostics', 'fluko-region-maps'),
            ),
            'test' => 'fluko_maps_errors',
        ];
    }

    /**
     * @param array<string, mixed> $info
     *
     * @return array<string, mixed>
     */
    public function addInfo(array $info): array
    {
        $until = $this->debugMode->until();
        $latest = $this->recentErrors->since(time() - DAY_IN_SECONDS, LogLevel::Warning)[0] ?? null;

        $debug = match (true) {
            $this->debugMode->byConstant() => __('On, set in wp-config.php', 'fluko-region-maps'),
            $until !== null => sprintf(
                /* translators: %s: date and time */
                __('On until %s', 'fluko-region-maps'),
                wp_date((string) get_option('date_format') . ' ' . (string) get_option('time_format'), $until),
            ),
            default => __('Off', 'fluko-region-maps'),
        };

        $info['fluko_maps'] = [
            'label' => $this->info->name,
            'fields' => [
                'version' => ['label' => __('Version', 'fluko-region-maps'), 'value' => $this->info->version],
                'safe_mode' => [
                    'label' => __('Safe mode', 'fluko-region-maps'),
                    'value' => $this->safeMode->active() ? __('On', 'fluko-region-maps') : __('Off', 'fluko-region-maps'),
                ],
                'debug' => ['label' => __('Debug logging', 'fluko-region-maps'), 'value' => $debug],
                'log' => [
                    'label' => __('Log location', 'fluko-region-maps'),
                    'value' => $this->directory === null ? __('WooCommerce logs', 'fluko-region-maps') : $this->directory->path(),
                    'private' => true,
                ],
                'errors' => [
                    'label' => __('Errors in the last 24 hours', 'fluko-region-maps'),
                    'value' => (string) count($this->recentErrors->since(time() - DAY_IN_SECONDS, LogLevel::Error)),
                ],
                'latest' => [
                    'label' => __('Latest warning or error', 'fluko-region-maps'),
                    'value' => $latest === null ? __('None', 'fluko-region-maps') : $latest['message'],
                ],
            ],
        ];

        return $info;
    }
}
