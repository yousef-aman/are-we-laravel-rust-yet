<?php

namespace App;

final class Packagist
{
    public static function top(Http $http, int $limit = 150): array
    {
        $packages = [];
        $url = 'https://packagist.org/search.json?tags=laravel&per_page=100';

        while ($url && count($packages) < $limit) {
            $json = $http->json($url);
            $packages = [...$packages, ...self::parse($json)];
            $url = $json['next'] ?? null;
        }

        return array_slice($packages, 0, $limit);
    }

    public static function parse(array $json): array
    {
        return array_map(fn (array $result) => [
            'name' => $result['name'],
            'description' => $result['description'] ?? '',
            'downloads' => $result['downloads'] ?? 0,
            'repository' => $result['repository'] ?? '',
        ], $json['results'] ?? []);
    }
}
