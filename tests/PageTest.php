<?php

use App\Page;

function cell(string $status, ?array $item = null, ?string $docs = null): array
{
    return ['status' => $status, 'item' => $item, 'docs' => $docs, 'note' => null, 'similar' => []];
}

function row(string $name, string $status, ?array $crate = null, ?string $docs = null, ?array $go = null): array
{
    return [
        'package' => ['name' => $name, 'description' => '', 'downloads' => 1000, 'repository' => ''],
        'rust' => cell($status, $crate, $docs),
        'go' => $go ?? cell('not-yet'),
    ];
}

function pageModule(string $name, string $repository, string $description = ''): array
{
    return [
        'name' => $name, 'version' => '', 'created_at' => '2026-12-02T20:00:00Z', 'description' => $description,
        'repository' => $repository, 'publisher' => 'someone', 'downloads' => 0,
    ];
}

function pageCrate(string $name, string $createdAt, string $description = ''): array
{
    return [
        'name' => $name, 'version' => '0.1.0', 'created_at' => $createdAt, 'description' => $description,
        'repository' => '', 'publisher' => 'someone', 'downloads' => 0,
    ];
}

$updated = new DateTimeImmutable('2026-12-02 04:00:00', new DateTimeZone('UTC'));

it('page escapes crate text', function () use ($updated) {
    $evil = pageCrate('evil-crate', '2026-12-01T00:00:00Z', '<script>alert(1)</script>');

    $html = (new Page)->render([row('a/b', 'ported', $evil)], ['rust' => [$evil], 'go' => []], $updated);

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});

it('page shows the counts', function () use ($updated) {
    $rows = [
        row('spatie/laravel-permission', 'ported', pageCrate('spatie-laravel-permission', '2026-12-01T00:00:00Z')),
        row('laravel/socialite', 'built-in', null, 'social-login'),
        row('laravel/horizon', 'not-yet'),
    ];

    $html = (new Page)->render($rows, ['rust' => [], 'go' => []], $updated);

    expect($html)->toContain('2 of the top 100')
        ->toContain('https://laravel.com/rust/docs/social-login');
});

it('page lists latest crates newest first', function () use ($updated) {
    $crates = [pageCrate('older-crate', '2026-12-01T10:00:00Z'), pageCrate('newer-crate', '2026-12-02T01:00:00Z')];

    $html = (new Page)->render([row('a/b', 'not-yet')], ['rust' => $crates, 'go' => []], $updated);

    expect(strpos($html, 'newer-crate'))->toBeLessThan(strpos($html, 'older-crate'));
});

it('build refuses empty data', function () {
    $dir = sys_get_temp_dir().'/awlry-'.uniqid();
    $from = "{$dir}-data.json";
    file_put_contents($from, json_encode(['packages' => [], 'crates' => []]));

    exec(PHP_BINARY.' '.escapeshellarg(dirname(__DIR__).'/build.php')." --from={$from} --out={$dir} 2>&1", $output, $code);
    unlink($from);

    expect($code)->toBe(1)
        ->and(implode("\n", $output))->toContain('Not enough data')
        ->and(is_dir($dir))->toBeFalse();
});

it('headline counts only listed packages', function () use ($updated) {
    $extra = row('spatie/laravel-package-tools', 'ported', pageCrate('spatie-laravel-package-tools', '2026-12-01T00:00:00Z'));
    $extra['package']['listed'] = false;
    $listed = row('laravel/socialite', 'built-in', null, 'social-login');

    $html = (new Page)->render([$extra, $listed], ['rust' => [], 'go' => []], $updated);

    expect($html)->toContain('1 of the top 100');
});

it('page shows a headline per language', function () use ($updated) {
    $rows = [
        row('spatie/laravel-permission', 'ported', pageCrate('spatie-laravel-permission', '2026-12-01T00:00:00Z')),
        row('laravel/socialite', 'built-in', null, 'social-login', cell('built-in', null, 'social-login')),
        row('laravel/horizon', 'not-yet'),
    ];

    $html = (new Page)->render($rows, ['rust' => [], 'go' => []], $updated);

    expect($html)->toContain('2 of the top 100')
        ->toContain('1 of the top 100')
        ->toContain('https://laravel.com/rust/docs/social-login')
        ->toContain('https://laravel.com/go/docs/social-login')
        ->toContain('Are we Laravel Rust yet?');
});

it('page starts on rust and picks go before it paints', function () use ($updated) {
    $html = (new Page)->render([row('a/b', 'not-yet')], ['rust' => [], 'go' => []], $updated);
    $css = file_get_contents(dirname(__DIR__).'/public/style.css');

    expect($html)->toContain('<html lang="en" data-language="rust">')
        ->toMatch('~<head>.*dataset\.language = location\.hash.*<link rel="stylesheet"~s')
        ->not->toMatch('~<[^>]*data-lang="(rust|go)"[^>]*hidden~')
        ->and($css)->toContain('html:not([data-language="go"]) [data-lang="go"]')
        ->toContain('html[data-language="go"] [data-lang="rust"]');
});

it('rows carry both statuses', function () use ($updated) {
    $html = (new Page)->render([row('a/b', 'ported', pageCrate('a-b', '2026-12-01T00:00:00Z'))], ['rust' => [], 'go' => []], $updated);

    expect($html)->toContain('data-rust="ported" data-go="not-yet"');
});

it('page links go modules to their repository', function () use ($updated) {
    $module = pageModule('github.com/tighten/ziggy-go', 'https://github.com/tighten/ziggy-go');

    $html = (new Page)->render([row('tightenco/ziggy', 'not-yet', null, null, cell('ported', $module))], ['rust' => [], 'go' => [$module]], $updated);

    expect($html)->toContain('href="https://github.com/tighten/ziggy-go"')
        ->not->toContain('crates.io/crates/github.com');
});

it('page escapes go module text', function () use ($updated) {
    $module = pageModule('github.com/evil/mod', 'https://github.com/evil/mod', '<img src=x onerror=alert(1)>');

    $html = (new Page)->render([row('a/b', 'not-yet')], ['rust' => [], 'go' => [$module]], $updated);

    expect($html)->not->toContain('<img src=x onerror=alert(1)>')
        ->toContain('&lt;img src=x onerror=alert(1)&gt;');
});

it('build rejects data without modules', function () {
    $dir = sys_get_temp_dir().'/awlry-'.uniqid();
    $from = "{$dir}-data.json";
    $packages = array_map(fn ($i) => ['name' => "acme/p{$i}", 'description' => '', 'downloads' => $i, 'repository' => ''], range(1, 60));
    $crates = array_map(fn ($i) => pageCrate("crate-{$i}", '2026-12-01T00:00:00Z'), range(1, 12));
    file_put_contents($from, json_encode(['packages' => $packages, 'crates' => $crates]));

    exec(PHP_BINARY.' '.escapeshellarg(dirname(__DIR__).'/build.php')." --from={$from} --out={$dir} 2>&1", $output, $code);
    unlink($from);

    expect($code)->toBe(1)
        ->and(implode("\n", $output))->toContain('Not enough data')->toContain('0 modules')
        ->and(is_dir($dir))->toBeFalse();
});

it('headline counts community ports', function () use ($updated) {
    $port = [...pageCrate('laravel-sanctum', '2026-12-01T00:00:00Z'), 'publisher' => 'Energon7'];

    $html = (new Page)->render([row('laravel/sanctum', 'community', $port), row('laravel/horizon', 'not-yet')], ['rust' => [], 'go' => []], $updated);

    expect($html)->toContain('1 of the top 100</strong> Laravel packages have a Rust version');
});

it('community cell names the author', function () use ($updated) {
    $port = [...pageCrate('laravel-sanctum', '2026-12-01T00:00:00Z'), 'publisher' => 'Energon7'];

    $html = (new Page)->render([row('laravel/sanctum', 'community', $port)], ['rust' => [], 'go' => []], $updated);

    expect($html)->toContain('<span class="status community">Community</span>')
        ->toContain('by Energon7')
        ->toContain('data-filter="community"');
});

it('lookup crates count as ports but stay out of the latest list', function () {
    $dir = sys_get_temp_dir().'/awlry-'.uniqid();
    $from = "{$dir}-data.json";
    $packages = array_map(fn ($i) => ['name' => "acme/p{$i}", 'description' => '', 'downloads' => $i, 'repository' => ''], range(1, 60));
    $packages[] = ['name' => 'spatie/image', 'description' => '', 'downloads' => 1000, 'repository' => 'https://github.com/spatie/image'];
    $crates = array_map(fn ($i) => pageCrate("crate-{$i}", '2026-12-01T00:00:00Z'), range(1, 12));
    $modules = array_map(fn ($i) => pageModule("github.com/acme/m{$i}", "https://github.com/acme/m{$i}"), range(1, 3));
    $lookup = [...pageCrate('spatie-image', '2026-12-01T00:00:00Z'), 'repository' => 'https://github.com/spatie/image-rust'];
    $squatter = [...pageCrate('acme-p1', '2026-12-01T00:00:00Z', 'A port of acme/p1.'), 'repository' => 'https://github.com/squatter/p1'];
    file_put_contents($from, json_encode(['packages' => $packages, 'crates' => $crates, 'modules' => $modules, 'lookups' => ['rust' => [$lookup, $squatter], 'go' => []]]));

    exec(PHP_BINARY.' '.escapeshellarg(dirname(__DIR__).'/build.php')." --from={$from} --out={$dir} 2>&1", $output, $code);
    unlink($from);
    $data = json_decode(file_get_contents("{$dir}/data.json"), true);
    $html = file_get_contents("{$dir}/index.html");
    preg_match('~<section class="latest" data-lang="rust">.*?</section>~s', $html, $latest);
    exec('rm -rf '.escapeshellarg($dir));

    $row = array_values(array_filter($data['rows'], fn ($row) => $row['package']['name'] === 'spatie/image'))[0];
    $squatted = array_values(array_filter($data['rows'], fn ($row) => $row['package']['name'] === 'acme/p1'))[0];

    expect($code)->toBe(0)
        ->and($row['rust']['status'])->toBe('ported')
        ->and($squatted['rust']['status'])->toBe('not-yet')
        ->and($row['rust']['item']['name'])->toBe('spatie-image')
        ->and($latest[0])->not->toContain('spatie-image')
        ->and($html)->toContain('12 crates depend on')
        ->and($data['lookups']['rust'])->toHaveCount(2);
});

it('alternatives do not count in the headline', function () use ($updated) {
    $alternative = cell('alternative');
    $alternative['similar'] = [pageCrate('laravel-mongodb', '2026-12-01T00:00:00Z')];
    $rows = [
        ['package' => ['name' => 'mongodb/laravel-mongodb', 'description' => '', 'downloads' => 1000, 'repository' => ''], 'rust' => $alternative, 'go' => cell('not-yet')],
        row('laravel/socialite', 'built-in', null, 'social-login'),
    ];

    $html = (new Page)->render($rows, ['rust' => [], 'go' => []], $updated);

    expect($html)->toContain('1 of the top 100</strong> Laravel packages have a Rust version')
        ->toContain('<span class="status alternative">Alternative</span>')
        ->toContain('data-filter="alternative"')
        ->toContain('https://crates.io/crates/laravel-mongodb');
});

it('mapped go modules stay out of the latest list', function () {
    $dir = sys_get_temp_dir().'/awlry-'.uniqid();
    $from = "{$dir}-data.json";
    $packages = array_map(fn ($i) => ['name' => "acme/p{$i}", 'description' => '', 'downloads' => $i, 'repository' => ''], range(1, 60));
    $packages[] = ['name' => 'barryvdh/laravel-debugbar', 'description' => '', 'downloads' => 1000, 'repository' => 'https://github.com/fruitcake/laravel-debugbar'];
    $crates = array_map(fn ($i) => pageCrate("crate-{$i}", '2026-12-01T00:00:00Z'), range(1, 12));
    $modules = array_map(fn ($i) => pageModule("github.com/acme/m{$i}", "https://github.com/acme/m{$i}"), range(1, 3));
    $debugbar = pageModule('github.com/barryvdh/go-laravel-debugbar', 'https://github.com/barryvdh/go-laravel-debugbar');
    file_put_contents($from, json_encode(['packages' => $packages, 'crates' => $crates, 'modules' => $modules, 'lookups' => ['rust' => [], 'go' => [$debugbar]]]));

    exec(PHP_BINARY.' '.escapeshellarg(dirname(__DIR__).'/build.php')." --from={$from} --out={$dir} 2>&1", $output, $code);
    unlink($from);
    $data = json_decode(file_get_contents("{$dir}/data.json"), true);
    $html = file_get_contents("{$dir}/index.html");
    preg_match('~<section class="latest" data-lang="go">.*?</section>~s', $html, $latest);
    exec('rm -rf '.escapeshellarg($dir));

    $row = array_values(array_filter($data['rows'], fn ($row) => $row['package']['name'] === 'barryvdh/laravel-debugbar'))[0];

    expect($code)->toBe(0)
        ->and($row['go']['status'])->toBe('ported')
        ->and($latest[0])->not->toContain('go-laravel-debugbar')
        ->and($html)->toContain('3 Go modules on GitHub require');
});

it('page explains each status', function () use ($updated) {
    $html = (new Page)->render([row('a/b', 'not-yet')], ['rust' => [], 'go' => []], $updated);

    expect($html)->toContain('<table class="breakdown">')
        ->toContain('<td><span class="status community">Community</span></td>')
        ->toContain('<td><span class="status alternative">Alternative</span></td>')
        ->toContain('Someone else ported it');
});

it('stats count the top 100 per language', function () {
    $unlisted = row('z/z', 'ported', pageCrate('z-z', '2026-12-01T00:00:00Z'));
    $unlisted['package']['listed'] = false;
    $rows = [row('a/a', 'ported'), row('b/b', 'community'), row('c/c', 'built-in'), row('d/d', 'not-yet'), $unlisted];

    $stats = Page::stats($rows);

    expect($stats['rust'])->toMatchArray(['covered' => 3, 'total' => 4, 'percent' => 75])
        ->and($stats['rust']['counts']['not-yet'])->toBe(1)
        ->and($stats['rust']['counts'])->not->toHaveKey('alternative')
        ->and($stats['go'])->toMatchArray(['covered' => 0, 'total' => 4, 'percent' => 0]);
});

it('page shows coverage cards', function () use ($updated) {
    $rows = [row('a/a', 'ported'), row('b/b', 'community'), row('c/c', 'built-in'), row('d/d', 'not-yet')];

    $html = (new Page)->render($rows, ['rust' => [], 'go' => []], $updated);

    expect($html)->toContain('<section class="coverage">')
        ->toContain('<span class="percent">75%</span>')
        ->toContain('3 of 4 covered')
        ->toContain('<span class="seg ported" style="width:25%"');
});

it('build writes the history with one point per day', function () {
    $dir = sys_get_temp_dir().'/awlry-'.uniqid();
    $from = "{$dir}-data.json";
    $history = "{$dir}-history.json";
    $packages = array_map(fn ($i) => ['name' => "acme/p{$i}", 'description' => '', 'downloads' => $i, 'repository' => ''], range(1, 60));
    $crates = array_map(fn ($i) => pageCrate("crate-{$i}", '2026-12-01T00:00:00Z'), range(1, 12));
    $modules = array_map(fn ($i) => pageModule("github.com/acme/m{$i}", "https://github.com/acme/m{$i}"), range(1, 3));
    file_put_contents($from, json_encode(['packages' => $packages, 'crates' => $crates, 'modules' => $modules]));
    file_put_contents($history, json_encode([['date' => '2026-01-01', 'rust' => 1, 'go' => 2]]));

    exec(PHP_BINARY.' '.escapeshellarg(dirname(__DIR__).'/build.php')." --from={$from} --history={$history} --out={$dir} 2>&1", $output, $code);
    $written = json_decode(file_get_contents("{$dir}/history.json"), true);
    $data = json_decode(file_get_contents("{$dir}/data.json"), true);
    $html = file_get_contents("{$dir}/index.html");
    $badge = is_file("{$dir}/badges/acme/p1.svg");
    $feed = is_file("{$dir}/feed.xml");
    exec('rm -rf '.escapeshellarg($dir).' '.escapeshellarg($from).' '.escapeshellarg($history));

    expect($code)->toBe(0)
        ->and($written)->toHaveCount(2)
        ->and($written[0]['date'])->toBe('2026-01-01')
        ->and($data['history'])->toBe($written)
        ->and($html)->toContain('<polyline class="line rust"')
        ->toContain('id="badge-package"')
        ->and($badge)->toBeTrue()
        ->and($feed)->toBeTrue();
});

it('porters group by repo owner and count each port once', function () {
    $spatieRust = [...pageCrate('spatie-laravel-permission', '2026-12-01T00:00:00Z'), 'repository' => 'https://github.com/spatie/laravel-permission-rust', 'publisher' => 'freekmurze'];
    $spatieGo = pageModule('github.com/spatie/laravel-permission-go', 'https://github.com/Spatie/laravel-permission-go');
    $debugbar = [...pageCrate('laravel-debugbar', '2026-12-01T00:00:00Z'), 'repository' => 'https://github.com/barryvdh/rust-laravel-debugbar'];
    $community = [...pageCrate('laravel-sanctum', '2026-12-01T00:00:00Z'), 'repository' => '', 'publisher' => 'Energon7'];
    $rows = [
        row('spatie/laravel-permission', 'ported', $spatieRust, null, cell('ported', $spatieGo)),
        row('barryvdh/laravel-debugbar', 'ported', $debugbar),
        row('fruitcake/laravel-debugbar', 'ported', $debugbar),
        row('laravel/sanctum', 'community', $community),
        row('laravel/socialite', 'built-in', null, 'social-login'),
    ];

    expect(Page::porters($rows))->toBe([
        ['owner' => 'spatie', 'rust' => 1, 'go' => 1, 'total' => 2],
        ['owner' => 'barryvdh', 'rust' => 1, 'go' => 0, 'total' => 1],
        ['owner' => 'energon7', 'rust' => 1, 'go' => 0, 'total' => 1],
    ]);
});

it('wanted lists packages nobody covers', function () {
    $unlisted = row('z/unlisted', 'not-yet');
    $unlisted['package']['listed'] = false;
    $rows = [
        row('a/covered', 'ported', pageCrate('a-covered', '2026-12-01T00:00:00Z')),
        row('b/go-only', 'not-yet', null, null, cell('ported', pageModule('github.com/b/go-only-go', 'https://github.com/b/go-only-go'))),
        row('c/nobody', 'alternative'),
        $unlisted,
        row('d/nobody', 'announced', null, null, cell('not-yet')),
    ];

    expect(array_column(array_column(Page::wanted($rows), 'package'), 'name'))->toBe(['c/nobody', 'd/nobody']);
});

it('page lists porters and most wanted', function () use ($updated) {
    $html = (new Page)->render([row('c/nobody', 'not-yet')], ['rust' => [], 'go' => []], $updated);

    expect($html)->toContain('Most wanted')->toContain('Top porters')->toContain('c/nobody');
});

it('page lists new ports and links the feed', function () use ($updated) {
    $port = [...pageCrate('fresh-crate', '2026-12-01T20:00:00Z'), 'publisher' => 'Energon7'];

    $html = (new Page)->render([row('a/fresh', 'community', $port)], ['rust' => [], 'go' => []], $updated);

    expect($html)->toContain('<link rel="alternate" type="application/atom+xml"')
        ->toContain('New this week')
        ->toContain('fresh-crate');
});

it('page lists at most twelve new ports and sends the rest to the feed', function () use ($updated) {
    $rows = array_map(fn ($i) => row("a/p{$i}", 'ported', pageCrate("crate-{$i}", '2026-12-01T'.sprintf('%02d', $i).':00:00Z')), range(1, 15));

    $html = (new Page)->render($rows, ['rust' => [], 'go' => []], $updated);
    $recent = substr($html, strpos($html, 'class="recent"'), strpos($html, 'Most wanted') - strpos($html, 'class="recent"'));

    expect(substr_count($recent, '<li>'))->toBe(12)
        ->and($recent)->toContain('crate-15')->not->toContain('crate-3<')
        ->toContain('3 more in the <a href="feed.xml">Atom feed</a>')
        ->and($html)->toContain('in the 7 days before Dec 2');
});

it('status map lists both statuses per package', function () {
    expect(Page::statusMap([row('a/b', 'ported', null, null, cell('community'))]))->toBe(['a/b' => ['ported', 'community']]);
});

it('page embeds the status map safely', function () use ($updated) {
    $html = (new Page)->render([row('a/</script><b>', 'ported')], ['rust' => [], 'go' => []], $updated);

    expect($html)->toContain('<script type="application/json" id="status-map">')
        ->toContain('id="composer"')
        ->not->toContain('a/</script><b>');
});
