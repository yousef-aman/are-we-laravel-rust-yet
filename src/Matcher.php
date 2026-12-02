<?php

namespace App;

final class Matcher
{
    public function match(array $packages, array $crates, array $mappings): array
    {
        $byName = array_column($crates, null, 'name');
        $rows = [];

        foreach ($packages as $package) {
            if (in_array($package['name'], $mappings['exclude'] ?? [], true)) {
                continue;
            }

            $rows[] = $this->row($package, $crates, $byName, $mappings['packages'][$package['name']] ?? null);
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

            $phpRepo = preg_replace(['~^laravel-rust-~', '~-rust$~'], ['laravel-', ''], $repo);

            if ($phpRepo !== $repo) {
                $names[] = "{$owner}/{$phpRepo}";
            }
        }

        return array_values(array_unique($names));
    }

    private function row(array $package, array $crates, array $byName, ?array $mapping): array
    {
        $pinned = isset($mapping['crate']) || isset($mapping['status']);
        $crate = $pinned
            ? $byName[$mapping['crate'] ?? ''] ?? null
            : $this->find($package, $crates, $byName);

        $status = $mapping['status'] ?? match (true) {
            $crate === null => 'not-yet',
            $this->notReady($crate) => 'announced',
            default => 'ported',
        };

        return [
            'package' => $package,
            'status' => $status,
            'crate' => $crate,
            'docs' => $mapping['docs'] ?? null,
            'note' => $mapping['note'] ?? null,
            'similar' => array_values(array_filter(array_map(fn (string $name) => $byName[$name] ?? null, $mapping['similar'] ?? []))),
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

    private function ownerAndStem(string $url): ?array
    {
        if (! preg_match('~github\.com/([^/]+)/([^/#?]+)~i', $url, $m)) {
            return null;
        }

        $stem = preg_replace(['~\.git$~', '~^laravel-rust-~', '~^laravel-~', '~(-(rust|laravel|php))+$~'], '', strtolower($m[2]));

        return [strtolower($m[1]), $stem];
    }

    private function notReady(array $crate): bool
    {
        return preg_match('/not ready|under development|placeholder/i', $crate['description']) === 1;
    }
}
