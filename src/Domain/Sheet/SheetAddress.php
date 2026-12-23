<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Sheet;

defined('ABSPATH') || exit;

/** Where Google gives a sheet as CSV. Other hosts are never asked. */
final class SheetAddress
{
    private const BASE = '~^https://docs\.google\.com/(?:a/[^/\s]+/)?spreadsheets/(?:u/\d+/)?d/';

    /**
     * Takes the address from the browser, the link of the Share button and the
     * link of File, Share, Publish to web.
     *
     * @return string|null Null when this is no link to a Google sheet.
     */
    public static function csv(string $link): ?string
    {
        $link = trim($link);
        // The address of a tab has it twice, the part after # is the open tab.
        $tab = preg_match_all('/[?&#]gid=(\d+)/', $link, $found) > 0 ? (string) end($found[1]) : '';

        if (preg_match(self::BASE . 'e/([\w-]{20,})~', $link, $match) === 1) {
            return 'https://docs.google.com/spreadsheets/d/e/' . $match[1] . '/pub?output=csv' . ($tab === '' ? '' : '&single=true&gid=' . $tab);
        }

        return preg_match(self::BASE . '(?!e/)([\w-]{20,})~', $link, $match) === 1
            ? 'https://docs.google.com/spreadsheets/d/' . $match[1] . '/export?format=csv' . ($tab === '' ? '' : '&gid=' . $tab)
            : null;
    }
}
