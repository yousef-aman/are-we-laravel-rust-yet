# Are we Laravel Rust yet?

Which popular Laravel packages have a [Laravel Rust](https://laravel.com/rust) version yet?

**https://yousef-aman.github.io/are-we-laravel-rust-yet/**

The page lists the most downloaded Laravel packages on Packagist and every crate that depends on `laravel-rust` on crates.io. It rebuilds every 6 hours.

## Statuses

- **Ported**: a crate from the same author (or a mapping below) ports the package.
- **Built in**: Laravel Rust has it out of the box, with a link to the docs.
- **Announced**: a Rust version exists on crates.io but isn't ready yet.
- **Not yet**: nothing so far. Some rows link to a similar community crate.

## Fixing a row

Matches are automatic when the crate is named `vendor-package` or lives in a repo from the same GitHub owner. Everything else is in [mappings.json](mappings.json):

```json
"laravel/socialite": { "status": "built-in", "docs": "social-login" },
"laravel/telescope": { "similar": ["laravel-rust-studio"] }
```

Open a PR with the change. To build locally:

```bash
composer install
php build.php
php -S 127.0.0.1:8090 -t dist
```

Community project, not affiliated with Laravel.
