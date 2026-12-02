<?php

use App\Matcher;

function package(string $name, string $repository = ''): array
{
    return ['name' => $name, 'description' => '', 'downloads' => 1000, 'repository' => $repository];
}

function crate(string $name, string $repository = '', string $version = '0.1.0', string $description = '', string $createdAt = '2026-12-01T20:00:00Z'): array
{
    return [
        'name' => $name,
        'version' => $version,
        'created_at' => $createdAt,
        'description' => $description,
        'repository' => $repository,
        'publisher' => '',
        'downloads' => 0,
    ];
}

$noMappings = ['exclude' => [], 'packages' => []];

it('matches a port by crate name', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('spatie/laravel-permission', 'https://github.com/spatie/laravel-permission')],
        [crate('spatie-laravel-permission', 'https://github.com/spatie/laravel-permission-rust')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('ported')
        ->and($rows[0]['crate']['name'])->toBe('spatie-laravel-permission');
});

it('matches a port by repo owner and stem', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('pbmedia/laravel-ffmpeg', 'https://github.com/protonemedia/laravel-ffmpeg')],
        [crate('laravel-ffmpeg', 'https://github.com/protonemedia/laravel-rust-ffmpeg')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('ported')
        ->and($rows[0]['crate']['name'])->toBe('laravel-ffmpeg');
});

it('does not match a different owner with the same stem', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('akaunting/laravel-money', 'https://github.com/akaunting/laravel-money')],
        [crate('laravel-money', 'https://github.com/RanaMoizHaider/laravel-money')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('not-yet')
        ->and($rows[0]['crate'])->toBeNull();
});

it('not ready crates are announced', function () {
    $rows = (new Matcher)->match(
        [package('filament/filament', 'https://github.com/filamentphp/filament')],
        [crate('filament-rust', '', '0.1.0-alpha.1', 'Filament for Rust. Under development; not ready for use.')],
        ['exclude' => [], 'packages' => ['filament/filament' => ['crate' => 'filament-rust']]],
    );

    expect($rows[0]['status'])->toBe('announced')
        ->and($rows[0]['crate']['name'])->toBe('filament-rust');
});

it('mapping sets built in', function () {
    $rows = (new Matcher)->match(
        [package('laravel/socialite', 'https://github.com/laravel/socialite')],
        [],
        ['exclude' => [], 'packages' => ['laravel/socialite' => ['status' => 'built-in', 'docs' => 'social-login']]],
    );

    expect($rows[0]['status'])->toBe('built-in')
        ->and($rows[0]['docs'])->toBe('social-login');
});

it('picks one crate per package', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('spatie/flare-client-php', 'https://github.com/spatie/flare-client-php')],
        [
            crate('flareapp', 'https://github.com/spatie/flare-client-rust', '0.3.1', '', '2026-12-01T21:28:00Z'),
            crate('flareapp-laravel', 'https://github.com/spatie/flare-client-rust', '0.3.1', '', '2026-12-01T21:28:00Z'),
        ],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('ported')
        ->and($rows[0]['crate']['name'])->toBe('flareapp-laravel');
});

it('excluded packages are dropped', function () {
    $rows = (new Matcher)->match(
        [package('laravel/framework'), package('laravel/horizon')],
        [],
        ['exclude' => ['laravel/framework'], 'packages' => []],
    );

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['package']['name'])->toBe('laravel/horizon')
        ->and($rows[0]['status'])->toBe('not-yet');
});

it('guesses php package names from crates', function () {
    $names = (new Matcher)->candidates([
        crate('spatie-laravel-backup', 'https://github.com/spatie/laravel-backup-rust'),
        crate('laravel-ffmpeg', 'https://github.com/protonemedia/laravel-rust-ffmpeg'),
        crate('laravel-money', 'https://github.com/RanaMoizHaider/laravel-money'),
        crate('filament-rust'),
    ]);

    expect($names)->toContain('spatie/laravel-backup')
        ->toContain('protonemedia/laravel-ffmpeg')
        ->not->toContain('laravel/money')
        ->not->toContain('filament/rust');
});

it('mapping passes similar crates through', function () {
    $rows = (new Matcher)->match(
        [package('laravel/telescope')],
        [crate('laravel-rust-studio', 'https://github.com/n7olkachev/laravel-rust-studio')],
        ['exclude' => [], 'packages' => ['laravel/telescope' => ['similar' => ['laravel-rust-studio']]]],
    );

    expect($rows[0]['status'])->toBe('not-yet')
        ->and($rows[0]['similar'][0]['name'])->toBe('laravel-rust-studio');
});

it('same name from another owner is not a port', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('laravel/horizon', 'https://github.com/laravel/horizon')],
        [crate('laravel-horizon', 'https://github.com/randomdev/laravel-horizon-rs')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('not-yet');
});

it('not ready description alone means announced', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('acme/laravel-thing', 'https://github.com/acme/laravel-thing')],
        [crate('acme-laravel-thing', 'https://github.com/acme/laravel-thing-rust', '0.1.0', 'Under development; not ready for use.')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('announced');
});

it('strips stacked suffixes from repo names', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('lettermint/lettermint-laravel', 'https://github.com/lettermint/lettermint-laravel')],
        [crate('lettermint-laravel', 'https://github.com/lettermint/lettermint-laravel-rust')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('ported');
});

it('a note-only mapping still auto-matches', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('livewire/livewire', 'https://github.com/livewire/livewire')],
        [crate('livewire-livewire', 'https://github.com/livewire/livewire-rust')],
        ['exclude' => [], 'packages' => ['livewire/livewire' => ['note' => 'No Rust version yet.']]],
    );

    expect($rows[0]['status'])->toBe('ported');
});
