<?php

namespace App;

final class Matcher
{
    public const NEGATED = "~\\b(?:not|isn(?:'|’)t|is not)\\s+(?:an?\\s+)?(?:direct\\s+|full\\s+)?(?:port of|ported from)~";

    public function match(array $packages, array $items, array $mappings): array
    {
        $byName = array_column($items, null, 'name');
        // lookups (crates found by name, not as laravel-rust dependents) only back up same-author matches
        $lookups = array_filter($items, fn (array $item) => $item['lookup'] ?? false);
        $live = array_diff_key($items, $lookups);
        $rows = [];

        foreach ($packages as $package) {
            if (in_array($package['name'], $mappings['exclude'] ?? [], true)) {
                continue;
            }

            $rows[] = $this->row($package, $live, $lookups, $byName, $mappings['packages'][$package['name']] ?? null);
        }

        return $rows;
    }

    public function compare(array $packages, array $sources, array $mappings): array
    {
        $cells = [];

        foreach ($sources as $language => $items) {
            $cells[$language] = $this->match($packages, $items, ['exclude' => $mappings['exclude'] ?? [], 'packages' => $mappings[$language] ?? []]);
        }

        $rows = [];

        foreach (array_keys(reset($cells) ?: []) as $i) {
            $row = ['package' => reset($cells)[$i]['package']];

            foreach ($cells as $language => $matched) {
                $row[$language] = array_diff_key($matched[$i], ['package' => true]);
            }

            $rows[] = $row;
        }

        return $rows;
    }

    public function candidates(array $crates): array
    {
        $names = [];

        foreach ($crates as $crate) {
            if (! preg_match('~github\.com/([^/]+)/([^/#?]+)~i', $crate['repository'], $m)) {
                continue;
            }

            $owner = strtolower($m[1]);
            $repo = strtolower(preg_replace('~\.git$~', '', $m[2]));
            [$vendor, $rest] = array_pad(explode('-', $crate['name'], 2), 2, '');

            if ($vendor === $owner && $rest !== '') {
                $names[] = "{$owner}/{$rest}";
            }

            $phpRepo = preg_replace(['~^laravel-(rust|go)-~', '~-(rust|go)$~'], ['laravel-', ''], $repo);

            if ($phpRepo !== $repo) {
                $names[] = "{$owner}/{$phpRepo}";
            }
        }

        return array_values(array_unique($names));
    }

    private function row(array $package, array $live, array $lookups, array $byName, ?array $mapping): array
    {
        $pinned = isset($mapping['port']) || isset($mapping['status']);
        $item = $pinned
            ? $byName[$mapping['port'] ?? ''] ?? null
            : $this->find($package, $live, array_column($live, null, 'name'))
                ?? $this->find($package, $lookups, array_column($lookups, null, 'name'));
        $community = $pinned || $item ? null : $this->community($package, $live);
        $item ??= $community;

        $similar = array_values(array_filter(array_map(fn (string $name) => $byName[$name] ?? null, $mapping['similar'] ?? [])));

        // a pinned port whose item is missing (a typo, a failed lookup) must not count as covered
        $pin = in_array($mapping['status'] ?? null, ['ported', 'community'], true) && $item === null ? null : $mapping['status'] ?? null;

        $status = $pin ?? match (true) {
            $item === null => $similar ? 'alternative' : 'not-yet',
            $this->notReady($item) => 'announced',
            $community !== null => 'community',
            default => 'ported',
        };

        return [
            'package' => $package,
            'status' => $status,
            'item' => $item,
            'docs' => $mapping['docs'] ?? null,
            'note' => $mapping['note'] ?? null,
            'similar' => $similar,
        ];
    }

    private function find(array $package, array $crates, array $byName): ?array
    {
        $sameName = str_replace('/', '-', strtolower($package['name']));

        $repo = $this->ownerAndStem($package['repository']);
        $owners = array_filter([strtolower(explode('/', $package['name'])[0]), $repo[0] ?? null]);
        $sameNameOwner = $this->ownerAndStem($byName[$sameName]['repository'] ?? '')[0] ?? null;

        if (isset($byName[$sameName]) && in_array($sameNameOwner, $owners, true)) {
            return $byName[$sameName];
        }

        if ($repo === null) {
            return null;
        }

        $found = array_values(array_filter($crates, fn (array $crate) => $this->ownerAndStem($crate['repository']) === $repo));

        // one repo can publish several crates (flareapp, flareapp-laravel): prefer the Laravel one, then the newest
        usort($found, fn (array $a, array $b) => [str_contains($b['name'], 'laravel'), $b['created_at']]
            <=> [str_contains($a['name'], 'laravel'), $a['created_at']]);

        return $found[0] ?? null;
    }

    // a port by someone else counts only when its description names the package
    private function community(array $package, array $items): ?array
    {
        $found = array_values(array_filter($items, fn (array $item) => $this->portOf($item, $package)));
        // Go modules have no download counts, so the first one published wins a tie
        usort($found, fn (array $a, array $b) => [$b['downloads'], $a['created_at']] <=> [$a['downloads'], $b['created_at']]);

        return $found[0] ?? null;
    }

    private function portOf(array $item, array $package): bool
    {
        $name = strtolower($package['name']);

        // a README intro that links the package's own repo as what it ports
        if (preg_match('~github\.com/([^/]+/[^/#?]+)~i', $package['repository'], $m)
            && in_array(strtolower(preg_replace('~\.git$~', '', $m[1])), $item['claims'] ?? [], true)) {
            return true;
        }

        $text = preg_replace(self::NEGATED, 'negated', strtolower($item['description']));

        // "a port of spatie/laravel-data" or "a port of Laravel Excel (maatwebsite/excel)"
        $composer = '~\b(?:port of|ported from) (?:the )?(?:[^.()]{0,40}\()?'.preg_quote($name, '~').'(?![\w/-])~';

        if (preg_match($composer, $text) === 1) {
            return true;
        }

        if (! str_starts_with($name, 'laravel/')) {
            return false;
        }

        // "a port of Laravel Sanctum." but not "a port of Laravel Cashier Paddle."
        $readable = preg_quote(str_replace(['/', '-'], ' ', $name), '~');

        return preg_match('~\b(?:port of|ported from) (?:the )?'.$readable.'(?=$|[.,;:)!\'’]|\s(?:with|for|in|and)\b)~u', $text) === 1;
    }

    private function ownerAndStem(string $url): ?array
    {
        if (! preg_match('~github\.com/([^/]+)/([^/#?]+)~i', $url, $m)) {
            return null;
        }

        $stem = preg_replace(['~\.git$~', '~^laravel-(rust|go)-~', '~^((laravel|go|rust)-)+~', '~(-(rust|go|laravel|php))+$~'], '', strtolower($m[2]));

        return [strtolower($m[1]), $stem];
    }

    private function notReady(array $crate): bool
    {
        return preg_match('/not ready|under development|placeholder/i', $crate['description']) === 1;
    }
}
