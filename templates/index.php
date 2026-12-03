<?php use App\Badge;
use App\Feed;
use App\History;
use App\Page; ?>
<!doctype html>
<html lang="en" data-language="rust">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script>document.documentElement.dataset.language = location.hash === '#go' ? 'go' : 'rust';</script>
    <title>Are we Laravel Rust yet?</title>
    <meta name="description" content="<?= $covered['rust'] ?> of the top 100 Laravel packages work with Laravel Rust, <?= $covered['go'] ?> with Laravel Go.">
    <meta property="og:title" content="Are we Laravel Rust or Go yet?">
    <meta property="og:description" content="<?= $covered['rust'] ?> of the top 100 Laravel packages work with Laravel Rust, <?= $covered['go'] ?> with Laravel Go.">
    <meta property="og:image" content="https://yousef-aman.github.io/are-we-laravel-rust-yet/og.png?v=2">
    <meta property="og:url" content="https://yousef-aman.github.io/are-we-laravel-rust-yet/">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="alternate" type="application/atom+xml" title="New Laravel Rust and Go ports" href="feed.xml">
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main>
    <header>
        <div class="switch" role="group" aria-label="Language">
            <?php foreach (Page::LANGUAGES as $language => $info): ?>
                <button type="button" data-switch="<?= $language ?>" aria-pressed="<?= $language === 'rust' ? 'true' : 'false' ?>"><?= $info['label'] ?></button>
            <?php endforeach ?>
        </div>
        <h1>Are we Laravel <?php foreach (Page::LANGUAGES as $language => $info): ?><span data-lang="<?= $language ?>"><?= $info['label'] ?></span><?php endforeach ?> yet?</h1>
        <?php foreach (Page::LANGUAGES as $language => $info): ?>
            <div data-lang="<?= $language ?>">
                <p class="answer"><?= $covered[$language] >= 90 ? 'Pretty much.' : 'Not yet.' ?></p>
                <p class="summary">
                    <strong><?= $covered[$language] ?> of the top 100</strong> Laravel packages have a <?= $info['label'] ?> version or are built into Laravel <?= $info['label'] ?>.
                    <?= count($sources[$language]) ?> <?= $info['found'] ?> <a href="<?= $info['dependency_url'] ?>"><?= $info['dependency'] ?></a> so far.
                </p>
            </div>
        <?php endforeach ?>
        <p class="updated">Updated <?= $updated->format('M j, Y H:i') ?> UTC</p>
    </header>

    <section class="coverage">
        <?php foreach (Page::LANGUAGES as $language => $info): ?>
            <?php $stat = $stats[$language]; ?>
            <div class="card col-<?= $language ?>">
                <h2>Laravel <?= $info['label'] ?></h2>
                <p><span class="percent"><?= $stat['percent'] ?>%</span></p>
                <p><?= $stat['covered'] ?> of <?= $stat['total'] ?> covered</p>
                <div class="bar" role="img" aria-label="<?= $stat['percent'] ?>% covered">
                    <?php foreach (Page::STATUSES as $status => $label): ?>
                        <?php if ($count = $stat['counts'][$status] ?? 0): ?>
                            <span class="seg <?= $status ?>" style="width:<?= Page::width($count, $stat['total']) ?>%" title="<?= $label ?>: <?= $count ?>"></span>
                        <?php endif ?>
                    <?php endforeach ?>
                </div>
            </div>
        <?php endforeach ?>
    </section>

    <table class="breakdown">
        <thead>
        <tr><th>Status</th><th>Meaning</th><?php foreach (Page::LANGUAGES as $info): ?><th class="num"><?= $info['label'] ?></th><?php endforeach ?></tr>
        </thead>
        <tbody>
        <?php foreach (Page::STATUSES as $status => $label): ?>
            <tr>
                <td><span class="status <?= $status ?>"><?= $label ?></span></td>
                <td><?= $e(Page::HELP[$status]) ?></td>
                <?php foreach (array_keys(Page::LANGUAGES) as $language): ?>
                    <td class="num"><?= $stats[$language]['counts'][$status] ?? 0 ?></td>
                <?php endforeach ?>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <p class="note">Counts are for the top 100 Laravel packages by downloads.</p>

    <section class="section" id="check">
        <h2>Check your app</h2>
        <p class="note">Paste your composer.json to see how much of it already works on Laravel Rust and Go. It never leaves your browser.</p>
        <textarea id="composer" rows="6" aria-label="composer.json" placeholder='{"require": {"laravel/framework": "^12.0", "spatie/laravel-permission": "^6.0"}}'></textarea>
        <p><button type="button" id="check-app">Check</button></p>
        <div id="check-result" class="check-result" hidden></div>
        <script type="application/json" id="status-map"><?= json_encode(Page::statusMap($rows), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    </section>

    <section class="progress">
        <h2>Progress</h2>
        <?php if ($chart = History::svg($history)): ?>
            <p class="note"><span class="key rust">Rust</span> <span class="key go">Go</span> Share of the top 100 covered, one point per day.</p>
            <?= $chart ?>
        <?php else: ?>
            <p class="note">Tracking since <?= $e((new DateTimeImmutable($history[0]['date'] ?? $updated->format('Y-m-d')))->format('M j, Y')) ?>. The chart appears after the next daily update.</p>
        <?php endif ?>
    </section>

    <div class="filters">
        <input id="search" type="search" placeholder="Search packages, crates or modules" aria-label="Search">
        <?php foreach (Page::LANGUAGES as $language => $info): ?>
            <div class="statuses" data-lang="<?= $language ?>">
                <button type="button" data-filter="" class="active">All <span><?= count($rows) ?></span></button>
                <?php foreach (Page::STATUSES as $status => $label): ?>
                    <button type="button" data-filter="<?= $status ?>"><?= $label ?> <span><?= $counts[$language][$status] ?? 0 ?></span></button>
                <?php endforeach ?>
            </div>
        <?php endforeach ?>
    </div>

    <div class="table">
        <table>
            <thead>
            <tr>
                <th class="rank">#</th><th>Laravel package</th><th class="downloads">Downloads</th>
                <?php foreach (Page::LANGUAGES as $language => $info): ?>
                    <th class="col-<?= $language ?>">Laravel <?= $info['label'] ?></th>
                <?php endforeach ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $i => $row): ?>
                <?php
                $names = [$row['package']['name']];
                foreach (array_keys(Page::LANGUAGES) as $language) {
                    $names = [...$names, $row[$language]['item']['name'] ?? '', ...array_column($row[$language]['similar'], 'name')];
                }
                ?>
                <tr data-rust="<?= $row['rust']['status'] ?>" data-go="<?= $row['go']['status'] ?>" data-search="<?= $e(strtolower(implode(' ', $names))) ?>">
                    <td class="rank"><?= $i + 1 ?></td>
                    <td>
                        <a href="https://packagist.org/packages/<?= $e($row['package']['name']) ?>"><?= $e($row['package']['name']) ?></a>
                    </td>
                    <td class="downloads"><?= Page::short($row['package']['downloads']) ?></td>
                    <?php foreach (Page::LANGUAGES as $language => $info): ?>
                        <?php $cell = $row[$language]; $item = $cell['item']; ?>
                        <td class="col-<?= $language ?>">
                            <span class="status <?= $cell['status'] ?>"><?= Page::STATUSES[$cell['status']] ?></span>
                            <?php if ($item): ?>
                                <a href="<?= $e(Page::link($language, $item)) ?>"><?= $e(Page::name($item)) ?></a>
                                <?php if ($item['version']): ?>
                                    <span class="version"><?= $e($item['version']) ?></span>
                                <?php endif ?>
                                <?php if ($cell['status'] === 'community' && $item['publisher']): ?>
                                    <span class="by">by <?= $e($item['publisher']) ?></span>
                                <?php endif ?>
                            <?php elseif ($cell['docs']): ?>
                                <a href="<?= $info['docs'].$e($cell['docs']) ?>">docs/<?= $e($cell['docs']) ?></a>
                            <?php endif ?>
                            <?php if ($cell['note']): ?>
                                <div class="note"><?= $e($cell['note']) ?></div>
                            <?php endif ?>
                            <?php if ($cell['similar']): ?>
                                <div class="note"><?= $cell['status'] === 'alternative' ? 'Alternatives' : 'Similar' ?>:
                                    <?php foreach ($cell['similar'] as $similar): ?>
                                        <a href="<?= $e(Page::link($language, $similar)) ?>"><?= $e(Page::name($similar)) ?></a>
                                    <?php endforeach ?>
                                </div>
                            <?php endif ?>
                        </td>
                    <?php endforeach ?>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>

    <section class="section">
        <h2>New this week</h2>
        <p class="note">Ports published in the 7 days before <?= $updated->format('M j') ?>. Follow them with the <a href="feed.xml">Atom feed</a>.</p>
        <?php if ($recent = Feed::recent($rows, $updated, 7)): ?>
            <ul class="recent">
                <?php foreach (array_slice($recent, 0, 12) as $entry): ?>
                    <li>
                        <span class="lang <?= $entry['language'] ?>"><?= Page::LANGUAGES[$entry['language']]['label'] ?></span>
                        <a href="<?= $e(Page::link($entry['language'], $entry['item'])) ?>"><?= $e(Page::name($entry['item'])) ?></a>
                        <span class="version">for <?= $e($entry['package']) ?></span>
                        <?php if ($entry['item']['publisher']): ?><span class="by">by <?= $e($entry['item']['publisher']) ?></span><?php endif ?>
                        <time><?= $entry['date']->format('M j') ?></time>
                    </li>
                <?php endforeach ?>
            </ul>
            <?php if (count($recent) > 12): ?>
                <p class="note"><?= count($recent) - 12 ?> more in the <a href="feed.xml">Atom feed</a>.</p>
            <?php endif ?>
        <?php else: ?>
            <p>No new ports in those 7 days.</p>
        <?php endif ?>
    </section>

    <section class="section">
        <h2>Most wanted</h2>
        <p class="note">The most downloaded Laravel packages with no Rust or Go version yet. Up for grabs.</p>
        <ol class="ranked">
            <?php foreach (Page::wanted($rows) as $row): ?>
                <li>
                    <a href="https://packagist.org/packages/<?= $e($row['package']['name']) ?>"><?= $e($row['package']['name']) ?></a>
                    <span class="version"><?= Page::short($row['package']['downloads']) ?> downloads</span>
                </li>
            <?php endforeach ?>
        </ol>
    </section>

    <section class="section">
        <h2>Top porters</h2>
        <p class="note">GitHub accounts behind the most Rust and Go ports of these packages, including community ports.</p>
        <ol class="ranked">
            <?php foreach (Page::porters($rows) as $porter): ?>
                <li>
                    <a href="https://github.com/<?= $e($porter['owner']) ?>"><?= $e($porter['owner']) ?></a>
                    <span class="version"><?= $porter['total'] ?> ports (Rust <?= $porter['rust'] ?>, Go <?= $porter['go'] ?>)</span>
                </li>
            <?php endforeach ?>
        </ol>
    </section>

    <?php foreach (Page::LANGUAGES as $language => $info): ?>
        <section class="latest" data-lang="<?= $language ?>">
            <h2><?= $info['latest'] ?></h2>
            <p><?= $info['latest_text'] ?></p>
            <ul>
                <?php foreach ($sources[$language] as $item): ?>
                    <li>
                        <a href="<?= $e(Page::link($language, $item)) ?>"><?= $e(Page::name($item)) ?></a>
                        <?php if ($item['version']): ?>
                            <span class="version"><?= $e($item['version']) ?></span>
                        <?php endif ?>
                        <?php if ($item['publisher']): ?>
                            <span class="by">by <?= $e($item['publisher']) ?></span>
                        <?php endif ?>
                        <time><?= $e(substr($item['created_at'], 0, 10)) ?></time>
                        <?php if ($item['description']): ?>
                            <div class="note"><?= $e($item['description']) ?></div>
                        <?php endif ?>
                    </li>
                <?php endforeach ?>
            </ul>
        </section>
    <?php endforeach ?>

    <section class="section">
        <h2>Badge for your README</h2>
        <p class="note">Maintain one of these packages? Show where it stands. The badge updates with the site.</p>
        <label for="badge-package">Package</label>
        <select id="badge-package">
            <?php foreach ($rows as $row): ?>
                <?php if (Badge::path($row['package']['name'])): ?>
                    <option value="<?= $e($row['package']['name']) ?>"><?= $e($row['package']['name']) ?></option>
                <?php endif ?>
            <?php endforeach ?>
        </select>
        <p><img id="badge-preview" src="" alt="" hidden></p>
        <pre class="snippet"><code id="badge-code">[![Laravel Rust and Go](https://yousef-aman.github.io/are-we-laravel-rust-yet/badges/vendor/package.svg)](https://yousef-aman.github.io/are-we-laravel-rust-yet/)</code></pre>
    </section>

    <footer>
        <p>Community project, not affiliated with Laravel. Data from Packagist, crates.io and GitHub, refreshed every 6 hours.</p>
        <p>Missing or wrong? Edit <a href="https://github.com/yousef-aman/are-we-laravel-rust-yet/blob/main/mappings.json">mappings.json</a> and open a PR.</p>
        <p>Made by <a href="https://x.com/YousefAmanDev">@YousefAmanDev</a> · <a href="https://github.com/yousef-aman/are-we-laravel-rust-yet">Source</a> · <a href="data.json">data.json</a></p>
    </footer>
</main>
<script src="app.js"></script>
</body>
</html>
