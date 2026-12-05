<?php

namespace App;

use RuntimeException;

final class GoModules
{
    private const SEARCH = 'https://api.github.com/search/repositories?q=laravel+go+in:name,description,readme+language:Go+pushed:>2026-11-09&sort=updated&per_page=100';

    public static function search(Http $http): array
    {
        $modules = [];

        for ($page = 1; $page <= 10; $page++) {
            $json = $http->json(self::SEARCH."&page={$page}");

            if (($json['incomplete_results'] ?? false) || ! isset($json['items'])) {
                throw new RuntimeException('GitHub search returned incomplete results');
            }

            $repos = $json['items'];

            foreach ($repos as $repo) {
                if ($module = self::module($http, $repo)) {
                    $modules[$module['name']] ??= $module;
                }
            }

            if (count($repos) < 100) {
                break;
            }
        }

        return array_values($modules);
    }

    // Spatie ships general Go ports (spatie/ray-go) that never require go.laravel.com, so search can't find them
    public static function lookups(Http $http, array $packages, array $owners, array $known): array
    {
        $found = [];

        foreach ($packages as $package) {
            if (! preg_match('~github\.com/([^/]+)/([^/#?]+)~i', $package['repository'] ?? '', $m) || ! in_array(strtolower($m[1]), $owners, true)) {
                continue;
            }

            $owner = strtolower($m[1]);
            $repo = strtolower(preg_replace('~\.git$~', '', $m[2]));
            $stem = preg_replace(['~^laravel-~', '~-laravel$~'], '', $repo);

            foreach (array_unique(["{$owner}/{$stem}-go", "{$owner}/{$repo}-go"]) as $fullName) {
                $module = "github.com/{$fullName}";

                if (! isset($found[$module]) && ! in_array($module, $known, true) && $item = self::lookup($http, $fullName)) {
                    $found[$module] = $item;
                }
            }
        }

        return array_values($found);
    }

    public static function repo(Http $http, string $module): ?array
    {
        if (! preg_match('~^github\.com/([^/]+/[^/]+)~', $module, $m)) {
            return null;
        }

        try {
            $repo = $http->json("https://api.github.com/repos/{$m[1]}");
        } catch (RuntimeException $e) {
            return $e->getCode() === 404 ? null : throw $e;
        }

        return [...self::item($repo), 'name' => $module];
    }

    public static function parseGoMod(string $text): ?string
    {
        if (! preg_match('~^module\s+"?([^\s"]+)~m', $text, $m)) {
            return null;
        }

        $module = $m[1];
        $requires = preg_match('~^(require\s+|\t)go\.laravel\.com\s+v~m', $text) === 1;

        return $requires && str_contains($module, '.') && $module !== 'go.laravel.com' ? $module : null;
    }

    // "after [Laravel Excel](https://github.com/SpartnerNL/Laravel-Excel)" in the intro names the repo it ports
    public static function parseReadme(string $markdown): array
    {
        $intro = preg_replace(Matcher::NEGATED, 'negated', strtolower(preg_split('~^##\s~m', $markdown, 2)[0]));

        preg_match_all('~\b(?:port of|ported from|after)\s+(?:the\s+)?\[[^\]]+\]\(https?://github\.com/([\w.-]+/[\w.-]+?)(?:\.git)?(?:[/#?][^)\s]*)?\)~', $intro, $m);

        return array_values(array_unique($m[1]));
    }

    private static function module(Http $http, array $repo): ?array
    {
        try {
            $goMod = $http->text("https://raw.githubusercontent.com/{$repo['full_name']}/HEAD/go.mod");
        } catch (RuntimeException $e) {
            return self::skippable($e) ? null : throw $e;
        }

        $module = self::parseGoMod($goMod);

        if ($module === null || ! self::belongs($module, $repo['full_name'])) {
            return null;
        }

        return [...self::item($repo), 'name' => $module, 'claims' => self::claims($http, $repo['full_name'])];
    }

    // many repos leave the GitHub description empty, so the README is the only place that says what they port
    private static function claims(Http $http, string $fullName): array
    {
        try {
            return self::parseReadme($http->text("https://raw.githubusercontent.com/{$fullName}/HEAD/README.md"));
        } catch (RuntimeException $e) {
            return self::skippable($e) ? [] : throw $e;
        }
    }

    private static function lookup(Http $http, string $fullName): ?array
    {
        try {
            $goMod = $http->text("https://raw.githubusercontent.com/{$fullName}/HEAD/go.mod");
        } catch (RuntimeException $e) {
            return self::skippable($e) ? null : throw $e;
        }

        if (! preg_match('~^module\s+"?([^\s"]+)~m', $goMod, $m) || ! self::belongs($m[1], $fullName)) {
            return null;
        }

        $repo = ['html_url' => "https://github.com/{$fullName}", 'owner' => ['login' => explode('/', $fullName)[0]]];

        return [...self::item($repo), 'name' => $m[1]];
    }

    // a missing or blocked repo is skipped; a server error stops the build so the old page stays up
    private static function skippable(RuntimeException $e): bool
    {
        return $e->getCode() >= 400 && $e->getCode() < 500 && $e->getCode() !== 429;
    }

    // a copied repo keeps the original module path, so only the repo the path points to may claim it
    private static function belongs(string $module, string $fullName): bool
    {
        $module = strtolower($module);
        $home = 'github.com/'.strtolower($fullName);

        return ! str_starts_with($module, 'github.com/') || $module === $home || str_starts_with($module, "{$home}/");
    }

    private static function item(array $repo): array
    {
        return [
            'name' => '',
            'version' => '',
            'created_at' => $repo['created_at'] ?? '',
            'description' => trim($repo['description'] ?? ''),
            'repository' => $repo['html_url'] ?? '',
            'publisher' => $repo['owner']['login'] ?? '',
            'downloads' => 0,
        ];
    }
}
