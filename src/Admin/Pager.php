<?php

declare(strict_types=1);

namespace Fluko\Maps\Admin;

defined('ABSPATH') || exit;

/**
 * Links to the previous and next page of a list, nothing when one page is enough.
 */
final class Pager
{
    public function render(int $page, int $size, int $total, int $shown, string $url): void
    {
        if ($total <= $size) {
            return;
        }

        $first = ($page - 1) * $size + 1;
        ?>
        <nav class="fluko-pager" aria-label="<?php esc_attr_e('Pages', 'fluko-region-maps'); ?>">
            <span>
                <?php
                /* translators: 1: first row on the page, 2: last row on the page, 3: number of rows. */
                echo esc_html(sprintf(__('%1$d to %2$d of %3$s', 'fluko-region-maps'), $first, $first + $shown - 1, number_format_i18n($total)));
        ?>
            </span>
            <span class="fluko-pager__links">
                <?php if ($page > 1) : ?>
                    <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(add_query_arg('paged', $page - 1, $url)); ?>" rel="prev"><?php esc_html_e('Previous', 'fluko-region-maps'); ?></a>
                <?php endif; ?>
                <?php if ($first + $shown - 1 < $total) : ?>
                    <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(add_query_arg('paged', $page + 1, $url)); ?>" rel="next"><?php esc_html_e('Next', 'fluko-region-maps'); ?></a>
                <?php endif; ?>
            </span>
        </nav>
        <?php
    }
}
