<?php

namespace App;

use DateTimeImmutable;
use RuntimeException;

final class History
{
    public const SITE = 'https://yousef-aman.github.io/are-we-laravel-rust-yet/';

    public static function fetch(Http $http, string $site): array
    {
        try {
            return self::points($http->json($site.'history.json'));
        } catch (RuntimeException $e) {
            if ($e->getCode() !== 404) {
                throw $e;
            }
        }

        // data.json carries the same history, so a missing history.json never wipes it; a site without data.json fails
        return self::points($http->json($site.'data.json')['history'] ?? []);
    }

    private static function points(mixed $history): array
    {
        foreach (is_array($history) ? $history : [null] as $point) {
            if (! is_array($point) || ! preg_match('~^\d{4}-\d{2}-\d{2}$~', $point['date'] ?? '') || ! is_int($point['rust'] ?? null) || ! is_int($point['go'] ?? null)) {
                throw new RuntimeException('The published history is not a list of points');
            }
        }

        return array_values($history);
    }

    public static function merge(array $history, string $date, array $point): array
    {
        $history = array_column($history, null, 'date');
        $history[$date] = ['date' => $date, 'rust' => $point['rust'], 'go' => $point['go']];
        ksort($history);

        return array_values($history);
    }

    public static function svg(array $history): string
    {
        if (count($history) < 2) {
            return '';
        }

        [$width, $height, $left, $top, $bottom] = [480, 200, 36, 12, 28];
        $step = ($width - $left - 76) / (count($history) - 1);
        $y = fn (int $percent) => round($top + ($height - $top - $bottom) * (100 - $percent) / 100, 1);
        $svg = "<svg class=\"chart\" viewBox=\"0 0 {$width} {$height}\" role=\"img\" aria-label=\"Coverage over time\">";

        foreach ([0, 50, 100] as $percent) {
            $svg .= "<line class=\"grid\" x1=\"{$left}\" x2=\"".($width - 76)."\" y1=\"{$y($percent)}\" y2=\"{$y($percent)}\"/>";
            $svg .= "<text class=\"axis\" x=\"".($left - 6)."\" y=\"".($y($percent) + 4)."\" text-anchor=\"end\">{$percent}%</text>";
        }

        foreach (['rust', 'go'] as $language) {
            $points = implode(' ', array_map(
                fn (int $i, array $point) => round($left + $i * $step, 1).','.$y($point[$language]),
                array_keys($history),
                $history,
            ));
            $last = end($history)[$language];
            $svg .= "<polyline class=\"line {$language}\" points=\"{$points}\"/>";
            $svg .= "<text class=\"label {$language}\" x=\"".($width - 70)."\" y=\"".($y($last) + 4)."\">".ucfirst($language)." {$last}%</text>";
        }

        foreach ([reset($history), end($history)] as $i => $point) {
            $x = $i === 0 ? $left : $width - 76;
            $date = (new DateTimeImmutable($point['date']))->format('M j');
            $svg .= "<text class=\"axis\" x=\"{$x}\" y=\"".($height - 8)."\" text-anchor=\"".($i === 0 ? 'start' : 'end')."\">{$date}</text>";
        }

        return $svg.'</svg>';
    }
}
