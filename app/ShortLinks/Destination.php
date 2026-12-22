<?php

namespace App\ShortLinks;

/**
 * Checks a destination address without ever fetching it.
 *
 * Only absolute http(s) addresses with a well-formed host are accepted.
 * Embedded credentials, other schemes, whitespace, backslashes, odd numeric
 * hosts and addresses that point back into this shortener are refused.
 */
class Destination
{
    public const MAX_LENGTH = 2048;

    /** Returns the branded hostnames that serve links. Set by AppServiceProvider. */
    public static ?\Closure $servedHosts = null;

    /** A human-readable reason the address is refused, or null when it is acceptable. */
    public static function problem(string $url, array $ownHosts = []): ?string
    {
        if ($url === '') {
            return 'Enter the address the link should open.';
        }

        if (strlen($url) > self::MAX_LENGTH) {
            return 'The address is too long. Use at most '.self::MAX_LENGTH.' characters.';
        }

        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) || ! mb_check_encoding($url, 'UTF-8')) {
            return 'Remove spaces, backslashes and control characters from the address.';
        }

        if (! preg_match('#^https?://#i', $url)) {
            return 'Enter a full address that starts with http:// or https://.';
        }

        $parts = parse_url($url);
        if ($parts === false || empty($parts['host'])) {
            return 'The address is not well formed.';
        }

        if (isset($parts['user']) || isset($parts['pass']) || str_contains(self::authority($url), '@')) {
            return 'Addresses with a user name or password in them are not allowed.';
        }

        $host = self::normalizeHost($parts['host']);
        if ($host === null) {
            return 'The address has an invalid host name.';
        }

        foreach (self::ownHosts($ownHosts) as $own) {
            if ($host === $own) {
                return 'Links that point back into this shortener are not allowed.';
            }
        }

        return null;
    }

    /** The lower-case ASCII host, or null when the host is malformed. */
    public static function normalizeHost(string $host): ?string
    {
        $host = strtolower(rtrim($host, '.'));

        if (str_starts_with($host, '[')) {
            $inner = substr($host, 1, -1);

            return str_ends_with($host, ']') && filter_var($inner, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? $host : null;
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $host;
        }

        if (preg_match('/[^\x20-\x7e]/', $host)) {
            if (! function_exists('idn_to_ascii')) {
                return null;
            }
            $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if ($ascii === false) {
                return null;
            }
            $host = strtolower($ascii);
        }

        if (strlen($host) > 253) {
            return null;
        }

        $labels = explode('.', $host);
        if (count($labels) < 2) {
            return null;
        }

        foreach ($labels as $label) {
            if (! preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $label)) {
                return null;
            }
        }

        // A numeric last label is an IP address in disguise (127.1, 0x7f.1).
        if (preg_match('/^[0-9]+$|^0x/', end($labels))) {
            return null;
        }

        return $host;
    }

    /** Hosts that serve this installation. */
    public static function ownHosts(array $extra = []): array
    {
        $hosts = array_merge($extra, self::$servedHosts ? (self::$servedHosts)() : []);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if ($appHost) {
            $hosts[] = $appHost;
        }
        if (app()->bound('request') && request()->getHost()) {
            $hosts[] = request()->getHost();
        }

        return array_values(array_unique(array_filter(array_map(
            fn ($h) => self::normalizeHost((string) $h) ?? strtolower((string) $h),
            $hosts,
        ))));
    }

    private static function authority(string $url): string
    {
        $rest = preg_replace('#^https?://#i', '', $url);

        return (string) preg_split('#[/?\#]#', $rest, 2)[0];
    }
}
