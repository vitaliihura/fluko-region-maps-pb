<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Geo;

defined('ABSPATH') || exit;

/**
 * Finds a region by what people write in a spreadsheet: an ISO code, its short
 * form, an old code or a name in any language of the map.
 */
final class RegionFinder
{
    /** Words that people leave out or add: "Lviv" and "Lviv Oblast". */
    private const EXTRA_WORDS = '/\b(oblast|область|обл|voivodeship|województwo|воєводство|воеводство|canton|kanton|cantone|province|provincia di|provincia de|provincia|провінція|провинция|prefecture|префектура|county|län|kraj|край|region|автономна республіка|автономная республика)\b/u';

    private const PLAIN_LETTERS = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ą' => 'a', 'ă' => 'a', 'ā' => 'a', 'æ' => 'ae',
        'ç' => 'c', 'ć' => 'c', 'č' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ę' => 'e', 'ě' => 'e', 'ē' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ī' => 'i', 'ł' => 'l', 'ñ' => 'n', 'ń' => 'n', 'ň' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o', 'ō' => 'o', 'ř' => 'r',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ū' => 'u', 'ů' => 'u', 'ś' => 's', 'š' => 's', 'ș' => 's', 'ş' => 's', 'ß' => 'ss',
        'ź' => 'z', 'ż' => 'z', 'ž' => 'z', 'ț' => 't', 'ţ' => 't', 'ý' => 'y', 'ё' => 'е',
    ];

    /** @var array<string, string> */
    private array $codes = [];

    /** @var array<string, string|null> Null marks a name shared by regions. */
    private array $names = [];

    /** @var array<string, string|null> */
    private array $shortNames = [];

    public function __construct(Geography $map)
    {
        foreach ($map->regions as $code => $region) {
            $code = (string) $code;

            foreach ([$code, ...($region['a'] ?? [])] as $known) {
                $this->codes[$known] = $code;

                if (str_contains($known, '-')) {
                    $this->codes[substr($known, (int) strpos($known, '-') + 1)] ??= $code;
                }
            }

            foreach ($region['n'] as $name) {
                self::remember($this->names, self::key($name), $code);
                self::remember($this->shortNames, self::shortKey($name), $code);
            }
        }
    }

    public function find(string $text): ?string
    {
        $code = strtoupper(trim($text));

        if ($code === '') {
            return null;
        }

        // Spreadsheets turn the code 05 into the number 5.
        return $this->codes[$code]
            ?? (preg_match('/^\d$/', $code) === 1 ? $this->codes['0' . $code] ?? null : null)
            ?? $this->names[self::key($text)]
            ?? $this->shortNames[self::shortKey($text)]
            ?? null;
    }

    /** A name without case, accents, spaces and punctuation. */
    public static function key(string $name): string
    {
        $plain = strtr(mb_strtolower(trim($name), 'UTF-8'), self::PLAIN_LETTERS);

        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $plain);
    }

    private static function shortKey(string $name): string
    {
        return self::key((string) preg_replace(self::EXTRA_WORDS, ' ', mb_strtolower($name, 'UTF-8')));
    }

    /**
     * @param array<string, string|null> $index
     */
    private static function remember(array &$index, string $key, string $code): void
    {
        if ($key === '') {
            return;
        }

        $index[$key] = array_key_exists($key, $index) && $index[$key] !== $code ? null : $code;
    }
}
