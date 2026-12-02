<?php

use App\Page;

function row(string $name, string $status, ?array $crate = null, ?string $docs = null): array
{
    return [
        'package' => ['name' => $name, 'description' => '', 'downloads' => 1000, 'repository' => ''],
        'status' => $status,
        'crate' => $crate,
        'docs' => $docs,
        'note' => null,
        'similar' => [],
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

    $html = (new Page)->render([row('a/b', 'ported', $evil)], [$evil], $updated);

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});

it('page shows the counts', function () use ($updated) {
    $rows = [
        row('spatie/laravel-permission', 'ported', pageCrate('spatie-laravel-permission', '2026-12-01T00:00:00Z')),
        row('laravel/socialite', 'built-in', null, 'social-login'),
        row('laravel/horizon', 'not-yet'),
    ];

    $html = (new Page)->render($rows, [], $updated);

    expect($html)->toContain('2 of the top 100')
        ->toContain('https://laravel.com/rust/docs/social-login');
});

it('page lists latest crates newest first', function () use ($updated) {
    $crates = [pageCrate('older-crate', '2026-12-01T10:00:00Z'), pageCrate('newer-crate', '2026-12-02T01:00:00Z')];

    $html = (new Page)->render([row('a/b', 'not-yet')], $crates, $updated);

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

    $html = (new Page)->render([$extra, $listed], [], $updated);

    expect($html)->toContain('1 of the top 100');
});
