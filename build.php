<?php

require __DIR__.'/vendor/autoload.php';

use App\Badge;
use App\Crates;
use App\Feed;
use App\GoModules;
use App\History;
use App\Http;
use App\Matcher;
use App\Packagist;
use App\Page;

$options = getopt('', ['from:', 'out:', 'history:']);
$out = $options['out'] ?? __DIR__.'/dist';
$mappings = json_decode(file_get_contents(__DIR__.'/mappings.json'), true, flags: JSON_THROW_ON_ERROR);
$matcher = new Matcher;

try {
    if (isset($options['from'])) {
        $data = json_decode(file_get_contents($options['from']), true, flags: JSON_THROW_ON_ERROR);
        ['packages' => $packages, 'crates' => $crates] = $data;
        $modules = $data['modules'] ?? [];
        $lookups = ['rust' => $data['lookups']['rust'] ?? [], 'go' => $data['lookups']['go'] ?? []];
        $history = isset($options['history']) ? json_decode(file_get_contents($options['history']), true, flags: JSON_THROW_ON_ERROR) : [];
    } else {
        $http = new Http(getenv('GITHUB_TOKEN') ?: null);
        $history = History::fetch($http, History::SITE);
        $mapped = fn (string $language) => array_filter(array_merge(...array_map(
            fn (array $mapping) => [$mapping['port'] ?? null, ...($mapping['similar'] ?? [])],
            array_values($mappings[$language]),
        )));

        // crates and modules named only in mappings (official SDKs, alternatives) feed the matcher, not the latest lists
        $lookups = ['rust' => [], 'go' => []];

        $crates = Crates::dependents($http);
        $lookups['rust'] = Crates::details($http, array_values(array_diff($mapped('rust'), array_column($crates, 'name'))));

        $modules = GoModules::search($http);

        foreach (array_diff($mappings['go-modules'], array_column($modules, 'name')) as $name) {
            if ($module = GoModules::repo($http, $name)) {
                $modules[] = $module;
            }
        }

        foreach (array_unique(array_diff($mapped('go'), array_column($modules, 'name'))) as $name) {
            if ($module = GoModules::repo($http, $name)) {
                $lookups['go'][] = $module;
            }
        }

        $packages = Packagist::top($http, 300);
        // general PHP libraries (spatie/image) are shown but kept out of the headline, like the candidates
        $extra = array_diff([...$mappings['include'], ...$mappings['also-show'], ...$matcher->candidates([...$crates, ...$modules])], array_column($packages, 'name'));

        foreach (array_unique($extra) as $name) {
            if ($package = Packagist::package($http, $name)) {
                $packages[] = [...$package, 'listed' => in_array($name, $mappings['include'], true)];
            }
        }

        usort($packages, fn (array $a, array $b) => $b['downloads'] <=> $a['downloads']);

        // same-author ports that skip laravel-rust (spatie-image) only feed the matcher, too
        $known = [...array_column($crates, 'name'), ...array_column($lookups['rust'], 'name')];
        $lookups['rust'] = [...$lookups['rust'], ...Crates::details($http, array_values(array_diff(Crates::names($packages), $known)))];

        // only authors who already ship Laravel Go modules are worth checking for general Go ports
        $owners = array_values(array_unique(array_map('strtolower', array_filter(array_column($modules, 'publisher')))));
        $known = [...array_column($modules, 'name'), ...array_column($lookups['go'], 'name')];
        $lookups['go'] = [...$lookups['go'], ...GoModules::lookups($http, $packages, $owners, $known)];
    }

    $lookups = array_map(fn (array $items) => array_map(fn (array $item) => [...$item, 'lookup' => true], $items), $lookups);

    if (count($packages) < 50 || count($crates) < 10 || count($modules) < 3) {
        throw new RuntimeException('Not enough data: '.count($packages).' packages, '.count($crates).' crates, '.count($modules).' modules');
    }

    $updated = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $sources = ['rust' => $crates, 'go' => $modules];
    $rows = $matcher->compare($packages, ['rust' => [...$crates, ...$lookups['rust']], 'go' => [...$modules, ...$lookups['go']]], $mappings);
    $stats = Page::stats($rows);
    $history = History::merge($history, $updated->format('Y-m-d'), ['rust' => $stats['rust']['percent'], 'go' => $stats['go']['percent']]);
    $html = (new Page)->render($rows, $sources, $updated, $history);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage().PHP_EOL);
    exit(1);
}

@mkdir($out, recursive: true);
file_put_contents("{$out}/index.html", $html);
file_put_contents("{$out}/history.json", json_encode($history, JSON_PRETTY_PRINT));
file_put_contents("{$out}/feed.xml", Feed::atom(Feed::recent($rows, $updated, 30), $updated));

foreach ($rows as $row) {
    if ($path = Badge::path($row['package']['name'])) {
        @mkdir(dirname("{$out}/{$path}"), recursive: true);
        file_put_contents("{$out}/{$path}", Badge::svg($row));
    }
}
file_put_contents("{$out}/data.json", json_encode(
    ['updated' => $updated->format(DATE_ATOM), 'packages' => $packages, 'crates' => $crates, 'modules' => $modules, 'lookups' => $lookups, 'history' => $history, 'rows' => $rows],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
));

foreach (glob(__DIR__.'/public/*') as $file) {
    copy($file, $out.'/'.basename($file));
}

echo count($rows).' packages, '.count($crates).' crates, '.count($modules).' modules'.PHP_EOL;

foreach (array_keys($sources) as $language) {
    echo $language.': '.json_encode(array_count_values(array_column(array_column($rows, $language), 'status'))).PHP_EOL;
}
