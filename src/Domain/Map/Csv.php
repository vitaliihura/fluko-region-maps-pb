<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Map;

defined('ABSPATH') || exit;

/**
 * Cells of a CSV file. A file written here reads back without losses; files
 * from other programs may use any common separator.
 */
final class Csv
{
    /** Spreadsheets run a cell that starts with one of these as a formula. */
    private const FORMULA_START = "=+-@\t\r'";

    /**
     * @param list<list<string>> $lines
     */
    public static function write(array $lines, bool $commaDecimal): string
    {
        // A spreadsheet splits cells by a semicolon where the decimal sign is a comma.
        $separator = $commaDecimal ? ';' : ',';
        $quote = static function (string $cell): string {
            $cell = self::escape($cell);

            return strpbrk($cell, "\"\r\n,;\t") === false ? $cell : '"' . str_replace('"', '""', $cell) . '"';
        };

        return implode("\r\n", array_map(static fn(array $line): string => implode($separator, array_map($quote, $line)), $lines)) . "\r\n";
    }

    /** The first line tells: a tab and a semicolon never sit there by accident. */
    public static function separator(string $csv): string
    {
        $line = (string) preg_replace('/"[^"]*"/', '', strtok(ltrim(self::plain($csv)), "\r\n") ?: '');

        foreach (["\t", ';'] as $separator) {
            if (str_contains($line, $separator)) {
                return $separator;
            }
        }

        return ',';
    }

    /**
     * Lines that are not empty, by their number in the file.
     *
     * @return array<int, list<string>>
     */
    public static function rows(string $csv, string $separator): array
    {
        // phpcs:disable WordPress.WP.AlternativeFunctions -- a stream in memory, not a file: str_getcsv() cannot read line breaks inside cells.
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            return [];
        }

        fwrite($stream, str_replace(["\r\n", "\r"], "\n", self::plain($csv)));
        rewind($stream);
        $rows = [];
        $line = 1;

        while (($row = fgetcsv($stream, null, $separator, '"', '')) !== false) {
            $row = array_map('strval', $row);

            if (trim(implode('', $row)) !== '') {
                $rows[$line] = $row;
            }

            $line += 1 + substr_count(implode('', $row), "\n");
        }

        fclose($stream);
        // phpcs:enable

        return $rows;
    }

    /** An apostrophe turns a formula into text, spreadsheets hide it. Numbers stay numbers. */
    private static function escape(string $text): string
    {
        $isRisky = $text !== '' && str_contains(self::FORMULA_START, $text[0]) && preg_match('/^-\d+(?:[.,]\d+)?$/', $text) !== 1;

        return $isRisky ? "'" . $text : $text;
    }

    public static function unescape(string $text): string
    {
        return strlen($text) > 1 && $text[0] === "'" && str_contains(self::FORMULA_START, $text[1]) ? substr($text, 1) : $text;
    }

    /** The text without the mark that tells spreadsheets it is UTF-8. */
    private static function plain(string $csv): string
    {
        return str_starts_with($csv, "\xEF\xBB\xBF") ? substr($csv, 3) : $csv;
    }
}
