<?php

namespace App;

final class Packagist
{
    public static function top(Http $http, int $limit = 150): array
    {
        $packages = [];
        $url = 'https://packagist.org/search.json?tags=laravel&per_page=100';

        // the tag search is not ordered by downloads and stops at 300 results, so read it all and sort
        for ($page = 1; $url && $page <= 10; $page++) {
            $json = $http->json($url);
            $packages = [...$packages, ...self::parse($json)];
            $url = $json['next'] ?? null;
        }

        // packages without the laravel keyword (sushi, laracasts/flash) only show up as dependents of the framework
        foreach (['illuminate/support', 'illuminate/contracts', 'laravel/framework'] as $dependency) {
            $url = "https://packagist.org/packages/{$dependency}/dependents.json?order_by=downloads&requires=require";

            for ($page = 1; $url && $page <= 3; $page++) {
                $json = $http->json($url);
                $packages = [...$packages, ...self::parseDependents($json)];
                $url = $json['next'] ?? null;
            }
        }

        $unique = [];

        foreach ($packages as $package) {
            $unique[$package['name']] ??= $package;
        }

        usort($unique, fn (array $a, array $b) => $b['downloads'] <=> $a['downloads']);

        // the dependents list has no repository, and the matcher needs it to tell the original author
        return array_map(fn (array $package) => $package['repository'] === null
            ? [...$package, 'repository' => self::package($http, $package['name'])['repository'] ?? '']
            : $package, array_slice($unique, 0, $limit));
    }

    public static function parseDependents(array $json): array
    {
        $packages = array_filter($json['packages'] ?? [], fn (array $package) => empty($package['abandoned'])
            && ($package['type'] ?? '') !== 'project'
            && ! str_starts_with($package['name'], 'illuminate/'));

        return array_values(array_map(fn (array $package) => [
            'name' => $package['name'],
            'description' => $package['description'] ?? '',
            'downloads' => $package['downloads'] ?? 0,
            'repository' => null,
        ], $packages));
    }

    public static function package(Http $http, string $name): ?array
    {
        try {
            return self::parsePackage($http->json("https://packagist.org/packages/{$name}.json"));
        } catch (\RuntimeException $e) {
            return $e->getCode() === 404 ? null : throw $e;
        }
    }

    public static function parsePackage(array $json): array
    {
        $package = $json['package'];

        return [
            'name' => $package['name'],
            'description' => $package['description'] ?? '',
            'downloads' => $package['downloads']['total'] ?? 0,
            'repository' => $package['repository'] ?? '',
        ];
    }

    public static function parse(array $json): array
    {
        $results = array_filter($json['results'] ?? [], fn (array $result) => empty($result['abandoned']));

        return array_values(array_map(fn (array $result) => [
            'name' => $result['name'],
            'description' => $result['description'] ?? '',
            'downloads' => $result['downloads'] ?? 0,
            'repository' => $result['repository'] ?? '',
        ], $results));
    }
}
