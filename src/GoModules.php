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
            $repos = $http->json(self::SEARCH."&page={$page}")['items'] ?? [];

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
            return $e->getCode() === 404 ? null : throw $e;
        }

        $module = self::parseGoMod($goMod);

        return $module ? [...self::item($repo), 'name' => $module] : null;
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
