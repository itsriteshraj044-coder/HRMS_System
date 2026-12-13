<?php

namespace App\Services\Tenancy\Dns;

/** Uses PHP's resolver (works on shared hosting; no external service). */
class NativeDnsResolver implements DnsResolver
{
    public function txtRecords(string $host): array
    {
        $records = @dns_get_record($host, DNS_TXT);
        if (! is_array($records)) {
            return [];
        }

        $values = [];
        foreach ($records as $record) {
            if (isset($record['txt'])) {
                $values[] = (string) $record['txt'];
            } elseif (isset($record['entries']) && is_array($record['entries'])) {
                $values[] = implode('', $record['entries']);
            }
        }

        return $values;
    }
}
