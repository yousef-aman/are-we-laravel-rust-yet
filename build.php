<?php

require __DIR__.'/vendor/autoload.php';

use App\Crates;
use App\Http;
use App\Matcher;
use App\Packagist;
use App\Page;

$options = getopt('', ['from:', 'out:']);
$out = $options['out'] ?? __DIR__.'/dist';
$mappings = json_decode(file_get_contents(__DIR__.'/mappings.json'), true, flags: JSON_THROW_ON_ERROR);
$matcher = new Matcher;

try {
    if (isset($options['from'])) {
        ['packages' => $packages, 'crates' => $crates] = json_decode(file_get_contents($options['from']), true, flags: JSON_THROW_ON_ERROR);
    } else {
        $http = new Http;

        $crates = Crates::dependents($http);
        $mapped = array_merge(...array_map(
            fn (array $mapping) => [$mapping['crate'] ?? null, ...($mapping['similar'] ?? [])],
            array_values($mappings['packages']),
        ));
        $missing = array_values(array_diff(array_filter($mapped), array_column($crates, 'name')));
        $crates = [...$crates, ...Crates::details($http, $missing)];

        $packages = Packagist::top($http, 300);
        $extra = array_diff([...$mappings['include'], ...$matcher->candidates($crates)], array_column($packages, 'name'));

        foreach (array_unique($extra) as $name) {
            if ($package = Packagist::package($http, $name)) {
                $packages[] = [...$package, 'listed' => in_array($name, $mappings['include'], true)];
            }
        }

        usort($packages, fn (array $a, array $b) => $b['downloads'] <=> $a['downloads']);
    }

    if (count($packages) < 50 || count($crates) < 10) {
        throw new RuntimeException('Not enough data: '.count($packages).' packages, '.count($crates).' crates');
    }

    $updated = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $rows = $matcher->match($packages, $crates, $mappings);
    $html = (new Page)->render($rows, $crates, $updated);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage().PHP_EOL);
    exit(1);
}

@mkdir($out, recursive: true);
file_put_contents("{$out}/index.html", $html);
file_put_contents("{$out}/data.json", json_encode(
    ['updated' => $updated->format(DATE_ATOM), 'packages' => $packages, 'crates' => $crates, 'rows' => $rows],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
));

foreach (glob(__DIR__.'/public/*') as $file) {
    copy($file, $out.'/'.basename($file));
}

$counts = array_count_values(array_column($rows, 'status'));
echo count($rows).' packages, '.count($crates).' crates, '.json_encode($counts).PHP_EOL;
