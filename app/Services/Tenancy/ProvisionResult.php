<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;

final class ProvisionResult
{
    public function __construct(
        public readonly Tenant $tenant,
        public readonly User $owner,
        public readonly TenantMembership $ownerMembership,
        /** Raw invitation token. Email it; it is not stored anywhere. */
        #[\SensitiveParameter]
        public readonly string $invitationToken,
    ) {}
}
