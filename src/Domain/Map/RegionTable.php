<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Map;

use Fluko\Maps\Domain\Geo\Geography;
use Fluko\Maps\Domain\Geo\RegionFinder;

defined('ABSPATH') || exit;

/**
 * Region data as a CSV file. A file written here reads back without losses;
 * files from other programs are read with any common separator, either decimal
 * sign and with or without a header row.
 *
 * @phpstan-import-type Row from MapSettings
 */
final class RegionTable
{
    /** Header words after RegionFinder::key(), in the languages of the admin and a few more. */
    private const HEADERS = [
        'code' => ['code', 'isocode', 'iso', 'код', 'kod'],
        'name' => ['region', 'name', 'country', 'state', 'province', 'регион', 'регіон', 'область', 'страна', 'країна', 'название', 'назва', 'land', 'bundesland', 'pays', 'kraj'],
        'show' => ['show', 'highlight', 'показывать', 'показувати'],
        'value' => ['value', 'number', 'count', 'amount', 'total', 'значение', 'значення', 'число', 'количество', 'кількість', 'wert', 'anzahl', 'valeur', 'wartosc'],
        'color' => ['color', 'colour', 'цвет', 'колір', 'farbe', 'couleur', 'kolor'],
        'group' => ['group', 'category', 'type', 'группа', 'група', 'категория', 'категорія', 'тип', 'gruppe', 'kategorie', 'groupe', 'categorie', 'grupo', 'categoria', 'gruppo', 'grupa', 'kategoria'],
        'text' => ['text', 'hint', 'tooltip', 'description', 'note', 'подсказка', 'підказка', 'текст', 'описание', 'опис'],
        'image' => ['image', 'picture', 'photo', 'изображение', 'зображення', 'картинка', 'фото', 'bild', 'foto', 'imagen', 'immagine', 'obraz', 'zdjecie'],
        'link' => ['link', 'url', 'ссылка', 'посилання'],
    ];

    private const PROBLEMS = [
        'value' => TableReading::BAD_NUMBER,
        'color' => TableReading::BAD_COLOR,
        'link' => TableReading::BAD_LINK,
        'image' => TableReading::BAD_IMAGE,
    ];

    /** Digits in groups of three: 1,234 or 12.345.678. */
    private const GROUPS = '/^[1-9]\d{0,2}(?:\%s\d{3})+$/';

    /**
     * Every region of the map, so an empty map gives a table to fill in.
     *
     * @param array<string, Row>    $regions
     * @param callable(int): string $address Address of a picture.
     */
    public static function write(Geography $map, array $regions, string $locale, bool $commaDecimal, callable $address): string
    {
        $lines = [['Code', 'Region', 'Show', 'Value', 'Group', 'Color', 'Text', 'Link', 'Image']];

        foreach (array_keys($map->regions) as $code) {
            $code = (string) $code;
            $row = $regions[$code] ?? null;
            // json_encode() keeps every digit, a string cast rounds.
            $value = $row === null || $row['value'] === null ? '' : (string) json_encode($row['value']);
            $lines[] = [
                $code,
                $map->name($code, $locale),
                $row === null ? '0' : '1',
                $commaDecimal ? str_replace('.', ',', $value) : $value,
                $row['group'] ?? '',
                $row['color'] ?? '',
                $row['text'] ?? '',
                $row['link'] ?? '',
                $address($row['image'] ?? 0),
            ];
        }

        return Csv::write($lines, $commaDecimal);
    }

    /**
     * @param callable(string): int $picture Finds a picture by its address, 0 when there is none.
     */
    public static function read(string $csv, RegionFinder $finder, callable $picture): TableReading
    {
        $separator = Csv::separator($csv);
        $rows = Csv::rows($csv, $separator);
        $reading = new TableReading();

        if ($rows === []) {
            return $reading;
        }

        $first = array_key_first($rows);
        $columns = self::columns($rows[$first], $finder, $reading);

        if ($columns !== null) {
            unset($rows[$first]);
        }

        $reading->hasHeader = $columns !== null;
        $columns ??= self::guessColumns($rows, $finder);
        $decimal = self::decimal(array_map(static fn(array $row): string => $row[$columns['value'] ?? -1] ?? '', $rows), $separator);

        foreach ($rows as $line => $row) {
            $cell = static fn(string $column): string => isset($columns[$column]) ? Csv::unescape(trim($row[$columns[$column]] ?? '')) : '';
            $label = $cell('code') !== '' ? $cell('code') : $cell('name');
            $code = $finder->find($cell('code')) ?? $finder->find($cell('name'));

            if ($code === null) {
                $reading->problem($line, $label === '' ? TableReading::NO_REGION : TableReading::UNKNOWN_REGION, $label);

                continue;
            }

            if (isset($reading->rows[$code])) {
                $reading->problem($line, TableReading::REPEATED_REGION, $label);
            }

            $reading->rows[$code] = self::parse($cell, $columns, $decimal, $line, $reading, $picture);
        }

        return $reading;
    }

    /**
     * A number written for people: spaces between thousands, either decimal
     * sign, a percent or currency sign around it. Null when it is no number.
     */
    public static function number(string $text, string $decimal = '.'): ?float
    {
        $text = (string) preg_replace('/[\s\x{00A0}\x{202F}\'\x{2019}%\p{Sc}]+/u', '', $text);
        $text = str_replace("\u{2212}", '-', $text);
        $sign = str_starts_with($text, '-') ? -1 : 1;
        $text = ltrim($text, '+-');
        $group = $decimal === '.' ? ',' : '.';

        if (str_contains($text, $group)) {
            [$whole, $rest] = array_pad(explode($decimal === ',' ? ',' : '.', $text, 2), 2, null);

            if (preg_match(sprintf(self::GROUPS, $group), (string) $whole) === 1) {
                $text = str_replace($group, '', (string) $whole) . ($rest === null ? '' : $decimal . $rest);
            }
        }

        $text = str_replace(',', '.', $text);

        return preg_match('/^(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d{1,3})?$/i', $text) === 1 && is_finite((float) $text) ? $sign * (float) $text : null;
    }

    /**
     * Cells of one line. Only columns of the file are set, the other data of
     * the region stays as it is.
     *
     * @param callable(string): string $cell
     * @param array<string, int>       $columns
     * @param callable(string): int    $picture
     *
     * @return array{show: bool, value?: float|null, group?: string, color?: string, text?: string, link?: string, image?: int}
     */
    private static function parse(callable $cell, array $columns, string $decimal, int $line, TableReading $reading, callable $picture): array
    {
        $row = [];

        if (isset($columns['value'])) {
            $row['value'] = self::number($cell('value'), $decimal);
        }

        if (isset($columns['group'])) {
            $row['group'] = $cell('group');
        }

        if (isset($columns['color'])) {
            $row['color'] = MapSettings::color($cell('color'));
        }

        if (isset($columns['text'])) {
            $row['text'] = $cell('text');
        }

        if (isset($columns['link'])) {
            $row['link'] = MapSettings::link($cell('link'));
        }

        if (isset($columns['image'])) {
            $row['image'] = $picture($cell('image'));
        }

        // A plain list of regions highlights them, an empty line of a table does not.
        $isShown = $row === [];

        if (isset($columns['show'])) {
            $isShown = ! in_array(mb_strtolower($cell('show'), 'UTF-8'), ['', '0', 'no', 'false', 'нет', 'ні'], true);
        }

        foreach ($row as $column => $value) {
            if ($value !== null && $value !== '' && $value !== 0) {
                $isShown = true;
            } elseif ($cell($column) !== '') {
                $reading->problem($line, self::PROBLEMS[$column] ?? '', $cell($column));
                unset($row[$column]);
            }
        }

        return ['show' => $isShown] + $row;
    }

    /**
     * Columns by the header, null when the first line is already data.
     *
     * @param list<string> $cells
     *
     * @return array<string, int>|null
     */
    private static function columns(array $cells, RegionFinder $finder, TableReading $reading): ?array
    {
        $columns = [];
        $unused = [];

        foreach ($cells as $i => $cell) {
            $key = RegionFinder::key($cell);
            $known = array_key_first(array_filter(self::HEADERS, static fn(array $words): bool => in_array($key, $words, true)));

            if ($known !== null && ! isset($columns[$known])) {
                $columns[$known] = $i;
            } elseif ($finder->find($cell) !== null) {
                return null;
            } elseif ($key !== '') {
                $unused[] = trim($cell);
            }
        }

        if ($columns === []) {
            return null;
        }

        // The regions are in the first column when no header names them.
        if (! isset($columns['code']) && ! isset($columns['name'])) {
            $columns['name'] = 0;
            array_shift($unused);
        }

        $reading->unused = $unused;

        return $columns;
    }

    /**
     * Without a header the columns are told by what they hold.
     *
     * @param array<int, list<string>> $rows
     *
     * @return array<string, int>
     */
    private static function guessColumns(array $rows, RegionFinder $finder): array
    {
        $columns = ['name' => 0];

        for ($i = 1, $width = max(0, ...array_values(array_map('count', $rows))); $i < $width; $i++) {
            $cells = array_filter(array_map(static fn(array $row): string => trim($row[$i] ?? ''), $rows), static fn(string $cell): bool => $cell !== '');
            $all = static fn(callable $is): bool => $cells !== [] && count(array_filter($cells, $is)) * 2 > count($cells);
            $kind = match (true) {
                $all(static fn(string $cell): bool => self::number($cell) !== null) => 'value',
                $all(static fn(string $cell): bool => MapSettings::color($cell) !== '') => 'color',
                $all(static fn(string $cell): bool => MapSettings::link($cell) !== '') => 'link',
                // The name next to its code.
                $all(static fn(string $cell): bool => $finder->find($cell) !== null) => 'code',
                default => 'text',
            };
            $columns[$kind] ??= $i;
        }

        return $columns;
    }

    /**
     * The decimal sign of the whole column. 1,234 alone can mean two numbers,
     * the other values usually settle it; if not, the separator of the file
     * does: programs that use a decimal comma separate cells with semicolons.
     *
     * @param array<int, string> $values
     */
    private static function decimal(array $values, string $separator): string
    {
        foreach ($values as $value) {
            $value = (string) preg_replace('/[^\d.,]/', '', $value);

            if (preg_match('/\d/', $value) !== 1) {
                continue;
            }

            $comma = strrpos($value, ',');
            $dot = strrpos($value, '.');

            if ($comma !== false && $dot !== false) {
                return $comma > $dot ? ',' : '.';
            }

            foreach ([',' => $comma, '.' => $dot] as $sign => $at) {
                if ($at !== false && preg_match(sprintf(self::GROUPS, $sign), $value) !== 1) {
                    return $sign;
                }
            }
        }

        return $separator === ',' ? '.' : ',';
    }
}
