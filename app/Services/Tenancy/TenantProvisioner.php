<?php

namespace App\Services\Tenancy;

use App\Enums\TenantStatus;
use App\Models\Industry;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Models\TenantInvitation;
use App\Models\TenantMembership;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Access\RoleTemplateSynchronizer;
use App\Services\Audit\AuditLogger;
use App\Services\Modules\ModuleManager;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates a fully configured tenant workspace in one transaction:
 * tenant row, branding, regional settings, industry defaults, modules,
 * system roles, and the owner's membership + invitation.
 *
 * The owner never gets a password from this service. They receive a
 * single-use, expiring invitation token (returned raw exactly once so the
 * caller can email it) and set their own password on acceptance.
 */
class TenantProvisioner
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly ModuleManager $modules,
        private readonly RoleTemplateSynchronizer $roles,
        private readonly AuditLogger $audit,
        private readonly SlugValidator $slugs,
    ) {}

    /**
     * @param  array{
     *     name:string, slug:string, legal_name?:?string, industry_key?:?string,
     *     owner_name:string, owner_email:string,
     *     country_code?:?string, timezone?:string, locale?:string, currency?:string, date_format?:string,
     *     status?:TenantStatus, trial_days?:?int, modules?:list<string>|null,
     *     branding?:array<string,mixed>, limits?:array<string,?int>,
     *     email?:?string, phone?:?string, website?:?string, address?:?string,
     *     week_starts_on?:int, financial_year_start_month?:int,
     *     hr_policy?:array{template_key?:?string, apply?:list<string>},
     *     domain?:array{type:string, domain:string}|null
     * }  $data
     */
    public function provision(array $data): ProvisionResult
    {
        $slug = Str::lower(trim($data['slug']));
        if ($error = $this->slugs->error($slug)) {
            throw ValidationException::withMessages(['slug' => $error]);
        }

        $industry = isset($data['industry_key'])
            ? Industry::query()->where('key', $data['industry_key'])->where('is_active', true)->firstOrFail()
            : null;

        $result = DB::transaction(fn () => $this->context->bypass(function () use ($data, $slug, $industry) {
            $status = $data['status'] ?? (isset($data['trial_days']) ? TenantStatus::Trial : TenantStatus::Active);

            $tenant = Tenant::create([
                'name' => $data['name'],
                'slug' => $slug,
                'legal_name' => $data['legal_name'] ?? null,
                'industry_id' => $industry?->getKey(),
                'status' => $status,
                'country_code' => $data['country_code'] ?? null,
                'timezone' => $data['timezone'] ?? 'UTC',
                'locale' => $data['locale'] ?? 'en',
                'currency' => $data['currency'] ?? 'USD',
                'date_format' => $data['date_format'] ?? 'Y-m-d',
                'week_starts_on' => $data['week_starts_on'] ?? 1,
                'financial_year_start_month' => $data['financial_year_start_month'] ?? 1,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'website' => $data['website'] ?? null,
                'address' => $data['address'] ?? null,
                'trial_ends_at' => isset($data['trial_days']) ? now()->addDays($data['trial_days']) : null,
                'activated_at' => $status === TenantStatus::Active ? now() : null,
                'max_employees' => $data['limits']['max_employees'] ?? null,
                'max_admins' => $data['limits']['max_admins'] ?? null,
                'max_branches' => $data['limits']['max_branches'] ?? null,
                'storage_limit_mb' => $data['limits']['storage_limit_mb'] ?? null,
            ]);

            $branding = new TenantBranding(array_merge([
                'product_name' => $data['name'].' HR',
                'login_heading' => __('tenancy.default_login_heading', ['company' => $data['name']]),
                'terminology' => $industry?->configValue('terminology') ?: null,
                'tenant_editable_fields' => ['logo_path', 'favicon_path', 'login_heading', 'welcome_message', 'support_email', 'support_phone'],
            ], app(BrandingSanitizer::class)->sanitize($data['branding'] ?? [])));
            $branding->tenant_id = $tenant->getKey();
            $branding->save();

            // Industry defaults are copied into the tenant so later template
            // edits never silently change an existing client's configuration.
            $this->putSetting($tenant, 'industry', 'template', $industry ? [
                'key' => $industry->key,
                'config' => $industry->config,
                'applied_at' => now()->toIso8601String(),
            ] : null);

            $this->putSetting($tenant, 'hr_policy', 'defaults', $this->hrPolicy($industry, $data['hr_policy'] ?? []));

            $this->roles->syncTenantRoles($tenant);

            $moduleKeys = $data['modules'] ?? ($industry?->recommendedModules() ?? []);
            if ($moduleKeys !== []) {
                $this->modules->enable($tenant, $moduleKeys, withDependencies: true, source: 'template');
            }

            [$owner, $membership, $rawToken] = $this->createOwner($tenant, $data['owner_name'], $data['owner_email']);

            if (! empty($data['domain']['domain'])) {
                app(DomainService::class)->add($tenant, $data['domain']['domain'], $data['domain']['type']);
            }

            $this->audit->log('tenant.provisioned', $tenant, tenant: $tenant, new: [
                'slug' => $tenant->slug,
                'industry' => $industry?->key,
                'status' => $status->value,
                'owner_email' => $owner->email,
                'modules' => $this->modules->enabledKeys($tenant),
            ]);

            return new ProvisionResult($tenant->fresh(), $owner, $membership, $rawToken);
        }));

        // Turn the HR policy snapshot into departments, designations, leave types, shifts …
        app(\App\Services\Hr\HrPolicyApplier::class)->apply($result->tenant);

        return $result;
    }

    /** @return array{0:User,1:TenantMembership,2:string} */
    private function createOwner(Tenant $tenant, string $name, string $email): array
    {
        $email = Str::lower(trim($email));

        // Existing identity (e.g. the person already works with another
        // tenant) is linked rather than duplicated. Their password is untouched.
        $user = User::query()->where('email', $email)->first();
        if ($user === null) {
            $user = new User(['name' => $name, 'email' => $email]);
            // Unusable random password until the invitation is accepted.
            $user->password = Str::password(64);
            $user->save();
        }

        $membership = new TenantMembership([
            'user_id' => $user->getKey(),
            'status' => TenantMembership::STATUS_INVITED,
            'is_owner' => true,
            'invited_at' => now(),
        ]);
        $membership->tenant_id = $tenant->getKey();
        $membership->save();

        $ownerRole = Role::withoutTenancy()
            ->where('tenant_id', $tenant->getKey())
            ->where('guard', 'tenant')
            ->where('key', 'owner')
            ->firstOrFail();
        $membership->roles()->attach($ownerRole->getKey());

        $rawToken = $this->issueInvitation($tenant, $membership, $email);

        return [$user, $membership, $rawToken];
    }

    /** Creates a new single-use invitation and returns the raw token. */
    public function issueInvitation(Tenant $tenant, TenantMembership $membership, string $email): string
    {
        $raw = Str::random(64);

        $this->context->bypass(function () use ($tenant, $membership, $email, $raw) {
            // Invalidate older, unaccepted invitations for this membership.
            TenantInvitation::withoutTenancy()
                ->where('membership_id', $membership->getKey())
                ->whereNull('accepted_at')
                ->update(['expires_at' => now()->subSecond(), 'updated_at' => now()]);

            $invitation = new TenantInvitation([
                'membership_id' => $membership->getKey(),
                'email' => $email,
                'token_hash' => TenantInvitation::hashToken($raw),
                'expires_at' => now()->addHours(config('hrms.invitation_ttl_hours')),
            ]);
            $invitation->tenant_id = $tenant->getKey();
            $invitation->save();
        });

        return $raw;
    }

    /** HR policy parts a workspace starts from (consumed as each module ships). */
    public const POLICY_PARTS = ['departments', 'designations', 'employee_categories', 'leave_categories', 'attendance_rules', 'shift_structures', 'approval_workflows', 'custom_employee_fields', 'document_requirements'];

    /**
     * Snapshot of the selected HR policy template parts. The source template
     * may differ from the industry (e.g. a hospital using a custom template).
     */
    private function hrPolicy(?Industry $industry, array $policy): ?array
    {
        $source = ! empty($policy['template_key'])
            ? Industry::query()->where('key', $policy['template_key'])->where('is_active', true)->firstOrFail()
            : $industry;
        if ($source === null) {
            return null;
        }

        $parts = array_values(array_intersect($policy['apply'] ?? self::POLICY_PARTS, self::POLICY_PARTS));

        return [
            'source' => $source->key,
            'parts' => $parts,
            'config' => collect($source->config)->only($parts)->all(),
            'applied_at' => now()->toIso8601String(),
        ];
    }

    private function putSetting(Tenant $tenant, string $group, string $key, mixed $value): void
    {
        $setting = new TenantSetting(['group' => $group, 'key' => $key, 'value' => $value]);
        $setting->tenant_id = $tenant->getKey();
        $setting->save();
    }
}
