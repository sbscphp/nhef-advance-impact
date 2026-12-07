<?php

namespace App\Support;

final class UrlDomain
{
    /** "https://www.Example.org/grants" becomes "example.org"; null when the string has no host. */
    public static function of(?string $url): ?string
    {
        $host = parse_url((string) $url, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? (string) preg_replace('/^www\./i', '', strtolower($host)) : null;
    }
}
