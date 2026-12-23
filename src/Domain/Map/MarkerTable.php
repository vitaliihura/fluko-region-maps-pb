<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Map;

use Fluko\Maps\Domain\Geo\Coordinates;
use Fluko\Maps\Domain\Geo\RegionFinder;

defined('ABSPATH') || exit;

/**
 * Markers as a CSV file. The place is two columns or one with both numbers.
 *
 * @phpstan-import-type Marker from MapSettings
 */
final class MarkerTable
{
    /** Header words after RegionFinder::key(). */
    private const HEADERS = [
        'title' => ['name', 'title', 'store', 'shop', 'company', 'marker', 'название', 'назва', 'имя', 'магазин', 'titel', 'nom', 'nombre', 'nome', 'nazwa'],
        'lat' => ['latitude', 'lat', 'широта', 'breitengrad', 'breite', 'latitud', 'latitudine', 'szerokosc'],
        'lon' => ['longitude', 'lon', 'lng', 'long', 'долгота', 'довгота', 'langengrad', 'lange', 'longitud', 'longitudine', 'dlugosc'],
        'place' => ['coordinates', 'coordinate', 'latlong', 'latlng', 'latitudelongitude', 'location', 'координаты', 'координати', 'koordinaten', 'coordonnees', 'coordenadas', 'wspolrzedne'],
        'text' => ['text', 'address', 'description', 'hint', 'tooltip', 'note', 'адрес', 'адреса', 'текст', 'описание', 'опис', 'подсказка', 'підказка', 'adresse', 'direccion', 'indirizzo', 'adres'],
        'group' => ['group', 'category', 'type', 'группа', 'група', 'категория', 'категорія', 'тип', 'gruppe', 'kategorie', 'groupe', 'categorie', 'grupo', 'categoria', 'gruppo', 'grupa', 'kategoria'],
        'color' => ['color', 'colour', 'цвет', 'колір', 'farbe', 'couleur', 'kolor'],
        'image' => ['image', 'picture', 'photo', 'изображение', 'зображення', 'картинка', 'фото', 'bild', 'foto', 'imagen', 'immagine', 'obraz', 'zdjecie'],
        'link' => ['link', 'url', 'website', 'site', 'ссылка', 'посилання', 'сайт'],
    ];

    /**
     * @param list<Marker>          $markers
     * @param callable(int): string $address Address of a picture.
     */
    public static function write(array $markers, bool $commaDecimal, callable $address): string
    {
        $lines = [['Name', 'Latitude', 'Longitude', 'Address', 'Group', 'Color', 'Link', 'Image']];
        $number = static function (?float $value) use ($commaDecimal): string {
            $text = $value === null ? '' : (string) json_encode($value);

            return $commaDecimal ? str_replace('.', ',', $text) : $text;
        };

        foreach ($markers as $marker) {
            $lines[] = [$marker['title'], $number($marker['lat']), $number($marker['lon']), $marker['text'], $marker['group'], $marker['color'], $marker['link'], $address($marker['image'])];
        }

        return Csv::write($lines, $commaDecimal);
    }

    /**
     * @param callable(string): int $picture Finds a picture by its address, 0 when there is none.
     */
    public static function read(string $csv, callable $picture): MarkerReading
    {
        $rows = Csv::rows($csv, Csv::separator($csv));
        $reading = new MarkerReading();

        if ($rows === []) {
            return $reading;
        }

        $first = array_key_first($rows);
        $columns = self::columns($rows[$first], $reading);

        if ($columns !== null) {
            unset($rows[$first]);
        }

        $columns ??= self::guessColumns($rows);

        foreach ($rows as $line => $row) {
            $cell = static fn(string $column): string => isset($columns[$column]) ? Csv::unescape(trim($row[$columns[$column]] ?? '')) : '';
            $place = $cell('place') !== ''
                ? Coordinates::parse($cell('place'))
                : Coordinates::pair(self::degrees($cell('lat')), self::degrees($cell('lon')));
            $typed = trim($cell('place') . ' ' . $cell('lat') . ' ' . $cell('lon'));
            $color = MapSettings::color($cell('color'));
            $link = MapSettings::link($cell('link'));
            $image = $picture($cell('image'));

            if ($place === null) {
                $reading->problem($line, $typed === '' ? MarkerReading::NO_PLACE : MarkerReading::BAD_PLACE, $typed === '' ? $cell('title') : $typed);
            }

            if ($color === '' && $cell('color') !== '') {
                $reading->problem($line, TableReading::BAD_COLOR, $cell('color'));
            }

            if ($link === '' && $cell('link') !== '') {
                $reading->problem($line, TableReading::BAD_LINK, $cell('link'));
            }

            if ($image === 0 && $cell('image') !== '') {
                $reading->problem($line, TableReading::BAD_IMAGE, $cell('image'));
            }

            $reading->markers[] = [
                'title' => $cell('title'),
                'text' => $cell('text'),
                'link' => $link,
                'color' => $color,
                'group' => $cell('group'),
                'image' => $image,
                'lat' => $place['lat'] ?? null,
                'lon' => $place['lon'] ?? null,
            ];
        }

        return $reading;
    }

    private static function degrees(string $text): ?float
    {
        $text = str_replace([',', "\u{2212}", ' '], ['.', '-', ''], rtrim($text, " °"));

        return preg_match('/^-?\d{1,3}(?:\.\d+)?$/', $text) === 1 ? (float) $text : null;
    }

    /**
     * @param list<string> $cells
     *
     * @return array<string, int>|null
     */
    private static function columns(array $cells, MarkerReading $reading): ?array
    {
        $columns = [];
        $unused = [];

        foreach ($cells as $i => $cell) {
            $key = RegionFinder::key($cell);
            $known = array_key_first(array_filter(self::HEADERS, static fn(array $words): bool => in_array($key, $words, true)));

            if ($known !== null && ! isset($columns[$known])) {
                $columns[$known] = $i;
            } elseif ($key !== '') {
                $unused[] = trim($cell);
            }
        }

        // A shop may be called "Store": one known word is not a header yet.
        if (count($columns) < 2) {
            return null;
        }

        $reading->unused = $unused;

        return $columns;
    }

    /**
     * Without a header: the name first, then the columns by what they hold.
     *
     * @param array<int, list<string>> $rows
     *
     * @return array<string, int>
     */
    private static function guessColumns(array $rows): array
    {
        $columns = ['title' => 0];

        for ($i = 1, $width = max(0, ...array_values(array_map('count', $rows))); $i < $width; $i++) {
            $cells = array_filter(array_map(static fn(array $row): string => trim($row[$i] ?? ''), $rows), static fn(string $cell): bool => $cell !== '');
            $all = static fn(callable $is): bool => $cells !== [] && count(array_filter($cells, $is)) * 2 > count($cells);
            $kind = match (true) {
                $all(static fn(string $cell): bool => self::degrees($cell) !== null) => isset($columns['lat']) ? 'lon' : 'lat',
                $all(static fn(string $cell): bool => Coordinates::parse($cell) !== null) => 'place',
                $all(static fn(string $cell): bool => MapSettings::color($cell) !== '') => 'color',
                $all(static fn(string $cell): bool => MapSettings::link($cell) !== '') => 'link',
                default => 'text',
            };
            $columns[$kind] ??= $i;
        }

        return $columns;
    }
}
