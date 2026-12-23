<?php

declare(strict_types=1);

namespace Fluko\Maps\Infrastructure\Sheets;

use Fluko\Maps\Domain\Sheet\SheetAddress;
use Fluko\Maps\Domain\Sheet\SheetProblem;
use Fluko\Maps\Kernel\Log\Logger;

defined('ABSPATH') || exit;

/**
 * Asks Google for a sheet. Only the server does it, by the button or by the
 * schedule an administrator has set; browsers of visitors never do.
 */
final class SheetDownloader
{
    private const SECONDS = 20;
    private const BYTES = MB_IN_BYTES;

    public function __construct(private readonly Logger $logger) {}

    /** The sheet as CSV, or why there is none. */
    public function csv(string $link): string|SheetProblem
    {
        $address = SheetAddress::csv($link);

        if ($address === null) {
            return SheetProblem::BadLink;
        }

        $response = wp_safe_remote_get($address, [
            'timeout' => self::SECONDS,
            'limit_response_size' => self::BYTES + 1,
            // The default one tells the address of the site.
            'user-agent' => 'WordPress',
        ]);

        if (is_wp_error($response)) {
            $this->logger->debug('Google Sheets did not answer.', ['error' => $response->get_error_code()]);

            return SheetProblem::NoAnswer;
        }

        $status = (int) wp_remote_retrieve_response_code($response);

        if ($status !== 200) {
            $this->logger->debug('Google Sheets refused a sheet.', ['status' => $status]);

            return match (true) {
                in_array($status, [401, 403], true) => SheetProblem::Closed,
                // 400 is a tab that is not there.
                in_array($status, [400, 404, 410], true) => SheetProblem::Missing,
                default => SheetProblem::NoAnswer,
            };
        }

        $type = wp_remote_retrieve_header($response, 'content-type');
        $csv = wp_remote_retrieve_body($response);

        // The sign-in page comes instead of a sheet that is not shared.
        if (! is_string($type) || ! str_contains($type, 'text/csv')) {
            return SheetProblem::Closed;
        }

        if (strlen($csv) > self::BYTES) {
            return SheetProblem::Large;
        }

        return mb_check_encoding($csv, 'UTF-8') ? $csv : SheetProblem::NothingFound;
    }
}
