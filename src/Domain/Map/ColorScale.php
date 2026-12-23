<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Map;

defined('ABSPATH') || exit;

/**
 * Turns values into a few colours. Steps have either equal width or an equal
 * number of regions; equal values always share a colour.
 */
final class ColorScale
{
    /**
     * @param list<float>  $starts Lower bound of every step, ascending.
     * @param list<string> $colors
     * @param list<float>  $values Sorted values.
     */
    private function __construct(
        private readonly array $starts,
        private readonly array $colors,
        private readonly array $values,
    ) {}

    /**
     * @param list<float> $values
     */
    public static function build(array $values, int $steps, bool $equalCount, string $from, string $to): self
    {
        if ($values === []) {
            return new self([], [], []);
        }

        sort($values);
        $steps = max(1, min($steps, count(array_unique($values, SORT_REGULAR))));

        $starts = $equalCount ? self::equalCount($values, $steps) : self::equalWidth($values, $steps);
        $last = count($starts) - 1;
        $colors = [];

        foreach (array_keys($starts) as $i) {
            $colors[] = self::mix($from, $to, $last === 0 ? 1.0 : $i / $last);
        }

        return new self($starts, $colors, $values);
    }

    public function color(float $value): string
    {
        return $this->colors[$this->step($value)] ?? '';
    }

    /**
     * Steps for the legend. Whole numbers get bounds that do not touch, so
     * nobody wonders which step 100 belongs to.
     *
     * @return list<array{color: string, from: float, to: float}>
     */
    public function legend(): array
    {
        $whole = $this->values === array_map('floor', $this->values);
        $legend = [];

        foreach ($this->starts as $i => $start) {
            $end = $this->starts[$i + 1] ?? null;
            $from = $whole ? ceil($start) : $start;
            $to = match (true) {
                $end === null => $this->values[count($this->values) - 1],
                $whole => ceil($end) - 1,
                default => $end,
            };

            // A narrow step can hold no whole number at all.
            if ($from <= $to) {
                $legend[] = ['color' => $this->colors[$i], 'from' => $from, 'to' => $to];
            }
        }

        return $legend;
    }

    /**
     * @param non-empty-list<float> $values
     *
     * @return list<float>
     */
    private static function equalWidth(array $values, int $steps): array
    {
        $width = ($values[count($values) - 1] - $values[0]) / $steps;
        $starts = [];

        for ($i = 0; $i < $steps; $i++) {
            $starts[] = $values[0] + $i * $width;
        }

        return $starts;
    }

    /**
     * A step that would start inside a run of equal values starts right after
     * it, so four fives and a nine still get two colours.
     *
     * @param non-empty-list<float> $values
     *
     * @return list<float>
     */
    private static function equalCount(array $values, int $steps): array
    {
        $starts = [$values[0]];

        for ($i = 1; $i < $steps; $i++) {
            $previous = $starts[count($starts) - 1];

            foreach (array_slice($values, intdiv($i * count($values), $steps)) as $value) {
                if ($value > $previous) {
                    $starts[] = $value;

                    break;
                }
            }
        }

        return $starts;
    }

    private function step(float $value): int
    {
        $step = 0;

        foreach ($this->starts as $i => $start) {
            if ($value >= $start) {
                $step = $i;
            }
        }

        return $step;
    }

    private static function mix(string $from, string $to, float $share): string
    {
        $color = '#';

        foreach ([1, 3, 5] as $at) {
            $a = (int) hexdec(substr($from, $at, 2));
            $b = (int) hexdec(substr($to, $at, 2));
            $color .= sprintf('%02x', (int) round($a + ($b - $a) * $share));
        }

        return $color;
    }
}
