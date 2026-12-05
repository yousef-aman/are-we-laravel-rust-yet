# Are we Laravel Rust yet? (and Go)

Which popular Laravel packages have a [Laravel Rust](https://laravel.com/rust) or [Laravel Go](https://laravel.com/go) version yet?

**https://yousef-aman.github.io/are-we-laravel-rust-yet/** (add `#go` to open the Go view)

The page lists the 300 most downloaded Laravel packages on Packagist (tagged `laravel`, or depending on `illuminate/support`, `illuminate/contracts` or `laravel/framework`) next to:

- every crate on crates.io that depends on `laravel-rust`, plus crates named `vendor-package` by the same author (some ports, like `spatie-image`, don't depend on the framework)
- every Go module on GitHub whose `go.mod` requires `go.laravel.com` (found through GitHub search for "laravel go")

It rebuilds every 6 hours. The headline counts Laravel packages only; general PHP libraries such as `spatie/image` are listed in the table but not counted.

## Statuses

- **Ported**: by the package's own author, or the service's official SDK.
- **Community**: someone else ported it. Found automatically when its description says "port of" or "ported from" the package, or when a Go module's README intro says so with a link to the package's repository (for example "after [Laravel Excel](https://github.com/SpartnerNL/Laravel-Excel)"). Otherwise set by hand in mappings.json after its README names the package it ports (for example "Laravel Rust counterpart of `mollie/laravel-mollie`").
- **Built in**: the framework has it out of the box, with a link to the docs.
- **Announced**: a version exists but isn't ready yet.
- **Alternative**: a different Laravel Rust or Go package that does the same job. Not counted in the headline.
- **Not yet**: nothing so far.

## What else is on the page

- **Coverage cards and a status table** for the top 100, per language.
- **Progress over time.** Each build adds today's point to [history.json](https://yousef-aman.github.io/are-we-laravel-rust-yet/history.json). data.json keeps a copy, so a missing history.json never resets the chart.
- **Check your app.** Paste a composer.json to see how much of it already works on Laravel Rust and Go. It runs in the browser.
- **New this week**, also as an [Atom feed](https://yousef-aman.github.io/are-we-laravel-rust-yet/feed.xml).
- **Most wanted**: popular packages nobody has ported yet.
- **Top porters**: the GitHub accounts behind the most ports.

## Badge for your package

Every package in the list has a badge that updates with the site:

```markdown
[![Laravel Rust and Go](https://yousef-aman.github.io/are-we-laravel-rust-yet/badges/vendor/package.svg)](https://yousef-aman.github.io/are-we-laravel-rust-yet/)
```

## Fixing a row

Matches are automatic when the crate is named `vendor-package`, or when the crate or module lives in a repo from the same GitHub owner with the same name (`-rust`, `-go`, `laravel-rust-`, `laravel-go-`, `go-` and `rust-` are ignored). Everything else is in [mappings.json](mappings.json), with one section per language:

```json
"rust": {
    "laravel/socialite": { "status": "built-in", "docs": "social-login" },
    "laravel/telescope": { "similar": ["laravel-rust-studio"] },
    "laravel/cashier": { "port": "laravel-cashier", "status": "community" }
},
"go": {
    "laravel/socialite": { "status": "built-in", "docs": "social-login" }
}
```

A Go module the search misses (say, its `go.mod` sits in a subfolder) can be added by path under `go-modules`.

Open a PR with the change. To build locally:

```bash
composer install
php build.php
php -S 127.0.0.1:8090 -t dist
```

Community project, not affiliated with Laravel.
