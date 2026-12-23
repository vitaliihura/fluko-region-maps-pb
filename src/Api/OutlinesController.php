<?php

declare(strict_types=1);

namespace Fluko\Maps\Api;

use Fluko\Maps\Domain\Geo\OutlineData;
use Fluko\Maps\Infrastructure\Maps\OutlineStore;
use Fluko\Maps\Kernel\Hooks;
use Fluko\Maps\Kernel\Module;
use Fluko\Maps\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/** Takes the outlines the browser made of an uploaded file. */
final class OutlinesController implements Module
{
    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly OutlineStore $outlines,
    ) {}

    public function register(): void
    {
        $this->hooks->action('rest_api_init', [$this, 'registerRoutes'], 10, 0);
    }

    public function registerRoutes(): void
    {
        register_rest_route(StatusController::NAMESPACE, '/outlines', [
            'methods' => \WP_REST_Server::CREATABLE,
            'callback' => [$this, 'add'],
            'permission_callback' => fn(): bool => current_user_can($this->info->capability),
        ]);
    }

    /**
     * @param \WP_REST_Request<array<string, mixed>> $request
     */
    public function add(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $title = sanitize_text_field((string) $request['title']);

        if ($title === '') {
            return new \WP_Error('fluko_maps_title', __('Enter a name.', 'fluko-region-maps'), ['status' => 400]);
        }

        $data = strlen((string) $request->get_body()) > OutlineData::SIZE_LIMIT ? null : OutlineData::clean((array) $request['outlines']);

        if ($data === null) {
            return new \WP_Error('fluko_maps_outlines', __('The site did not accept these outlines. Choose the file again.', 'fluko-region-maps'), ['status' => 400]);
        }

        $map = $this->outlines->add(mb_substr($title, 0, 190), $data);

        return $map === ''
            ? new \WP_Error('fluko_maps_failed', __('WordPress could not save the outlines.', 'fluko-region-maps'), ['status' => 500])
            : new \WP_REST_Response(['map' => $map]);
    }
}
