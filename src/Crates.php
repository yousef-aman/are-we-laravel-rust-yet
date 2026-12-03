<?php

namespace App;

final class Crates
{
    private const API = 'https://crates.io/api/v1';

    public static function dependents(Http $http): array
    {
        $publishers = [];

        for ($page = 1; ; $page++) {
            $json = $http->json(self::API."/crates/laravel-rust/reverse_dependencies?per_page=100&page={$page}");
            $found = self::parseDependents($json);

            if ($found === []) {
                break;
            }

            $publishers += $found;

            if (count($publishers) >= ($json['meta']['total'] ?? 0)) {
                break;
            }
        }

        return array_map(
            fn (array $crate) => [...$crate, 'publisher' => $publishers[$crate['name']] ?? ''],
            self::details($http, array_keys($publishers)),
        );
    }

    public static function names(array $packages): array
    {
        $names = [];

        foreach ($packages as $package) {
            [$vendor, $name] = explode('/', strtolower($package['name'])) + [1 => ''];
            // spatie/laravel-ray ships as spatie-ray
            $names[] = "{$vendor}-{$name}";
            $names[] = $vendor.'-'.preg_replace(['~^laravel-~', '~-laravel$~'], '', $name);
        }

        return array_values(array_unique($names));
    }

    public static function details(Http $http, array $names): array
    {
        $crates = [];

        foreach (array_chunk($names, 30) as $chunk) {
            $ids = implode('&', array_map(fn ($name) => 'ids[]='.urlencode($name), $chunk));
            $crates = [...$crates, ...self::parseCrates($http->json(self::API."/crates?{$ids}&per_page=30"))];
        }

        return $crates;
    }

    public static function parseDependents(array $json): array
    {
        $versions = array_column($json['versions'] ?? [], null, 'id');
        $publishers = [];

        foreach ($json['dependencies'] ?? [] as $dependency) {
            $version = $versions[$dependency['version_id']] ?? null;

            if ($version !== null) {
                $publishers[$version['crate']] ??= $version['published_by']['login'] ?? '';
            }
        }

        return $publishers;
    }

    public static function parseCrates(array $json): array
    {
        return array_map(fn (array $crate) => [
            'name' => $crate['name'],
            'version' => $crate['default_version'] ?? $crate['max_version'] ?? '',
            'created_at' => $crate['created_at'] ?? '',
            'description' => trim($crate['description'] ?? ''),
            'repository' => $crate['repository'] ?? '',
            'publisher' => '',
            'downloads' => $crate['downloads'] ?? 0,
        ], $json['crates'] ?? []);
    }
}
