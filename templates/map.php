<?php

/**
 * A region map with its legend and list. Copy this file to
 * <theme>/fluko-region-maps/map.php to change the markup.
 *
 * @version 1.0.0
 *
 * @var string                                      $title
 * @var \Fluko\Maps\Domain\Geo\Geography            $map
 * @var \Fluko\Maps\Domain\Map\MapSettings          $settings
 * @var string                                      $plain   Outlines of the regions without data.
 * @var array<string, array<string, mixed>>         $regions Regions with data, by code.
 * @var float                                       $marker  Radius of the circle of a tiny region.
 * @var list<array<string, mixed>>                  $labels  Texts on the regions.
 * @var list<array<string, mixed>>                  $markers Places with their points on the drawing.
 * @var float                                       $pixel   Units of the drawing in one pixel of the screen.
 * @var list<array{color: string, label: string, isMarkers: bool}> $legend
 * @var list<array{name: string, color: string}>    $groups  Buttons that filter the markers.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$fluko_maps_target = $settings->newTab ? ' target="_blank" rel="noopener"' : '';
// From north to south: the tip of a pin stays visible above the one behind it.
$fluko_maps_drawn = $markers;
usort($fluko_maps_drawn, static fn(array $a, array $b): int => $a['y'] <=> $b['y']);
?>
<figure class="fluko-maps-map" data-fluko-maps<?php echo $settings->maxWidth > 0 ? ' style="max-width:' . esc_attr((string) $settings->maxWidth) . 'px"' : ''; ?>>
    <?php if ($groups !== []) : ?>
        <div class="fluko-maps-map__filter" role="group" aria-label="<?php esc_attr_e('Show markers', 'fluko-region-maps'); ?>" data-fluko-maps-filter="1" hidden="hidden">
            <button type="button" aria-pressed="true"><?php esc_html_e('All', 'fluko-region-maps'); ?></button>
            <?php foreach ($groups as $fluko_maps_group) : ?>
                <button type="button" aria-pressed="false" data-group="<?php echo esc_attr($fluko_maps_group['name']); ?>"><span class="fluko-maps-map__swatch fluko-maps-map__swatch--place" style="background:<?php echo esc_attr($fluko_maps_group['color']); ?>"></span><?php echo esc_html($fluko_maps_group['name']); ?></button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="fluko-maps-map__stage">
    <svg class="fluko-maps-map__drawing" style="--fluko-maps-px:<?php echo esc_attr((string) $pixel); ?>" viewBox="0 0 <?php echo esc_attr($map->width . ' ' . $map->height); ?>" role="group" aria-label="<?php echo esc_attr($title); ?>">
        <g stroke="<?php echo esc_attr($settings->borderColor); ?>" stroke-width="<?php echo esc_attr((string) round($map->width / 1300, 2)); ?>" stroke-linejoin="round">
            <path d="<?php echo esc_attr($plain); ?>" fill="<?php echo esc_attr($settings->emptyColor); ?>" aria-hidden="true"/>
            <?php foreach ($map->frames as $fluko_maps_frame) : ?>
                <rect x="<?php echo esc_attr((string) $fluko_maps_frame[0]); ?>" y="<?php echo esc_attr((string) $fluko_maps_frame[1]); ?>" width="<?php echo esc_attr((string) $fluko_maps_frame[2]); ?>" height="<?php echo esc_attr((string) $fluko_maps_frame[3]); ?>" fill="none" stroke="<?php echo esc_attr($settings->emptyColor); ?>" aria-hidden="true"/>
            <?php endforeach; ?>
            <?php foreach ($regions as $fluko_maps_code => $fluko_maps_region) : ?>
                <?php if ($fluko_maps_region['link'] !== '') : ?>
                    <a class="fluko-maps-map__region" href="<?php echo esc_url($fluko_maps_region['link']); ?>"<?php echo $fluko_maps_target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed string from this file.?> data-region="<?php echo esc_attr((string) $fluko_maps_code); ?>" aria-label="<?php echo esc_attr($fluko_maps_region['label']); ?>"<?php echo $fluko_maps_region['card'] !== null ? ' data-hint="' . esc_attr((string) $fluko_maps_code) . '"' : ''; ?>>
                <?php else : ?>
                    <g class="fluko-maps-map__region" tabindex="0" role="<?php echo ! empty($fluko_maps_region['card']['isOpen']) ? 'button' : 'img'; ?>" data-region="<?php echo esc_attr((string) $fluko_maps_code); ?>" aria-label="<?php echo esc_attr($fluko_maps_region['label']); ?>"<?php echo $fluko_maps_region['card'] !== null ? ' data-hint="' . esc_attr((string) $fluko_maps_code) . '"' : ''; ?>>
                <?php endif; ?>
                    <title><?php echo esc_html($fluko_maps_region['label']); ?></title>
                    <path d="<?php echo esc_attr($fluko_maps_region['d']); ?>" fill="<?php echo esc_attr($fluko_maps_region['color']); ?>"/>
                    <?php if ($fluko_maps_region['small']) : ?>
                        <circle cx="<?php echo esc_attr((string) $fluko_maps_region['x']); ?>" cy="<?php echo esc_attr((string) $fluko_maps_region['y']); ?>" r="<?php echo esc_attr((string) $marker); ?>" fill="<?php echo esc_attr($fluko_maps_region['color']); ?>"/>
                    <?php endif; ?>
                <?php echo $fluko_maps_region['link'] !== '' ? '</a>' : '</g>'; ?>
            <?php endforeach; ?>
        </g>
        <?php if ($labels !== []) : ?>
            <g class="fluko-maps-map__labels" font-size="<?php echo esc_attr((string) (12 * $pixel)); ?>" text-anchor="middle" aria-hidden="true">
                <?php foreach ($labels as $fluko_maps_label) : ?>
                    <text x="<?php echo esc_attr((string) $fluko_maps_label['x']); ?>" y="<?php echo esc_attr((string) $fluko_maps_label['y']); ?>" dy=".35em" fill="<?php echo esc_attr($fluko_maps_label['color']); ?>" data-room="<?php echo esc_attr((string) $fluko_maps_label['room']); ?>"<?php echo $fluko_maps_label['fits'] ? '' : ' style="display:none"'; ?>><?php echo esc_html($fluko_maps_label['text']); ?></text>
                <?php endforeach; ?>
            </g>
        <?php endif; ?>
        <?php foreach ($fluko_maps_drawn as $fluko_maps_i => $fluko_maps_marker) : ?>
            <?php if ($fluko_maps_marker['link'] !== '') : ?>
                <a class="fluko-maps-map__marker" data-group="<?php echo esc_attr($fluko_maps_marker['group']); ?>" href="<?php echo esc_url($fluko_maps_marker['link']); ?>"<?php echo $fluko_maps_target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed string from this file.?> transform="translate(<?php echo esc_attr($fluko_maps_marker['x'] . ' ' . $fluko_maps_marker['y']); ?>)" aria-label="<?php echo esc_attr($fluko_maps_marker['label']); ?>"<?php echo $fluko_maps_marker['card'] !== null ? ' data-hint="place-' . esc_attr((string) $fluko_maps_i) . '"' : ''; ?>>
            <?php else : ?>
                <g class="fluko-maps-map__marker" data-group="<?php echo esc_attr($fluko_maps_marker['group']); ?>" tabindex="0" role="<?php echo ! empty($fluko_maps_marker['card']['isOpen']) ? 'button' : 'img'; ?>" transform="translate(<?php echo esc_attr($fluko_maps_marker['x'] . ' ' . $fluko_maps_marker['y']); ?>)" aria-label="<?php echo esc_attr($fluko_maps_marker['label']); ?>"<?php echo $fluko_maps_marker['card'] !== null ? ' data-hint="place-' . esc_attr((string) $fluko_maps_i) . '"' : ''; ?>>
            <?php endif; ?>
                <title><?php echo esc_html($fluko_maps_marker['label']); ?></title>
                <g class="fluko-maps-map__pin" transform="scale(<?php echo esc_attr((string) $pixel); ?>)" fill="<?php echo esc_attr($fluko_maps_marker['color']); ?>" stroke="#fff" stroke-width="1.5">
                    <?php if ($settings->markerShape === $settings::DOT) : ?>
                        <circle r="12" fill="transparent" stroke="none"/><circle r="6.5"/>
                    <?php else : ?>
                        <circle cy="-14" r="13" fill="transparent" stroke="none"/><path d="M0 0C-1.6-5.4-9-9.6-9-16.6a9 9 0 1 1 18 0C9-9.6 1.6-5.4 0 0z"/><circle cy="-16.6" r="3.2" fill="#fff" stroke="none"/>
                    <?php endif; ?>
                </g>
            <?php echo $fluko_maps_marker['link'] !== '' ? '</a>' : '</g>'; ?>
        <?php endforeach; ?>
    </svg>
        <?php if ($settings->zoom) : ?>
            <div class="fluko-maps-map__zoom" data-zoom-bar="1" hidden="hidden">
                <button type="button" data-zoom="in" aria-label="<?php esc_attr_e('Zoom in', 'fluko-region-maps'); ?>" title="<?php esc_attr_e('Zoom in', 'fluko-region-maps'); ?>"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M12 5v14"/></svg></button>
                <button type="button" data-zoom="out" aria-label="<?php esc_attr_e('Zoom out', 'fluko-region-maps'); ?>" title="<?php esc_attr_e('Zoom out', 'fluko-region-maps'); ?>" hidden="hidden"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/></svg></button>
                <button type="button" data-zoom="all" aria-label="<?php esc_attr_e('Show the whole map', 'fluko-region-maps'); ?>" title="<?php esc_attr_e('Show the whole map', 'fluko-region-maps'); ?>" hidden="hidden"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3H5a2 2 0 0 0-2 2v3M21 8V5a2 2 0 0 0-2-2h-3M3 16v3a2 2 0 0 0 2 2h3M16 21h3a2 2 0 0 0 2-2v-3"/></svg></button>
            </div>
        <?php endif; ?>
    </div>
    <?php
    $fluko_maps_cards = array_filter(array_column($regions, 'card')) !== [] || array_filter(array_column($markers, 'card')) !== [];

if ($fluko_maps_cards) : ?>
        <div data-fluko-maps-cards="<?php esc_attr_e('Close', 'fluko-region-maps'); ?>" hidden="hidden">
            <?php foreach ($regions as $fluko_maps_code => $fluko_maps_region) : ?>
                <?php if ($fluko_maps_region['card'] !== null) : ?>
                    <div data-card="<?php echo esc_attr((string) $fluko_maps_code); ?>"><strong><?php echo esc_html($fluko_maps_region['card']['title']); ?></strong><?php echo wp_kses_post($fluko_maps_region['card']['html']); ?></div>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php foreach ($fluko_maps_drawn as $fluko_maps_i => $fluko_maps_marker) : ?>
                <?php if ($fluko_maps_marker['card'] !== null) : ?>
                    <div data-card="place-<?php echo esc_attr((string) $fluko_maps_i); ?>"><strong><?php echo esc_html($fluko_maps_marker['card']['title']); ?></strong><?php echo wp_kses_post($fluko_maps_marker['card']['html']); ?></div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($legend !== []) : ?>
        <ul class="fluko-maps-map__legend" aria-label="<?php esc_attr_e('Legend', 'fluko-region-maps'); ?>">
            <?php foreach ($legend as $fluko_maps_step) : ?>
                <li<?php echo $fluko_maps_step['isMarkers'] ? ' data-markers="1"' : ''; ?>><span class="fluko-maps-map__swatch<?php echo $fluko_maps_step['isMarkers'] ? ' fluko-maps-map__swatch--place' : ''; ?>" style="background:<?php echo esc_attr($fluko_maps_step['color']); ?>"></span><?php echo esc_html($fluko_maps_step['label']); ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($markers !== [] && $settings->list !== $settings::LIST_HIDDEN) : ?>
        <details class="fluko-maps-map__details"<?php echo $settings->list === $settings::LIST_OPEN ? ' open' : ''; ?>>
            <summary>
                <?php
                /* translators: %s: number of places. */
                echo esc_html(sprintf(__('List of places (%s)', 'fluko-region-maps'), number_format_i18n(count($markers))));
        ?>
            </summary>
            <?php if (count($markers) > 10) : ?>
                <input type="search" class="fluko-maps-map__find" aria-label="<?php esc_attr_e('Find a place', 'fluko-region-maps'); ?>" placeholder="<?php esc_attr_e('Find a place', 'fluko-region-maps'); ?>" autocomplete="off" hidden="hidden"/>
            <?php endif; ?>
            <ul class="fluko-maps-map__list">
                <?php foreach ($markers as $fluko_maps_marker) : ?>
                    <li data-group="<?php echo esc_attr($fluko_maps_marker['group']); ?>">
                        <span class="fluko-maps-map__swatch fluko-maps-map__swatch--place" style="background:<?php echo esc_attr($fluko_maps_marker['color']); ?>"></span>
                        <?php if ($fluko_maps_marker['link'] !== '') : ?>
                            <a href="<?php echo esc_url($fluko_maps_marker['link']); ?>"<?php echo $fluko_maps_target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed string from this file.?>><?php echo esc_html($fluko_maps_marker['label']); ?></a>
                        <?php else : ?>
                            <span><?php echo esc_html($fluko_maps_marker['label']); ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="fluko-maps-map__nothing" role="status" hidden="hidden"><?php esc_html_e('Nothing found.', 'fluko-region-maps'); ?></p>
        </details>
    <?php endif; ?>
    <?php if ($regions !== [] && $settings->list !== $settings::LIST_HIDDEN) : ?>
        <details class="fluko-maps-map__details"<?php echo $settings->list === $settings::LIST_OPEN ? ' open' : ''; ?>>
            <summary>
                <?php
                /* translators: %s: number of regions. */
                echo esc_html(sprintf(__('List of regions (%s)', 'fluko-region-maps'), number_format_i18n(count($regions))));
        ?>
            </summary>
            <?php if (count($regions) > 10) : ?>
                <input type="search" class="fluko-maps-map__find" aria-label="<?php esc_attr_e('Find a region', 'fluko-region-maps'); ?>" placeholder="<?php esc_attr_e('Find a region', 'fluko-region-maps'); ?>" autocomplete="off" hidden="hidden"/>
            <?php endif; ?>
            <ul class="fluko-maps-map__list">
                <?php foreach ($regions as $fluko_maps_region) : ?>
                    <li>
                        <span class="fluko-maps-map__swatch" style="background:<?php echo esc_attr($fluko_maps_region['color']); ?>"></span>
                        <?php if ($fluko_maps_region['link'] !== '') : ?>
                            <a href="<?php echo esc_url($fluko_maps_region['link']); ?>"<?php echo $fluko_maps_target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed string from this file.?>><?php echo esc_html($fluko_maps_region['label']); ?></a>
                        <?php else : ?>
                            <span><?php echo esc_html($fluko_maps_region['label']); ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="fluko-maps-map__nothing" role="status" hidden="hidden"><?php esc_html_e('Nothing found.', 'fluko-region-maps'); ?></p>
        </details>
    <?php endif; ?>
</figure>
