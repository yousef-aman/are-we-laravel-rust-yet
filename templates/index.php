<?php use App\Page; ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Are we Laravel Rust yet?</title>
    <meta name="description" content="<?= $covered ?> of the top 100 Laravel packages have a Laravel Rust version or are built in.">
    <meta property="og:title" content="Are we Laravel Rust yet?">
    <meta property="og:description" content="<?= $covered ?> of the top 100 Laravel packages have a Laravel Rust version or are built in.">
    <meta property="og:image" content="https://yousef-aman.github.io/are-we-laravel-rust-yet/og.png">
    <meta property="og:url" content="https://yousef-aman.github.io/are-we-laravel-rust-yet/">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main>
    <header>
        <h1>Are we Laravel Rust yet?</h1>
        <p class="answer"><?= $covered >= 90 ? 'Pretty much.' : 'Not yet.' ?></p>
        <p class="summary">
            <strong><?= $covered ?> of the top 100</strong> Laravel packages have a Rust version or are built into Laravel Rust.
            <?= count($crates) ?> crates depend on <a href="https://crates.io/crates/laravel-rust">laravel-rust</a> so far.
        </p>
        <p class="updated">Updated <?= $updated->format('M j, Y H:i') ?> UTC</p>
    </header>

    <div class="filters">
        <input id="search" type="search" placeholder="Search packages or crates" aria-label="Search">
        <div class="statuses">
            <button type="button" data-filter="" class="active">All <span><?= count($rows) ?></span></button>
            <?php foreach (Page::STATUSES as $status => $label): ?>
                <button type="button" data-filter="<?= $status ?>"><?= $label ?> <span><?= $counts[$status] ?? 0 ?></span></button>
            <?php endforeach ?>
        </div>
    </div>

    <div class="table">
        <table>
            <thead>
            <tr><th class="rank">#</th><th>Laravel package</th><th class="downloads">Downloads</th><th>Status</th><th>Laravel Rust</th></tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $i => $row): ?>
                <?php $crate = $row['crate']; ?>
                <tr data-status="<?= $row['status'] ?>" data-search="<?= $e(strtolower($row['package']['name'].' '.($crate['name'] ?? '').' '.implode(' ', array_column($row['similar'], 'name')))) ?>">
                    <td class="rank"><?= $i + 1 ?></td>
                    <td>
                        <a href="https://packagist.org/packages/<?= $e($row['package']['name']) ?>"><?= $e($row['package']['name']) ?></a>
                    </td>
                    <td class="downloads"><?= Page::short($row['package']['downloads']) ?></td>
                    <td><span class="status <?= $row['status'] ?>"><?= Page::STATUSES[$row['status']] ?></span></td>
                    <td>
                        <?php if ($crate): ?>
                            <a href="https://crates.io/crates/<?= $e($crate['name']) ?>"><?= $e($crate['name']) ?></a>
                            <span class="version"><?= $e($crate['version']) ?></span>
                        <?php elseif ($row['docs']): ?>
                            <a href="https://laravel.com/rust/docs/<?= $e($row['docs']) ?>">docs/<?= $e($row['docs']) ?></a>
                        <?php endif ?>
                        <?php if ($row['note']): ?>
                            <div class="note"><?= $e($row['note']) ?></div>
                        <?php endif ?>
                        <?php if ($row['similar']): ?>
                            <div class="note">Similar:
                                <?php foreach ($row['similar'] as $similar): ?>
                                    <a href="https://crates.io/crates/<?= $e($similar['name']) ?>"><?= $e($similar['name']) ?></a>
                                <?php endforeach ?>
                            </div>
                        <?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>

    <section class="latest">
        <h2>Latest crates</h2>
        <p>Everything on crates.io that depends on laravel-rust, newest first.</p>
        <ul>
            <?php foreach ($crates as $crate): ?>
                <li>
                    <a href="https://crates.io/crates/<?= $e($crate['name']) ?>"><?= $e($crate['name']) ?></a>
                    <span class="version"><?= $e($crate['version']) ?></span>
                    <?php if ($crate['publisher']): ?>
                        <span class="by">by <?= $e($crate['publisher']) ?></span>
                    <?php endif ?>
                    <time><?= $e(substr($crate['created_at'], 0, 10)) ?></time>
                    <?php if ($crate['description']): ?>
                        <div class="note"><?= $e($crate['description']) ?></div>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ul>
    </section>

    <footer>
        <p>Community project, not affiliated with Laravel. Data from Packagist and crates.io, refreshed every 6 hours.</p>
        <p>Missing or wrong? Edit <a href="https://github.com/yousef-aman/are-we-laravel-rust-yet/blob/main/mappings.json">mappings.json</a> and open a PR.</p>
        <p>Made by <a href="https://x.com/YousefAmanDev">@YousefAmanDev</a> · <a href="https://github.com/yousef-aman/are-we-laravel-rust-yet">Source</a> · <a href="data.json">data.json</a></p>
    </footer>
</main>
<script src="app.js"></script>
</body>
</html>
