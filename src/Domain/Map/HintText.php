<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Map;

defined('ABSPATH') || exit;

/**
 * Text of a hint. It is stored as people type it: **bold**, *italic*,
 * [a link](https://example.com) and new lines. HTML is never stored, so a
 * file or a sheet cannot bring any.
 */
final class HintText
{
    public const LIMIT = 600;

    private const LINK = '/\[([^\[\]\n]+)\]\(([^()\s]+)\)/u';
    private const BOLD = '/\*\*(?=\S)([^\n]+?)(?<=\S)\*\*/u';
    private const ITALIC = '/(?<![\w*])\*(?=[^\s*])([^*\n]+?)(?<=\S)\*(?![\w*])/u';

    public static function clean(mixed $text): string
    {
        if (! is_scalar($text)) {
            return '';
        }

        // Only real tags go: strip_tags() would also eat "<5 days". Output is escaped anyway.
        $text = (string) $text;

        do {
            $before = $text;
            $text = (string) preg_replace('~</?[a-z][^<>]*>~i', '', $text);
        } while ($text !== $before);

        $lines = array_map(
            static fn(string $line): string => trim((string) preg_replace('/\s+/u', ' ', $line)),
            preg_split('/\R/u', $text) ?: [],
        );
        $text = (string) preg_replace('/\n{3,}/', "\n\n", trim(implode("\n", $lines)));

        return trim(mb_substr($text, 0, self::LIMIT, 'UTF-8'));
    }

    /** One line without marks, for screen readers and the list. */
    public static function plain(string $text): string
    {
        $text = (string) preg_replace([self::LINK, self::BOLD, self::ITALIC], '$1', $text);
        $plain = '';

        foreach (array_filter(array_map('trim', explode("\n", $text)), static fn(string $line): bool => $line !== '') as $line) {
            $plain .= ($plain === '' ? '' : (preg_match('/[.,:;!?]$/', $plain) === 1 ? ' ' : ', ')) . $line;
        }

        return $plain;
    }

    /** Whether the plain line loses something. */
    public static function isRich(string $text): bool
    {
        return $text !== self::plain($text);
    }

    public static function hasLink(string $text): bool
    {
        return str_contains(self::html($text, false), '<a ');
    }

    /** Escaped HTML with strong, em, a and br, nothing else. */
    public static function html(string $text, bool $isNewTab): string
    {
        $links = [];
        $escape = static fn(string $part): string => htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // An address may hold asterisks, it waits aside.
        $text = (string) preg_replace_callback(self::LINK, static function (array $match) use (&$links, $escape, $isNewTab): string {
            $link = MapSettings::link($match[2]);

            if ($link === '') {
                return $match[0];
            }

            $links[] = sprintf('<a href="%s"%s>', $escape($link), $isNewTab ? ' target="_blank" rel="noopener"' : '');

            return "\x01" . (count($links) - 1) . "\x02" . $match[1] . "\x03";
        }, str_replace(["\x01", "\x02", "\x03"], '', $text));

        $html = (string) preg_replace([self::BOLD, self::ITALIC], ['<strong>$1</strong>', '<em>$1</em>'], $escape($text));
        $html = (string) preg_replace_callback("/\x01(\\d+)\x02/", static fn(array $match): string => $links[(int) $match[1]], $html);

        return str_replace(["\x03", "\n"], ['</a>', '<br />'], $html);
    }
}
