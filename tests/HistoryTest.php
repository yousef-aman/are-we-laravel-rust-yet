<?php

use App\History;
use App\Http;

function fakeHistory(Closure $json): Http
{
    return new class($json) extends Http
    {
        public function __construct(private Closure $respond) {}

        public function json(string $url): array
        {
            return ($this->respond)($url);
        }
    };
}

it('a 404 starts a new history when the site never had one', function () {
    $http = fakeHistory(fn (string $url) => str_ends_with($url, 'history.json') ? throw new RuntimeException('not found', 404) : ['rows' => []]);

    expect(History::fetch($http, 'https://example.com/'))->toBe([]);
});

it('a 404 falls back to the history in data.json', function () {
    $point = ['date' => '2026-12-04', 'rust' => 51, 'go' => 36];
    $http = fakeHistory(fn (string $url) => str_ends_with($url, 'history.json') ? throw new RuntimeException('not found', 404) : ['history' => [$point]]);

    expect(History::fetch($http, 'https://example.com/'))->toBe([$point]);
});

it('a 404 fails when the whole site is missing', function () {
    History::fetch(fakeHistory(fn () => throw new RuntimeException('site not found', 404)), 'https://example.com/');
})->throws(RuntimeException::class, 'site not found');

it('fetch rethrows other errors', function () {
    History::fetch(fakeHistory(fn () => throw new RuntimeException('boom', 503)), 'https://example.com/');
})->throws(RuntimeException::class, 'boom');

it('fetch rejects a history that is not a list of points', function () {
    History::fetch(fakeHistory(fn () => [['date' => '<b>', 'rust' => 1, 'go' => 2]]), 'https://example.com/');
})->throws(RuntimeException::class, 'history');

it('merge replaces the same day', function () {
    $history = History::merge([['date' => '2026-12-03', 'rust' => 50, 'go' => 30]], '2026-12-04', ['rust' => 50, 'go' => 36]);
    $history = History::merge($history, '2026-12-04', ['rust' => 51, 'go' => 37]);

    expect($history)->toBe([
        ['date' => '2026-12-03', 'rust' => 50, 'go' => 30],
        ['date' => '2026-12-04', 'rust' => 51, 'go' => 37],
    ]);
});

it('svg needs two points', function () {
    $one = [['date' => '2026-12-04', 'rust' => 50, 'go' => 36]];
    $two = [['date' => '2026-12-03', 'rust' => 50, 'go' => 30], ...$one];

    expect(History::svg($one))->toBe('')
        ->and(History::svg($two))->toContain('<svg')
        ->toContain('<polyline class="line rust"')
        ->toContain('<polyline class="line go"')
        ->toContain('Dec 4');
});
