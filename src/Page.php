<?php

namespace App;

use DateTimeImmutable;

final class Page
{
    public const STATUSES = [
        'ported' => 'Ported',
        'built-in' => 'Built in',
        'announced' => 'Announced',
        'not-yet' => 'Not yet',
    ];

    public function render(array $rows, array $crates, DateTimeImmutable $updated): string
    {
        // packages pulled in only because a crate exists would skew the headline, so count the listed ones
        $listed = array_filter($rows, fn (array $row) => $row['package']['listed'] ?? true);

        $covered = count(array_filter(
            array_slice($listed, 0, 100),
            fn (array $row) => in_array($row['status'], ['ported', 'built-in'], true),
        ));

        $counts = array_count_values(array_column($rows, 'status'));

        usort($crates, fn (array $a, array $b) => $b['created_at'] <=> $a['created_at']);

        $e = fn (?string $text) => htmlspecialchars((string) $text, ENT_QUOTES);

        ob_start();
        require dirname(__DIR__).'/templates/index.php';

        return ob_get_clean();
    }

    public static function short(int $downloads): string
    {
        return match (true) {
            $downloads >= 1_000_000 => round($downloads / 1_000_000, $downloads >= 10_000_000 ? 0 : 1).'M',
            $downloads >= 1_000 => round($downloads / 1_000).'K',
            default => (string) $downloads,
        };
    }
}
