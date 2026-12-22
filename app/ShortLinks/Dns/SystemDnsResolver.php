<?php

namespace App\ShortLinks\Dns;

/** Uses the server's own resolver through PHP's dns_get_record(). */
class SystemDnsResolver implements DnsResolver
{
    public function txt(string $name): ?array
    {
        $records = @dns_get_record($name, DNS_TXT);

        if ($records === false) {
            return null;
        }

        $values = [];
        foreach ($records as $record) {
            if (isset($record['entries']) && is_array($record['entries'])) {
                $values[] = implode('', $record['entries']);
            } elseif (isset($record['txt'])) {
                $values[] = (string) $record['txt'];
            }
        }

        return $values;
    }
}
