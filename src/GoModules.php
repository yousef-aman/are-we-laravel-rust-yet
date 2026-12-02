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

    private static function module(Http $http, array $repo): ?array
    {
        try {
            $goMod = $http->text("https://raw.githubusercontent.com/{$repo['full_name']}/HEAD/go.mod");
        } catch (RuntimeException $e) {
            // a missing or blocked repo is skipped; a server error stops the build so the old page stays up
            $skip = $e->getCode() >= 400 && $e->getCode() < 500 && $e->getCode() !== 429;

            return $skip ? null : throw $e;
        }

        $module = self::parseGoMod($goMod);

        if ($module === null || ! self::belongs($module, $repo['full_name'])) {
            return null;
        }

        return [...self::item($repo), 'name' => $module];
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
