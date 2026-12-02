<?php

use App\Crates;
use App\Http;
use App\Packagist;

function apiFixture(string $name): array
{
    return json_decode(file_get_contents(__DIR__."/fixtures/{$name}.json"), true);
}

it('packagist parse keeps name downloads repository', function () {
    $packages = Packagist::parse(apiFixture('packagist'));

    expect($packages)->toHaveCount(99)
        ->and($packages[0]['name'])->toBe('laravel/framework')
        ->and($packages[0]['downloads'])->toBeGreaterThan(0)
        ->and($packages[0]['repository'])->toBe('https://github.com/laravel/framework');
});

it('crates parse reads the newest version and publisher', function () {
    $publishers = Crates::parseDependents(apiFixture('dependents-page1'));
    $crates = array_column(Crates::parseCrates(apiFixture('crates-batch')), null, 'name');

    expect($publishers['spatie-laravel-permission'])->toBe('freekmurze')
        ->and($crates['spatie-laravel-permission']['version'])->toBe('0.1.1')
        ->and($crates['spatie-laravel-permission']['repository'])->toBe('https://github.com/spatie/laravel-permission-rust')
        ->and($crates['filament-rust']['version'])->toBe('0.1.0-alpha.1')
        ->and($crates['filament-rust']['repository'])->toBe('');
});

it('crates pages through all dependents', function () {
    $http = new class extends Http
    {
        public array $requests = [];

        public function json(string $url): array
        {
            $this->requests[] = $url;
            parse_str(parse_url($url, PHP_URL_QUERY), $query);

            if (str_contains($url, 'reverse_dependencies')) {
                $page = (int) $query['page'];
                $names = range($page === 1 ? 1 : 101, $page === 1 ? 100 : 150);

                return [
                    'meta' => ['total' => 150],
                    'dependencies' => array_map(fn ($n) => ['version_id' => $n], $names),
                    'versions' => array_map(fn ($n) => ['id' => $n, 'crate' => "crate-{$n}", 'published_by' => null], $names),
                ];
            }

            return ['crates' => array_map(fn ($name) => [
                'name' => $name, 'default_version' => '0.1.0', 'created_at' => '2026-12-01T00:00:00Z',
                'description' => '', 'repository' => null, 'downloads' => 0,
            ], $query['ids'])];
        }
    };

    $crates = Crates::dependents($http);
    $pages = array_filter($http->requests, fn ($url) => str_contains($url, 'reverse_dependencies'));

    expect($crates)->toHaveCount(150)
        ->and(array_unique(array_column($crates, 'name')))->toHaveCount(150)
        ->and($pages)->toHaveCount(2);
});

it('packagist top sorts by downloads', function () {
    $http = new class extends Http
    {
        public function json(string $url): array
        {
            return ['results' => [
                ['name' => 'a/small', 'downloads' => 10],
                ['name' => 'b/big', 'downloads' => 500],
                ['name' => 'c/middle', 'downloads' => 90],
            ]];
        }
    };

    expect(array_column(Packagist::top($http, 2), 'name'))->toBe(['b/big', 'c/middle']);
});

it('packagist reads a single package', function () {
    $package = Packagist::parsePackage(apiFixture('package-livewire'));

    expect($package['name'])->toBe('livewire/livewire')
        ->and($package['repository'])->toBe('https://github.com/livewire/livewire')
        ->and($package['downloads'])->toBe(131843293);
});

it('packagist package is null only for a 404', function () {
    $http = new class extends Http
    {
        public int $status = 404;

        public function json(string $url): array
        {
            throw new RuntimeException('nope', $this->status);
        }
    };

    expect(Packagist::package($http, 'a/missing'))->toBeNull();

    $http->status = 429;
    Packagist::package($http, 'a/busy');
})->throws(RuntimeException::class);

it('packagist drops abandoned packages', function () {
    $packages = Packagist::parse(['results' => [
        ['name' => 'fruitcake/laravel-cors', 'downloads' => 9, 'abandoned' => true],
        ['name' => 'a/fine', 'downloads' => 5],
    ]]);

    expect(array_column($packages, 'name'))->toBe(['a/fine']);
});
