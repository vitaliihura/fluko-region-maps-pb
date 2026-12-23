<?php

declare(strict_types=1);

namespace Fluko\Maps;

use Fluko\Maps\Extension\PublicHooks;
use Fluko\Maps\Kernel\Container;
use Fluko\Maps\Kernel\ErrorGuard;
use Fluko\Maps\Kernel\Log\Logger;
use Fluko\Maps\Kernel\PluginInfo;
use Fluko\Maps\Kernel\RunsInSafeMode;
use Fluko\Maps\Kernel\SafeMode;

defined('ABSPATH') || exit;

/**
 * Entry point. The only static instance in the plugin: everything else gets
 * its dependencies through the constructor.
 */
final class Plugin
{
    private static ?self $instance = null;

    private bool $booted = false;

    private function __construct(private readonly Container $container) {}

    public static function instance(?string $file = null): self
    {
        if (self::$instance === null) {
            if ($file === null) {
                throw new \LogicException('The plugin file is required on first call.');
            }

            self::$instance = new self(Services::container($file));
        }

        return self::$instance;
    }

    public function container(): Container
    {
        return $this->container;
    }

    public function info(): PluginInfo
    {
        return $this->container->get(PluginInfo::class);
    }

    public function boot(): void
    {
        if ($this->booted) {
            return;
        }

        $this->booted = true;

        // First, so a broken callback on any public hook is logged, also in
        // safe mode.
        $logger = $this->container->get(Logger::class);
        PublicHooks::reportTo(static function (string $message, array $context) use ($logger): void {
            $logger->warning($message, $context);
        });

        $guard = $this->container->get(ErrorGuard::class);
        $safeMode = $this->container->get(SafeMode::class)->active();

        foreach (Services::modules($this->info()) as $id) {
            if ($safeMode && ! is_subclass_of($id, RunsInSafeMode::class)) {
                continue;
            }

            // One failing module is switched off, the others keep working.
            $guard->boot($id, fn() => $this->container->get($id)->register());
        }

        // Only an administrator looks at a failed start, so the storefront
        // does not pay a query to clear its record.
        if (is_admin() && get_option('fluko_maps_boot_failure') !== false) {
            delete_option('fluko_maps_boot_failure');
        }

        // Add-ons hook here instead of reaching into the plugin internals.
        PublicHooks::action(PublicHooks::LOADED, $this);
    }
}
