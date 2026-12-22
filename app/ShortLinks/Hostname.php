<?php

namespace App\ShortLinks;

/** Checks a hostname someone wants to use as a branded domain. */
class Hostname
{
    /** The lower-case ASCII hostname, or null with a reason in $problem. */
    public static function normalize(string $value, ?string &$problem = null): ?string
    {
        $value = strtolower(trim($value));
        // People paste addresses; take the host out of one, but nothing else.
        if (preg_match('#^https?://#', $value)) {
            $value = (string) parse_url($value, PHP_URL_HOST);
        }
        $value = rtrim($value, '.');

        if ($value === '') {
            $problem = 'Enter a domain such as go.example.com.';

            return null;
        }

        if (preg_match('#[/:@?\#\s\\\\]#', $value)) {
            $problem = 'Enter the domain only, such as go.example.com, without a path or port.';

            return null;
        }

        $host = Destination::normalizeHost($value);
        if ($host === null || str_starts_with($host, '[') || filter_var($host, FILTER_VALIDATE_IP)) {
            $problem = 'Enter a valid domain name, such as go.example.com. IP addresses are not accepted.';

            return null;
        }

        if (strlen($host) > 191 - strlen('_shortlink-challenge.')) {
            $problem = 'That domain is too long.';

            return null;
        }

        $appHost = Destination::normalizeHost((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if ($appHost !== null && $host === $appHost) {
            $problem = 'This is the installation\'s own address. Links already use it.';

            return null;
        }

        return $host;
    }
}
