<?php

namespace App;

use DateTimeImmutable;

final class Page
{
    public const STATUSES = [
        'ported' => 'Ported',
        'community' => 'Community',
        'built-in' => 'Built in',
        'announced' => 'Announced',
        'alternative' => 'Alternative',
        'not-yet' => 'Not yet',
    ];

    public const HELP = [
        'ported' => "A version by the package's own author, or the service's official SDK.",
        'community' => 'Someone else ported it: its description says so, or we checked it by hand.',
        'built-in' => 'The framework already does this. The link goes to its docs.',
        'announced' => "A version exists but isn't ready to use yet.",
        'alternative' => 'A different Laravel Rust or Go package that does the same job. Not counted above.',
        'not-yet' => 'Nothing so far.',
    ];

    public const COVERED = ['ported', 'community', 'built-in'];

    public const LANGUAGES = [
        'rust' => [
            'label' => 'Rust',
            'docs' => 'https://laravel.com/rust/docs/',
            'dependency' => 'laravel-rust',
            'dependency_url' => 'https://crates.io/crates/laravel-rust',
            'found' => 'crates depend on',
            'latest' => 'Latest crates',
            'latest_text' => 'Everything on crates.io that depends on laravel-rust, newest first.',
        ],
        'go' => [
            'label' => 'Go',
            'docs' => 'https://laravel.com/go/docs/',
            'dependency' => 'go.laravel.com',
            'dependency_url' => 'https://pkg.go.dev/go.laravel.com',
            'found' => 'Go modules on GitHub require',
            'latest' => 'Latest Go modules',
            'latest_text' => 'Go modules on GitHub whose go.mod requires go.laravel.com, newest first.',
        ],
    ];

    public function render(array $rows, array $sources, DateTimeImmutable $updated): string
    {
        // packages pulled in only because a port exists would skew the headline, so count the listed ones
        $top = array_slice(array_filter($rows, fn (array $row) => $row['package']['listed'] ?? true), 0, 100);
        $covered = $counts = [];

        foreach (array_keys(self::LANGUAGES) as $language) {
            $covered[$language] = count(array_filter(
                $top,
                fn (array $row) => in_array($row[$language]['status'], self::COVERED, true),
            ));
            $counts[$language] = array_count_values(array_column(array_column($rows, $language), 'status'));
            $sources[$language] ??= [];
            usort($sources[$language], fn (array $a, array $b) => $b['created_at'] <=> $a['created_at']);
        }

        $e = fn (?string $text) => htmlspecialchars((string) $text, ENT_QUOTES);

        ob_start();
        require dirname(__DIR__).'/templates/index.php';

        return ob_get_clean();
    }

    public static function link(string $language, array $item): string
    {
        return $language === 'rust' ? 'https://crates.io/crates/'.$item['name'] : $item['repository'];
    }

    public static function name(array $item): string
    {
        return preg_replace('~^github\.com/~', '', $item['name']);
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
