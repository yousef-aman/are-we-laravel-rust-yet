<?php

namespace App;

final class Badge
{
    private const COLORS = [
        'ported' => '#15803d',
        'community' => '#0f766e',
        'built-in' => '#1d4ed8',
        'announced' => '#a16207',
        'alternative' => '#7c3aed',
        'not-yet' => '#6b7280',
    ];

    public static function path(string $package): ?string
    {
        // the name becomes a file path, so only plain Composer names are allowed
        return preg_match('~^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$~', $package) === 1
            ? "badges/{$package}.svg"
            : null;
    }

    public static function svg(array $row): string
    {
        $x = fn (string $text) => htmlspecialchars($text, ENT_XML1 | ENT_QUOTES);
        $parts = [['Laravel', '#555']];

        foreach (Page::LANGUAGES as $language => $info) {
            $status = $row[$language]['status'];
            $parts[] = [$info['label'].': '.strtolower(Page::STATUSES[$status]), self::COLORS[$status]];
        }

        $title = $row['package']['name'].': '.implode(', ', array_column(array_slice($parts, 1), 0));
        $x0 = 0;
        $shapes = $texts = '';

        foreach ($parts as [$text, $color]) {
            $width = (int) ceil(strlen($text) * 6.4) + 12;
            $shapes .= "<rect x=\"{$x0}\" width=\"{$width}\" height=\"20\" fill=\"{$color}\"/>";
            $texts .= '<text x="'.($x0 + $width / 2).'" y="14">'.$x($text).'</text>';
            $x0 += $width;
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$x0.'" height="20" role="img" aria-label="'.$x($title).'">'
            .'<title>'.$x($title).'</title>'
            .'<clipPath id="r"><rect width="'.$x0.'" height="20" rx="3"/></clipPath>'
            .'<g clip-path="url(#r)">'.$shapes.'</g>'
            .'<g fill="#fff" text-anchor="middle" font-family="Verdana,DejaVu Sans,sans-serif" font-size="11">'.$texts.'</g>'
            .'</svg>';
    }
}
