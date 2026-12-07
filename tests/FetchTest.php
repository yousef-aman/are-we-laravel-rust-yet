<?php

use App\Crates;
use App\GoModules;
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

it('packagist top adds laravel packages without the laravel keyword', function () {
    $http = new class extends Http
    {
        public array $urls = [];

        public function json(string $url): array
        {
            $this->urls[] = $url;
            $dependents = fn (string $name) => str_contains($url, "/packages/{$name}/dependents.json");
            $entry = fn (string $name, int $downloads, array $extra = []) => ['name' => $name, 'description' => '', 'downloads' => $downloads, 'abandoned' => 0, 'type' => 'library', ...$extra];

            return match (true) {
                str_contains($url, 'search.json') => ['results' => [['name' => 'a/tagged', 'downloads' => 100, 'repository' => 'https://github.com/a/tagged']]],
                $dependents('illuminate/support') && str_contains($url, 'page=2') => ['packages' => [$entry('laracasts/flash', 300)]],
                $dependents('illuminate/support') => ['packages' => [
                    $entry('calebporzio/sushi', 500),
                    $entry('illuminate/redis', 900),
                    $entry('a/tagged', 100),
                    $entry('acme/app', 800, ['type' => 'project']),
                    $entry('old/thing', 700, ['abandoned' => 'new/thing']),
                ], 'next' => 'https://packagist.org/packages/illuminate/support/dependents.json?page=2&order_by=downloads&requires=all'],
                str_contains($url, 'dependents.json') => ['packages' => [], 'next' => null],
                default => ['package' => ['name' => 'x', 'description' => '', 'downloads' => ['total' => 1], 'repository' => preg_replace('~^.*/packages/(.+)\.json$~', 'https://github.com/$1', $url)]],
            };
        }
    };

    $packages = Packagist::top($http, 10);

    expect(array_column($packages, 'name'))->toBe(['calebporzio/sushi', 'laracasts/flash', 'a/tagged'])
        ->and($packages[0]['repository'])->toBe('https://github.com/calebporzio/sushi')
        ->and($packages[2]['repository'])->toBe('https://github.com/a/tagged')
        ->and(array_filter($http->urls, fn (string $url) => str_contains($url, 'packages/a/tagged.json')))->toBe([]);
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

it('go mod parse keeps only libraries that require laravel go', function () {
    $block = "module github.com/acme/laravel-go-thing\n\ngo 1.27\n\nrequire (\n\tgithub.com/x/y v1.0.0\n\tgo.laravel.com v0.1.0\n)\n";
    $single = "module github.com/tighten/ziggy-go\n\nrequire go.laravel.com v0.1.0\n";
    $indirect = "module github.com/acme/other\n\nrequire (\n\tgo.laravel.com v0.1.0 // indirect\n)\n";

    expect(GoModules::parseGoMod($block))->toBe('github.com/acme/laravel-go-thing')
        ->and(GoModules::parseGoMod($single))->toBe('github.com/tighten/ziggy-go')
        ->and(GoModules::parseGoMod($indirect))->toBe('github.com/acme/other')
        ->and(GoModules::parseGoMod("module app\n\nrequire go.laravel.com v0.1.0\n"))->toBeNull()
        ->and(GoModules::parseGoMod("module github.com/acme/plain\n\nrequire github.com/x/y v1.0.0\n"))->toBeNull()
        ->and(GoModules::parseGoMod("module go.laravel.com\n\nrequire github.com/x/y v1.0.0\n"))->toBeNull()
        ->and(GoModules::parseGoMod("module github.com/acme/notes\n\n// go.laravel.com someday\n"))->toBeNull();
});

it('go modules search keeps repos whose go.mod requires laravel go', function () {
    $http = new class extends Http
    {
        public function json(string $url): array
        {
            return ['total_count' => 2, 'items' => [
                ['full_name' => 'tighten/ziggy-go', 'html_url' => 'https://github.com/tighten/ziggy-go', 'description' => 'Ziggy for Laravel Go', 'created_at' => '2026-12-02T20:00:00Z', 'owner' => ['login' => 'tighten']],
                ['full_name' => 'someone/demo-app', 'html_url' => 'https://github.com/someone/demo-app', 'description' => null, 'created_at' => '2026-12-02T21:00:00Z', 'owner' => ['login' => 'someone']],
            ]];
        }

        public function text(string $url): string
        {
            return str_contains($url, 'tighten/ziggy-go')
                ? "module github.com/tighten/ziggy-go\n\nrequire go.laravel.com v0.1.0\n"
                : throw new RuntimeException('not found', 404);
        }
    };

    $modules = GoModules::search($http);

    expect($modules)->toHaveCount(1)
        ->and($modules[0])->toMatchArray([
            'name' => 'github.com/tighten/ziggy-go',
            'repository' => 'https://github.com/tighten/ziggy-go',
            'publisher' => 'tighten',
            'created_at' => '2026-12-02T20:00:00Z',
            'description' => 'Ziggy for Laravel Go',
            'version' => '',
        ]);
});

it('go modules search fails loudly when github fails', function () {
    $http = new class extends Http
    {
        public function json(string $url): array
        {
            throw new RuntimeException('rate limited', 403);
        }
    };

    GoModules::search($http);
})->throws(RuntimeException::class, 'rate limited');

it('github token goes only to the github api', function () {
    expect(Http::headers('https://api.github.com/search/repositories?q=x', 'secret'))->toContain('Authorization: Bearer secret')
        ->and(Http::headers('https://raw.githubusercontent.com/a/b/HEAD/go.mod', 'secret'))->not->toContain('Authorization: Bearer secret')
        ->and(Http::headers('https://crates.io/api/v1/crates', 'secret'))->not->toContain('Authorization: Bearer secret')
        ->and(Http::headers('https://api.github.com/repos/a/b', null))->not->toContain('Authorization: Bearer ');
});

function flakyHttp(array $responses): Http
{
    return new class($responses) extends Http
    {
        public int $calls = 0;

        public function __construct(private array $responses)
        {
            parent::__construct(null, [0, 0]);
        }

        protected function request(string $url): array
        {
            return $this->responses[$this->calls++];
        }
    };
}

it('a dropped connection is retried', function () {
    $http = flakyHttp([[false, 0, 'Could not connect to server'], ['{"ok":true}', 200, '']]);

    expect($http->json('https://example.invalid/packages/a/b.json'))->toBe(['ok' => true])
        ->and($http->calls)->toBe(2);
});

it('a download cut off halfway is retried', function () {
    $http = flakyHttp([[false, 200, 'Operation timed out after 20000 milliseconds with 210583 bytes received'], ['{"ok":true}', 200, '']]);

    expect($http->json('https://example.invalid/search'))->toBe(['ok' => true])
        ->and($http->calls)->toBe(2);
});

it('a request that keeps failing stops after three tries', function () {
    $http = flakyHttp(array_fill(0, 3, [false, 0, 'Could not connect to server']));

    expect(fn () => $http->text('https://example.invalid/packages/a/b.json'))->toThrow(RuntimeException::class, 'Could not connect to server')
        ->and($http->calls)->toBe(3);
});

it('a not found answer is not retried', function () {
    $http = flakyHttp([['', 404, '']]);

    expect(fn () => $http->text('https://example.invalid/packages/a/b.json'))->toThrow(RuntimeException::class, 'HTTP 404')
        ->and($http->calls)->toBe(1);
});

function fakeGitHub(array $search, array $goMods): Http
{
    return new class($search, $goMods) extends Http
    {
        public function __construct(private array $search, private array $goMods) {}

        public function json(string $url): array
        {
            return $this->search;
        }

        public function text(string $url): string
        {
            foreach ($this->goMods as $repo => $goMod) {
                if (str_contains($url, "/{$repo}/")) {
                    return is_int($goMod) ? throw new RuntimeException('failed', $goMod) : $goMod;
                }
            }

            throw new RuntimeException('not found', 404);
        }
    };
}

function searchRepo(string $fullName): array
{
    return [
        'full_name' => $fullName, 'html_url' => "https://github.com/{$fullName}", 'description' => '',
        'created_at' => '2026-12-02T20:00:00Z', 'owner' => ['login' => explode('/', $fullName)[0]],
    ];
}

it('go readme parse finds the repos it claims to port', function () {
    $after = "# Excel for Laravel for Go\n\nExports for [Laravel for Go](https://go.laravel.com), after [Laravel Excel](https://github.com/SpartnerNL/Laravel-Excel) (`maatwebsite/excel`): collections and queries.\n\n## Install\n";
    $portOf = "# laravel-go-fortify\n\nAn authentication backend.\n\nIt is a port of [`laravel/fortify`](https://github.com/laravel/fortify), written the Go way.\n";
    $later = "# Admin\n\nAn admin panel for [Laravel for Go](https://go.laravel.com).\n\n## Credits\n\nThe tables are a port of [Filament](https://github.com/filamentphp/filament).\n";
    $negated = "# Tokens\n\nToken auth. This is not a port of [Laravel Sanctum](https://github.com/laravel/sanctum).\n";
    $mention = "# Volt\n\nBuilt on [laravel-go-livewire](https://github.com/acme/laravel-go-livewire), works with [Livewire](https://github.com/livewire/livewire).\n";

    expect(GoModules::parseReadme($after))->toBe(['spartnernl/laravel-excel'])
        ->and(GoModules::parseReadme($portOf))->toBe(['laravel/fortify'])
        ->and(GoModules::parseReadme('Ported from [Sushi](https://github.com/calebporzio/sushi.git).'))->toBe(['calebporzio/sushi'])
        ->and(GoModules::parseReadme('A port of [Pulse](https://github.com/laravel/pulse/tree/1.x) for Go.'))->toBe(['laravel/pulse'])
        ->and(GoModules::parseReadme($later))->toBe([])
        ->and(GoModules::parseReadme($negated))->toBe([])
        ->and(GoModules::parseReadme($mention))->toBe([]);
});

function fakeGitHubWithReadme(string|int $readme): Http
{
    return new class($readme) extends Http
    {
        public function __construct(private string|int $readme) {}

        public function json(string $url): array
        {
            return ['items' => [searchRepo('acme/laravel-go-excel')]];
        }

        public function text(string $url): string
        {
            if (str_ends_with($url, '/go.mod')) {
                return "module github.com/acme/laravel-go-excel\n\nrequire go.laravel.com v0.1.0\n";
            }

            return is_int($this->readme) ? throw new RuntimeException('failed', $this->readme) : $this->readme;
        }
    };
}

it('go modules search reads port claims from the readme', function () {
    $modules = GoModules::search(fakeGitHubWithReadme("# Excel\n\nExports, after [Laravel Excel](https://github.com/SpartnerNL/Laravel-Excel).\n"));

    expect($modules)->toHaveCount(1)
        ->and($modules[0]['description'])->toBe('')
        ->and($modules[0]['claims'])->toBe(['spartnernl/laravel-excel']);
});

it('a missing readme leaves the module without claims', function () {
    $modules = GoModules::search(fakeGitHubWithReadme(404));

    expect($modules)->toHaveCount(1)
        ->and($modules[0]['claims'])->toBe([]);
});

it('a readme server error stops the search', function () {
    GoModules::search(fakeGitHubWithReadme(503));
})->throws(RuntimeException::class);

it('a search past 1,000 results is split by push time', function () {
    $http = new class extends Http
    {
        public array $ranges = [];

        public function json(string $url): array
        {
            preg_match('~pushed:([^&+]+)~', $url, $m);
            $this->ranges[] = $m[1];
            $n = count($this->ranges);

            return ['total_count' => $n === 1 ? 1500 : 1, 'items' => [searchRepo("acme/repo-{$n}")]];
        }

        public function text(string $url): string
        {
            return preg_match('~/(acme/repo-\d+)/HEAD/go\.mod$~', $url, $m)
                ? "module github.com/{$m[1]}\n\nrequire go.laravel.com v0.1.0\n"
                : throw new RuntimeException('not found', 404);
        }
    };

    $modules = GoModules::search($http);
    [$whole, $left, $right] = $http->ranges;
    [$leftFrom, $leftTo] = explode('..', $left);
    [$rightFrom, $rightTo] = explode('..', $right);

    expect(array_column($modules, 'name'))->toBe(['github.com/acme/repo-2', 'github.com/acme/repo-3'])
        ->and($whole)->toBe('2026-11-10T00:00:00Z..*')
        ->and($leftFrom)->toBe('2026-11-10T00:00:00Z')
        ->and(strtotime($rightFrom) - strtotime($leftTo))->toBe(1)
        ->and($rightTo)->toBe('*');
});

it('a repo that copies another module path is skipped', function () {
    $goMod = "module github.com/tighten/ziggy-go\n\nrequire go.laravel.com v0.1.0\n";
    $http = fakeGitHub(
        ['items' => [searchRepo('bob/my-ziggy'), searchRepo('Tighten/Ziggy-Go')]],
        ['bob/my-ziggy' => $goMod, 'Tighten/Ziggy-Go' => $goMod],
    );

    $modules = GoModules::search($http);

    expect($modules)->toHaveCount(1)
        ->and($modules[0]['repository'])->toBe('https://github.com/Tighten/Ziggy-Go');
});

it('a go.mod client error skips that repo', function () {
    $http = fakeGitHub(
        ['items' => [searchRepo('blocked/repo'), searchRepo('tighten/ziggy-go')]],
        ['blocked/repo' => 451, 'tighten/ziggy-go' => "module github.com/tighten/ziggy-go\n\nrequire go.laravel.com v0.1.0\n"],
    );

    expect(GoModules::search($http))->toHaveCount(1);
});

it('a go.mod server error stops the search', function () {
    $http = fakeGitHub(['items' => [searchRepo('tighten/ziggy-go')]], ['tighten/ziggy-go' => 503]);

    GoModules::search($http);
})->throws(RuntimeException::class);

it('incomplete search results stop the search', function () {
    $http = fakeGitHub(['incomplete_results' => true, 'items' => [searchRepo('tighten/ziggy-go')]], []);

    GoModules::search($http);
})->throws(RuntimeException::class, 'incomplete');

it('go modules repo builds an item for a hand-added module', function () {
    $http = new class extends Http
    {
        public function json(string $url): array
        {
            return str_contains($url, '/repos/tighten/ziggy-go')
                ? [...searchRepo('tighten/ziggy-go'), 'description' => 'Ziggy for Laravel Go']
                : throw new RuntimeException('not found', 404);
        }
    };

    expect(GoModules::repo($http, 'github.com/tighten/ziggy-go'))->toMatchArray([
        'name' => 'github.com/tighten/ziggy-go',
        'repository' => 'https://github.com/tighten/ziggy-go',
        'publisher' => 'tighten',
        'description' => 'Ziggy for Laravel Go',
    ])
        ->and(GoModules::repo($http, 'github.com/gone/away'))->toBeNull()
        ->and(GoModules::repo($http, 'go.acme.dev/thing'))->toBeNull();
});

it('crate names from packages', function () {
    expect(Crates::names([
        ['name' => 'spatie/image'],
        ['name' => 'Spatie/Laravel-Data'],
        ['name' => 'spatie/image'],
        ['name' => 'spatie/laravel-ray'],
    ]))->toBe(['spatie-image', 'spatie-laravel-data', 'spatie-data', 'spatie-laravel-ray', 'spatie-ray']);
});

it('go lookups find same-author modules next to their php repos', function () {
    $http = new class extends Http
    {
        public array $requests = [];

        public function text(string $url): string
        {
            $this->requests[] = $url;

            return match (true) {
                str_contains($url, '/spatie/ray-go/') => "module github.com/spatie/ray-go\n\ngo 1.27\n",
                str_contains($url, '/spatie/image-go/') => "module github.com/spatie/image-go\n",
                default => throw new RuntimeException('not found', 404),
            };
        }
    };

    $modules = GoModules::lookups($http, [
        ['name' => 'spatie/laravel-ray', 'repository' => 'https://github.com/spatie/laravel-ray'],
        ['name' => 'spatie/image', 'repository' => 'https://github.com/spatie/image.git'],
        ['name' => 'acme/thing', 'repository' => 'https://github.com/acme/thing'],
    ], ['spatie'], ['github.com/spatie/image-go']);

    expect(array_column($modules, 'name'))->toBe(['github.com/spatie/ray-go'])
        ->and($modules[0])->toMatchArray(['repository' => 'https://github.com/spatie/ray-go', 'publisher' => 'spatie'])
        ->and(implode(' ', $http->requests))->not->toContain('acme')
        ->and(implode(' ', $http->requests))->not->toContain('image-go');
});

it('go lookups skip a module path that points elsewhere', function () {
    $http = new class extends Http
    {
        public function text(string $url): string
        {
            return str_contains($url, '/spatie/ray-go/')
                ? "module github.com/someone/else\n"
                : throw new RuntimeException('not found', 404);
        }
    };

    expect(GoModules::lookups($http, [['name' => 'spatie/laravel-ray', 'repository' => 'https://github.com/spatie/laravel-ray']], ['spatie'], []))->toBe([]);
});
