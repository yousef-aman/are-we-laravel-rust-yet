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
        ->and($rows[0]['item']['name'])->toBe('spatie-laravel-permission');
});

it('matches a port by repo owner and stem', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('pbmedia/laravel-ffmpeg', 'https://github.com/protonemedia/laravel-ffmpeg')],
        [crate('laravel-ffmpeg', 'https://github.com/protonemedia/laravel-rust-ffmpeg')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('ported')
        ->and($rows[0]['item']['name'])->toBe('laravel-ffmpeg');
});

it('does not match a different owner with the same stem', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('akaunting/laravel-money', 'https://github.com/akaunting/laravel-money')],
        [crate('laravel-money', 'https://github.com/RanaMoizHaider/laravel-money')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('not-yet')
        ->and($rows[0]['item'])->toBeNull();
});

it('not ready crates are announced', function () {
    $rows = (new Matcher)->match(
        [package('filament/filament', 'https://github.com/filamentphp/filament')],
        [crate('filament-rust', '', '0.1.0-alpha.1', 'Filament for Rust. Under development; not ready for use.')],
        ['exclude' => [], 'packages' => ['filament/filament' => ['port' => 'filament-rust']]],
    );

    expect($rows[0]['status'])->toBe('announced')
        ->and($rows[0]['item']['name'])->toBe('filament-rust');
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
        ->and($rows[0]['item']['name'])->toBe('flareapp-laravel');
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

    expect($rows[0]['status'])->toBe('alternative')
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

it('matches a go port by repo owner and stem', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('tightenco/ziggy', 'https://github.com/tighten/ziggy')],
        [crate('github.com/tighten/ziggy-go', 'https://github.com/tighten/ziggy-go')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('ported')
        ->and($rows[0]['item']['name'])->toBe('github.com/tighten/ziggy-go');
});

it('strips the laravel-go prefix', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('acme/laravel-thing', 'https://github.com/acme/laravel-thing')],
        [crate('github.com/acme/laravel-go-thing', 'https://github.com/acme/laravel-go-thing')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('ported');
});

it('compare puts rust and go side by side', function () {
    $rows = (new Matcher)->compare(
        [package('spatie/laravel-permission', 'https://github.com/spatie/laravel-permission'), package('laravel/framework')],
        ['rust' => [crate('spatie-laravel-permission', 'https://github.com/spatie/laravel-permission-rust')], 'go' => []],
        ['include' => [], 'exclude' => ['laravel/framework'], 'rust' => [], 'go' => ['spatie/laravel-permission' => ['note' => 'Not in Go yet.']]],
    );

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['package']['name'])->toBe('spatie/laravel-permission')
        ->and($rows[0]['rust']['status'])->toBe('ported')
        ->and($rows[0]['rust']['item']['name'])->toBe('spatie-laravel-permission')
        ->and($rows[0]['go']['status'])->toBe('not-yet')
        ->and($rows[0]['go']['note'])->toBe('Not in Go yet.')
        ->and($rows[0]['go'])->not->toHaveKey('package');
});

it('guesses php package names from go modules', function () {
    $names = (new Matcher)->candidates([
        crate('github.com/jeffersongoncalves/laravel-go-shopify', 'https://github.com/jeffersongoncalves/laravel-go-shopify'),
        crate('github.com/tighten/ziggy-go', 'https://github.com/tighten/ziggy-go'),
    ]);

    expect($names)->toContain('jeffersongoncalves/laravel-shopify')
        ->toContain('tighten/ziggy');
});

it('strips stacked prefixes like go-laravel', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('acme/laravel-thing', 'https://github.com/acme/laravel-thing')],
        [crate('github.com/acme/go-laravel-thing', 'https://github.com/acme/go-laravel-thing')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('ported');
});

it('community port by composer name', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('spatie/laravel-settings', 'https://github.com/spatie/laravel-settings')],
        [crate('laravel-settings', 'https://github.com/rivervo/laravel-settings', '0.1.0', 'Store strongly typed application settings in Laravel Rust: a port of spatie/laravel-settings.')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('community')
        ->and($rows[0]['item']['name'])->toBe('laravel-settings');
});

it('community port by readable name', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('laravel/sanctum', 'https://github.com/laravel/sanctum')],
        [crate('laravel-sanctum', 'https://github.com/rivervo/laravel-sanctum', '0.1.0', 'API tokens and SPA cookie authentication for Laravel Rust: a port of Laravel Sanctum.')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('community');
});

it('ported from counts like port of', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('calebporzio/sushi', 'https://github.com/calebporzio/sushi'), package('laravel/sanctum', 'https://github.com/laravel/sanctum')],
        [
            crate('laravel-sushi-rs', 'https://github.com/jfatr/laravel-sushi-rs', '0.1.0', 'Models whose rows come from an array, for laravel-rust; ported from calebporzio/sushi'),
            crate('rust-tokens', 'https://github.com/someone/rust-tokens', '0.1.0', 'API tokens for Laravel Rust, ported from Laravel Sanctum.'),
        ],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('community')
        ->and($rows[0]['item']['name'])->toBe('laravel-sushi-rs')
        ->and($rows[1]['status'])->toBe('community');
});

it('not ported from never matches', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('calebporzio/sushi', 'https://github.com/calebporzio/sushi')],
        [crate('array-models', 'https://github.com/someone/array-models', '0.1.0', 'Array backed models. Not ported from calebporzio/sushi, written from scratch.')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('not-yet');
});

it('a readme claim counts as a community port', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('maatwebsite/excel', 'https://github.com/SpartnerNL/Laravel-Excel.git'), package('laravel/telescope', 'https://github.com/laravel/telescope')],
        [[...crate('github.com/acme/laravel-go-excel', 'https://github.com/acme/laravel-go-excel'), 'claims' => ['spartnernl/laravel-excel']]],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('community')
        ->and($rows[0]['item']['name'])->toBe('github.com/acme/laravel-go-excel')
        ->and($rows[1]['status'])->toBe('not-yet');
});

it('a port of another package does not match', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('laravel/passport', 'https://github.com/laravel/passport'), package('spatie/laravel-health', 'https://github.com/spatie/laravel-health')],
        [
            crate('laravel-sanctum', 'https://github.com/rivervo/laravel-sanctum', '0.1.0', 'A port of Laravel Sanctum.'),
            crate('laravel-health', 'https://github.com/rivervo/laravel-health', '0.1.0', 'Health checks, a port of spatie/laravel-health-checks.'),
        ],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('not-yet')
        ->and($rows[1]['status'])->toBe('not-yet');
});

it('not a port of never matches', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('laravel/sanctum', 'https://github.com/laravel/sanctum')],
        [crate('rust-tokens', 'https://github.com/someone/rust-tokens', '0.1.0', 'Token auth. This is not a port of Laravel Sanctum.')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('not-yet');
});

it('same author beats community', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('spatie/laravel-permission', 'https://github.com/spatie/laravel-permission')],
        [
            crate('laravel-permission', 'https://github.com/rivervo/laravel-permission', '0.1.0', 'A port of spatie/laravel-permission.'),
            crate('spatie-laravel-permission', 'https://github.com/spatie/laravel-permission-rust'),
        ],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('ported')
        ->and($rows[0]['item']['name'])->toBe('spatie-laravel-permission');
});

it('most downloaded community port wins', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('laravel/horizon', 'https://github.com/laravel/horizon')],
        [
            [...crate('horizon-a', 'https://github.com/a/horizon-a', '0.1.0', 'A port of Laravel Horizon.'), 'downloads' => 3],
            [...crate('horizon-b', 'https://github.com/b/horizon-b', '0.1.0', "A port of Laravel Horizon's dashboard."), 'downloads' => 40],
        ],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('community')
        ->and($rows[0]['item']['name'])->toBe('horizon-b');
});

it('readable names only count for laravel packages', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('openai-php/laravel', 'https://github.com/openai-php/laravel'), package('spatie/laravel-passkeys', 'https://github.com/spatie/laravel-passkeys')],
        [crate('laravel-passkey', 'https://github.com/rivervo/laravel-passkey', '0.1.0', 'Passkeys for Laravel Rust: a port of Laravel Passkeys.')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('not-yet')
        ->and($rows[1]['status'])->toBe('not-yet');
});

it('a longer readable name does not match', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('laravel/cashier', 'https://github.com/laravel/cashier-stripe')],
        [crate('laravel-cashier-paddle', 'https://github.com/rivervo/laravel-cashier-paddle', '0.1.0', 'Paddle Billing for Laravel Rust: a port of Laravel Cashier Paddle.')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('not-yet');
});

it('composer name in brackets counts', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('maatwebsite/excel', 'https://github.com/SpartnerNL/Laravel-Excel')],
        [crate('laravel-excel', 'https://github.com/rivervo/laravel-excel', '0.1.0', 'Excel exports for Laravel Rust: a port of Laravel Excel (maatwebsite/excel).')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('community');
});

it('strips a rust- prefix', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('acme/laravel-thing', 'https://github.com/acme/laravel-thing')],
        [crate('laravel-thing', 'https://github.com/acme/rust-laravel-thing')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('ported');
});

it('similar items make an alternative', function () {
    $rows = (new Matcher)->match(
        [package('mongodb/laravel-mongodb', 'https://github.com/mongodb/laravel-mongodb'), package('laravel/horizon')],
        [crate('laravel-mongodb', 'https://github.com/lewislewin/laravel-mongodb')],
        ['exclude' => [], 'packages' => [
            'mongodb/laravel-mongodb' => ['similar' => ['laravel-mongodb']],
            'laravel/horizon' => ['similar' => ['missing-crate']],
        ]],
    );

    expect($rows[0]['status'])->toBe('alternative')
        ->and($rows[0]['similar'][0]['name'])->toBe('laravel-mongodb')
        ->and($rows[1]['status'])->toBe('not-yet');
});

it('the older community port wins a tie', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('laravel/mcp', 'https://github.com/laravel/mcp')],
        [
            crate('github.com/late/laravel-go-mcp', 'https://github.com/late/laravel-go-mcp', '', 'A port of laravel/mcp.', '2026-12-04T22:00:00Z'),
            crate('github.com/early/laravel-go-mcp', 'https://github.com/early/laravel-go-mcp', '', 'A port of laravel/mcp.', '2026-12-03T13:00:00Z'),
        ],
        $noMappings,
    );

    expect($rows[0]['item']['name'])->toBe('github.com/early/laravel-go-mcp');
});

it('lookup crates never become community ports', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('spatie/laravel-data', 'https://github.com/spatie/laravel-data')],
        [[...crate('spatie-laravel-data', 'https://github.com/squatter/data-rs', '0.1.0', 'A port of spatie/laravel-data.'), 'lookup' => true]],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('not-yet');
});

it('a live dependent beats a stale lookup crate', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('reynotech/laravel-approvals', 'https://github.com/reynotech/laravel-approvals')],
        [
            [...crate('reynotech-laravel-approvals', 'https://github.com/reynotech/laravel-approvals-rust'), 'lookup' => true],
            crate('laravel-approvals', 'https://github.com/reynotech/laravel-approvals-rust', '0.2.0'),
        ],
        $noMappings,
    );

    expect($rows[0]['item']['name'])->toBe('laravel-approvals');
});

it('a not ready community port is announced', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('laravel/horizon', 'https://github.com/laravel/horizon')],
        [crate('horizon-rs', 'https://github.com/someone/horizon-rs', '0.1.0', 'A port of laravel/horizon. Under development; not ready for use.')],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('announced');
});

it('port of inside other words does not count', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [
            package('laravel/sanctum', 'https://github.com/laravel/sanctum'),
            package('spatie/laravel-activitylog', 'https://github.com/spatie/laravel-activitylog'),
            package('laravel/scout', 'https://github.com/laravel/scout'),
            package('laravel/cashier', 'https://github.com/laravel/cashier-stripe'),
            package('laravel/passport', 'https://github.com/laravel/passport'),
            package('laravel/pulse', 'https://github.com/laravel/pulse'),
        ],
        [
            crate('a', 'https://github.com/x/a', '0.1.0', 'Rust support of laravel/sanctum tokens.'),
            crate('b', 'https://github.com/x/b', '0.1.0', 'Fast export of spatie/laravel-activitylog entries.'),
            crate('c', 'https://github.com/x/c', '0.1.0', 'Not a port of Laravel Scout Indexer.'),
            crate('d', 'https://github.com/x/d', '0.1.0', 'A port of Laravel Cashier (Paddle).'),
            crate('e', 'https://github.com/x/e', '0.1.0', "This isn't a port of laravel/passport."),
            crate('f', 'https://github.com/x/f', '0.1.0', 'Not a direct port of laravel/pulse.'),
            crate('g', 'https://github.com/x/g', '0.1.0', 'A port of Laravel Scout Indexer.'),
        ],
        $noMappings,
    );
    $curly = (new Matcher)->match(
        [package('laravel/sanctum', 'https://github.com/laravel/sanctum')],
        [crate('h', 'https://github.com/x/h', '0.1.0', 'This isn’t a port of laravel/sanctum.')],
        $noMappings,
    );

    expect(array_column($rows, 'status'))->toBe(['not-yet', 'not-yet', 'not-yet', 'not-yet', 'not-yet', 'not-yet'])
        ->and($curly[0]['status'])->toBe('not-yet');
});

it('a go lookup module counts for the same author', function () use ($noMappings) {
    $rows = (new Matcher)->match(
        [package('spatie/laravel-ray', 'https://github.com/spatie/laravel-ray')],
        [[...crate('github.com/spatie/ray-go', 'https://github.com/spatie/ray-go'), 'lookup' => true]],
        $noMappings,
    );

    expect($rows[0]['status'])->toBe('ported');
});

it('a pinned port only counts when its item exists', function () {
    $rows = (new Matcher)->match(
        [package('mollie/laravel-mollie'), package('silber/bouncer'), package('laravel/horizon')],
        [crate('laravel-mollie', 'https://github.com/ozkanozcan/laravel-mollie-rust'), crate('laravel-roles', 'https://github.com/someone/laravel-roles')],
        ['exclude' => [], 'packages' => [
            'mollie/laravel-mollie' => ['port' => 'laravel-mollie', 'status' => 'community'],
            'silber/bouncer' => ['port' => 'laravel-bouncer-typo', 'status' => 'community', 'similar' => ['laravel-roles']],
            'laravel/horizon' => ['port' => 'missing-crate'],
        ]],
    );

    expect($rows[0])->toMatchArray(['status' => 'community'])
        ->and($rows[0]['item']['name'])->toBe('laravel-mollie')
        ->and($rows[1]['status'])->toBe('alternative')
        ->and($rows[1]['item'])->toBeNull()
        ->and($rows[2]['status'])->toBe('not-yet');
});

it('a built in mapping needs no item', function () {
    $rows = (new Matcher)->match([package('laravel/pail')], [], ['exclude' => [], 'packages' => ['laravel/pail' => ['status' => 'built-in', 'docs' => 'logging']]]);

    expect($rows[0]['status'])->toBe('built-in');
});
