<?php

use App\Badge;

function badgeRow(string $name, string $rust, string $go): array
{
    $cell = fn (string $status) => ['status' => $status, 'item' => null, 'docs' => null, 'note' => null, 'similar' => []];

    return ['package' => ['name' => $name, 'description' => '', 'downloads' => 1, 'repository' => ''], 'rust' => $cell($rust), 'go' => $cell($go)];
}

it('badge shows both statuses', function () {
    $svg = Badge::svg(badgeRow('spatie/laravel-permission', 'ported', 'not-yet'));

    expect($svg)->toContain('Rust: ported')
        ->toContain('Go: not yet')
        ->and(simplexml_load_string($svg))->not->toBeFalse();
});

it('badge escapes text', function () {
    $svg = Badge::svg(badgeRow('a/<b>&c', 'community', 'built-in'));

    expect($svg)->not->toContain('<b>&c')
        ->toContain('a/&lt;b&gt;&amp;c')
        ->and(simplexml_load_string($svg))->not->toBeFalse();
});

it('badge paths only accept composer names', function () {
    expect(Badge::path('spatie/laravel-permission'))->toBe('badges/spatie/laravel-permission.svg')
        ->and(Badge::path('../../etc/passwd'))->toBeNull()
        ->and(Badge::path('a/<b>'))->toBeNull();
});
