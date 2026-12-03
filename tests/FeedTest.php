<?php

use App\Feed;

function feedPort(string $name, string $createdAt, string $publisher = 'someone', string $repository = ''): array
{
    return [
        'name' => $name, 'version' => '', 'created_at' => $createdAt, 'description' => '',
        'repository' => $repository ?: "https://github.com/{$publisher}/{$name}", 'publisher' => $publisher, 'downloads' => 0,
    ];
}

function feedRow(string $package, string $language, string $status, ?array $item): array
{
    $none = ['status' => 'not-yet', 'item' => null, 'docs' => null, 'note' => null, 'similar' => []];

    return [
        'package' => ['name' => $package, 'description' => '', 'downloads' => 1, 'repository' => ''],
        'rust' => $none,
        'go' => $none,
        $language => ['status' => $status, 'item' => $item, 'docs' => null, 'note' => null, 'similar' => []],
    ];
}

$now = new DateTimeImmutable('2026-12-04 12:00:00', new DateTimeZone('UTC'));

it('recent keeps ports from the window', function () use ($now) {
    $shared = feedPort('laravel-debugbar', '2026-12-03T10:00:00.000+00:00');
    $rows = [
        feedRow('a/new', 'rust', 'ported', $shared),
        feedRow('b/old', 'rust', 'ported', feedPort('b-old', '2026-11-20T10:00:00Z')),
        feedRow('c/go', 'go', 'community', feedPort('github.com/orhan17/c-go', '2026-12-04T08:00:00Z', 'orhan17')),
        feedRow('d/dup', 'rust', 'ported', $shared),
        feedRow('e/lookup', 'go', 'ported', feedPort('github.com/spatie/e-go', '')),
        feedRow('f/not', 'rust', 'alternative', feedPort('f-alt', '2026-12-04T09:00:00Z')),
    ];

    $recent = Feed::recent($rows, $now, 7);

    expect(array_column($recent, 'package'))->toBe(['c/go', 'a/new'])
        ->and($recent[0])->toMatchArray(['language' => 'go', 'status' => 'community'])
        ->and($recent[0]['date']->format('Y-m-d'))->toBe('2026-12-04');
});

it('atom escapes and lists entries', function () use ($now) {
    $entries = Feed::recent([feedRow('a/<b>', 'rust', 'ported', feedPort('a-b', '2026-12-03T10:00:00Z', 'x&y'))], $now, 7);

    $xml = Feed::atom($entries, $now);

    expect($xml)->toContain('<feed xmlns="http://www.w3.org/2005/Atom">')
        ->toContain('a/&lt;b&gt;')
        ->toContain('<name>x&amp;y</name>')
        ->and(substr_count($xml, '<entry>'))->toBe(1)
        ->and(simplexml_load_string($xml))->not->toBeFalse();
});

it('atom drops control characters that would break the xml', function () use ($now) {
    $port = [...feedPort('a-b', '2026-12-03T10:00:00Z'), 'description' => "bell\x07 and\x1b escape"];

    $xml = Feed::atom(Feed::recent([feedRow('a/b', 'rust', 'ported', $port)], $now, 7), $now);

    expect(simplexml_load_string($xml))->not->toBeFalse()
        ->and($xml)->toContain('bell and escape');
});
