<?php

namespace Tests\Support;

use App\Services\Tenancy\Dns\DnsResolver;

class FakeDnsResolver implements DnsResolver
{
    /** @var array<string,list<string>> */
    public array $records = [];

    public function txtRecords(string $host): array
    {
        return $this->records[$host] ?? [];
    }
}
