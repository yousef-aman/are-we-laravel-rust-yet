<?php

namespace App;

use RuntimeException;

class Http
{
    private const USER_AGENT = 'are-we-laravel-rust-yet (https://github.com/yousef-aman/are-we-laravel-rust-yet)';

    public function json(string $url): array
    {
        for ($attempt = 1; ; $attempt++) {
            $curl = curl_init($url);
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_USERAGENT => self::USER_AGENT,
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
            ]);

            $body = curl_exec($curl);
            $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $error = curl_error($curl);

            if (($status === 429 || $status >= 500) && $attempt === 1) {
                sleep(2);

                continue;
            }

            if ($body === false || $status !== 200) {
                throw new RuntimeException("GET {$url} failed: ".($error ?: "HTTP {$status}"), $status);
            }

            $data = json_decode($body, true);

            if (! is_array($data)) {
                throw new RuntimeException("GET {$url} did not return JSON");
            }

            return $data;
        }
    }
}
