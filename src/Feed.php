<?php

namespace App;

use DateTimeImmutable;
use Exception;

final class Feed
{
    private const SITE = 'https://yousef-aman.github.io/are-we-laravel-rust-yet/';

    public static function recent(array $rows, DateTimeImmutable $now, int $days): array
    {
        $since = $now->modify("-{$days} days");
        $entries = [];

        foreach ($rows as $row) {
            foreach (array_keys(Page::LANGUAGES) as $language) {
                $cell = $row[$language];
                $date = self::date($cell['item']['created_at'] ?? '');
                $key = $language.':'.($cell['item']['name'] ?? '');

                // lookups have no creation date, and one port covering two packages is listed once
                if ($date && $date >= $since && in_array($cell['status'], ['ported', 'community'], true) && ! isset($entries[$key])) {
                    $entries[$key] = ['package' => $row['package']['name'], 'language' => $language, 'status' => $cell['status'], 'item' => $cell['item'], 'date' => $date];
                }
            }
        }

        usort($entries, fn (array $a, array $b) => $b['date'] <=> $a['date']);

        return $entries;
    }

    public static function atom(array $entries, DateTimeImmutable $updated): string
    {
        // XML 1.0 has no place for control characters, and one of them would break the whole feed
        $x = fn (string $text) => htmlspecialchars(preg_replace('~[\x00-\x08\x0B\x0C\x0E-\x1F]~', '', $text), ENT_XML1 | ENT_QUOTES);
        $xml = '<?xml version="1.0" encoding="utf-8"?>'."\n".'<feed xmlns="http://www.w3.org/2005/Atom">'."\n"
            .'<title>Are we Laravel Rust yet? New ports</title>'."\n"
            .'<link href="'.self::SITE.'"/>'."\n"
            .'<link rel="self" href="'.self::SITE.'feed.xml"/>'."\n"
            .'<id>'.self::SITE.'feed.xml</id>'."\n"
            .'<updated>'.$updated->format(DATE_ATOM).'</updated>'."\n";

        foreach ($entries as $entry) {
            $label = Page::LANGUAGES[$entry['language']]['label'];
            $kind = $entry['status'] === 'community' ? 'Community port' : 'Port';

            $xml .= '<entry>'
                .'<title>'.$x("{$entry['package']}: {$label} {$kind} ".Page::name($entry['item'])).'</title>'
                .'<link href="'.$x(Page::link($entry['language'], $entry['item'])).'"/>'
                .'<id>'.$x('tag:yousef-aman.github.io,2026:'.$entry['language'].':'.$entry['item']['name']).'</id>'
                .'<updated>'.$entry['date']->format(DATE_ATOM).'</updated>'
                .'<author><name>'.$x($entry['item']['publisher'] ?: 'unknown').'</name></author>'
                .'<summary>'.$x(trim("{$kind} of {$entry['package']} for Laravel {$label}. {$entry['item']['description']}")).'</summary>'
                ."</entry>\n";
        }

        return $xml.'</feed>'."\n";
    }

    private static function date(string $value): ?DateTimeImmutable
    {
        try {
            return $value === '' ? null : new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }
}
