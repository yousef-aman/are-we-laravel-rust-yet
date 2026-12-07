<?php

namespace App;

use RuntimeException;

class Http
{
    private const USER_AGENT = 'are-we-laravel-rust-yet (https://github.com/yousef-aman/are-we-laravel-rust-yet)';

    public function __construct(private ?string $token = null, private array $delays = [2, 10]) {}

    public function json(string $url): array
    {
        $data = json_decode($this->text($url), true);

        if (! is_array($data)) {
            throw new RuntimeException("GET {$url} did not return JSON");
        }

        return $data;
    }

    public function text(string $url): string
    {
        for ($attempt = 0; ; $attempt++) {
            [$body, $status, $error] = $this->request($url);

            // a dropped connection, a rate limit or a server error usually clears up a few seconds later
            if (($body === false || $status === 429 || $status >= 500) && $attempt < count($this->delays)) {
                sleep($this->delays[$attempt]);

                continue;
            }

            if ($body === false || $status !== 200) {
                throw new RuntimeException("GET {$url} failed: ".($error ?: "HTTP {$status}"), $status);
            }

            return $body;
        }
    }

    protected function request(string $url): array
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HTTPHEADER => self::headers($url, $this->token),
        ]);

        return [curl_exec($curl), curl_getinfo($curl, CURLINFO_RESPONSE_CODE), curl_error($curl)];
    }

    public static function headers(string $url, ?string $token): array
    {
        $headers = ['Accept: application/json'];

        if ($token && parse_url($url, PHP_URL_HOST) === 'api.github.com') {
            $headers[] = "Authorization: Bearer {$token}";
        }

        return $headers;
    }
}
