<?php

namespace App\Services\Tenancy\Dns;

interface DnsResolver
{
    /** @return list<string> TXT record values for the host (empty when none / lookup failed). */
    public function txtRecords(string $host): array;
}
