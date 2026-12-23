<?php

declare(strict_types=1);

namespace Fluko\Maps\Admin;

use Fluko\Maps\Domain\Sheet\SheetProblem;

defined('ABSPATH') || exit;

/** What the admin says about the sheets of a map. */
final class SheetText
{
    public static function problem(SheetProblem $problem): string
    {
        return match ($problem) {
            SheetProblem::BadLink => __('This is not a link to a Google sheet.', 'fluko-region-maps'),
            SheetProblem::Closed => __('Google asks to sign in. Open the sheet to anyone with the link.', 'fluko-region-maps'),
            SheetProblem::Missing => __('Google has no such sheet or tab. Check the link.', 'fluko-region-maps'),
            SheetProblem::Large => __('The sheet is larger than 1 MB.', 'fluko-region-maps'),
            SheetProblem::NoAnswer => __('Google did not answer. Try again later.', 'fluko-region-maps'),
            SheetProblem::NothingFound => __('Nothing for this map was found in the sheet, the map keeps its data.', 'fluko-region-maps'),
        };
    }

    /** The problem with the name of the part it belongs to. */
    public static function partProblem(string $part, SheetProblem $problem): string
    {
        $text = self::problem($problem);

        return $part === 'markers'
            /* translators: %s: what went wrong. */
            ? sprintf(__('Markers: %s', 'fluko-region-maps'), $text)
            /* translators: %s: what went wrong. */
            : sprintf(__('Regions: %s', 'fluko-region-maps'), $text);
    }

    /**
     * How the last scheduled check went. Empty before the first one.
     *
     * @param array{at?: int, problems?: array<string, string>, skipped?: int} $state
     */
    public static function status(array $state): string
    {
        if (empty($state['at'])) {
            return '';
        }

        $sentences = [
            /* translators: %s: time, for example "5 minutes". */
            sprintf(__('Checked %s ago.', 'fluko-region-maps'), human_time_diff($state['at'])),
        ];

        foreach ($state['problems'] ?? [] as $part => $code) {
            $problem = SheetProblem::tryFrom($code);

            if ($problem !== null) {
                $sentences[] = self::partProblem($part, $problem);
            }
        }

        if (! empty($state['skipped'])) {
            /* translators: %d: number of lines. */
            $sentences[] = sprintf(_n('%d line was not understood.', '%d lines were not understood.', $state['skipped'], 'fluko-region-maps'), $state['skipped']);
        }

        return implode(' ', $sentences);
    }
}
