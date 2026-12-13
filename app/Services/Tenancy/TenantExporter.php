<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a JSON export of every row owned by one tenant.
 *
 * Tables are discovered automatically (any table with a tenant_id column),
 * so modules added in later phases are included without changes. Rows are
 * read with lazyById() to keep memory flat on shared hosting. Secrets are
 * excluded: tokens/hashes are dropped; people are exported as name + email.
 */
class TenantExporter
{
    /** Columns never exported from any table. */
    private const EXCLUDED_COLUMNS = ['token_hash', 'verification_token', 'password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes', 'payload'];

    /** Tables never exported (operational / security internals). */
    private const EXCLUDED_TABLES = ['sessions', 'jobs', 'failed_jobs', 'cache', 'cache_locks', 'job_batches', 'tenant_invitations'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return list<string> */
    public function tables(): array
    {
        return collect(Schema::getTables())
            ->pluck('name')
            ->reject(fn ($t) => in_array($t, self::EXCLUDED_TABLES, true))
            ->filter(fn ($t) => Schema::hasColumn($t, 'tenant_id'))
            ->sort()
            ->values()
            ->all();
    }

    public function stream(Tenant $tenant): StreamedResponse
    {
        $this->audit->log('tenant.exported', $tenant, tenant: $tenant, metadata: ['tables' => $this->tables()]);
        $filename = 'workspace-'.$tenant->slug.'-'.now()->format('Ymd-His').'.json';

        return response()->streamDownload(function () use ($tenant) {
            $this->write($tenant, fopen('php://output', 'wb'));
        }, $filename, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param resource $out */
    public function write(Tenant $tenant, $out): void
    {
        $meta = [
            'format' => 'hrms-workspace-export',
            'version' => 1,
            'generated_at' => now()->toIso8601String(),
            'tenant' => collect($tenant->getAttributes())->except(['id'])->all(),
        ];
        fwrite($out, '{"meta":'.json_encode($meta, JSON_UNESCAPED_UNICODE).',"tables":{');

        $first = true;
        foreach ($this->tables() as $table) {
            fwrite($out, ($first ? '' : ',').json_encode($table).':[');
            $first = false;

            $rowFirst = true;
            foreach (DB::table($table)->where('tenant_id', $tenant->getKey())->lazyById(500, 'id') as $row) {
                $data = collect((array) $row)->except(self::EXCLUDED_COLUMNS)->all();
                fwrite($out, ($rowFirst ? '' : ',').json_encode($data, JSON_UNESCAPED_UNICODE));
                $rowFirst = false;
            }
            fwrite($out, ']');
        }

        // People with access (identity table is global; export only what belongs to this workspace).
        fwrite($out, '},"people":[');
        $rowFirst = true;
        foreach (DB::table('tenant_memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.tenant_id', $tenant->getKey())
            ->select(['u.id', 'u.name', 'u.email', 'm.status', 'm.is_owner', 'm.joined_at'])
            ->orderBy('u.id')->cursor() as $person) {
            fwrite($out, ($rowFirst ? '' : ',').json_encode((array) $person, JSON_UNESCAPED_UNICODE));
            $rowFirst = false;
        }
        fwrite($out, ']}');
    }
}
