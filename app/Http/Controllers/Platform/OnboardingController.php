<?php

namespace App\Http\Controllers\Platform;

use App\Enums\TenantStatus;
use App\Http\Controllers\Controller;
use App\Models\Industry;
use App\Models\TenantDomain;
use App\Services\Modules\ModuleManager;
use App\Services\Tenancy\BrandingSanitizer;
use App\Services\Tenancy\DomainService;
use App\Services\Tenancy\SlugValidator;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Client onboarding wizard (10 steps). Each step is validated server-side
 * and kept in the session draft; the review step re-validates everything,
 * and provisions the workspace atomically. The owner's temporary password is
 * kept in the draft only as a hash.
 */
class OnboardingController extends Controller
{
    public const STEPS = [
        1 => 'company', 2 => 'industry', 3 => 'branding', 4 => 'admin', 5 => 'modules',
        6 => 'license', 7 => 'regional', 8 => 'policy', 9 => 'domain', 10 => 'review',
    ];

    public const LOCALES = ['en', 'hi', 'ar', 'fr', 'de', 'es'];

    public const DATE_FORMATS = ['Y-m-d', 'd/m/Y', 'm/d/Y', 'd.m.Y', 'd-m-Y', 'd M Y'];

    private const KEY = 'hrms.onboarding';

    public function __construct(
        private readonly ModuleManager $modules,
        private readonly SlugValidator $slugs,
    ) {}

    public static function companyRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:190'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+()\-\s.]+$/'],
            'website' => ['nullable', 'url:http,https', 'max:190'],
            'address' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public static function regionalRules(): array
    {
        return [
            'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            'timezone' => ['required', 'timezone:all'],
            'locale' => ['required', Rule::in(self::LOCALES)],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'date_format' => ['required', Rule::in(self::DATE_FORMATS)],
            'week_starts_on' => ['required', 'integer', 'between:0,6'],
            'financial_year_start_month' => ['required', 'integer', 'between:1,12'],
        ];
    }

    public function start(Request $request): RedirectResponse
    {
        if ($request->boolean('fresh')) {
            $request->session()->forget(self::KEY);
        }

        return redirect()->route('platform.onboarding.show', $this->firstIncomplete($request));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::KEY);

        return redirect()->route('platform.tenants.index')->with('status', __('onboarding.cancelled'));
    }

    public function show(Request $request, int $step): View|RedirectResponse
    {
        abort_unless(isset(self::STEPS[$step]), 404);
        if ($step > $this->firstIncomplete($request)) {
            return redirect()->route('platform.onboarding.show', $this->firstIncomplete($request));
        }

        $draft = $this->draft($request);

        return view('platform.onboarding.step', [
            'step' => $step,
            'steps' => self::STEPS,
            'name' => self::STEPS[$step],
            'draft' => $draft,
            'industries' => Industry::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'key', 'name', 'description', 'config']),
            'catalogue' => $this->modules->catalogue(),
            'selectedIndustry' => isset($draft['industry_key']) ? Industry::query()->where('key', $draft['industry_key'])->first() : null,
            'policyParts' => TenantProvisioner::POLICY_PARTS,
            'locales' => self::LOCALES,
            'dateFormats' => self::DATE_FORMATS,
            'subdomainBase' => config('hrms.subdomain_base'),
            'plans' => \App\Models\Plan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'summary' => $step === 10 ? $this->summary($draft) : null,
        ]);
    }

    public function store(Request $request, int $step, TenantProvisioner $provisioner): RedirectResponse
    {
        abort_unless(isset(self::STEPS[$step]), 404);
        if ($step > $this->firstIncomplete($request)) {
            return redirect()->route('platform.onboarding.show', $this->firstIncomplete($request));
        }

        if ($step === 10) {
            return $this->launch($request, $provisioner);
        }

        $data = $this->validateStep($step, $request->all(), $this->draft($request));
        if ($step === 4) {
            if (! empty($data['owner_password'])) {
                $data['owner_password_hash'] = Hash::make($data['owner_password']);
            }
            unset($data['owner_password']);
        }
        $draft = array_merge($this->draft($request), $data);
        $draft['completed'] = max($draft['completed'] ?? 0, $step);

        // Changing the industry resets module + policy defaults to the new template.
        if ($step === 2 && ($this->draft($request)['industry_key'] ?? null) !== $data['industry_key']) {
            unset($draft['modules'], $draft['hr_policy']);
        }

        $request->session()->put(self::KEY, $draft);

        return redirect()->route('platform.onboarding.show', $step + 1);
    }

    private function launch(Request $request, TenantProvisioner $provisioner): RedirectResponse
    {
        $draft = $this->draft($request);

        // Re-validate every step against current state (e.g. slug taken meanwhile).
        foreach (range(1, 9) as $s) {
            try {
                $this->validateStep($s, $draft, $draft);
            } catch (ValidationException $e) {
                return redirect()->route('platform.onboarding.show', $s)->withErrors($e->errors())->withInput($draft);
            }
        }

        $payload = [
            'name' => $draft['name'],
            'slug' => $draft['slug'],
            'legal_name' => $draft['legal_name'] ?? null,
            'email' => $draft['email'] ?? null,
            'phone' => $draft['phone'] ?? null,
            'website' => $draft['website'] ?? null,
            'address' => $draft['address'] ?? null,
            'industry_key' => $draft['industry_key'],
            'owner_name' => $draft['owner_name'],
            'owner_email' => $draft['owner_email'],
            'owner_password' => $draft['owner_password_hash'] ?? null,
            'branding' => $draft['branding'] ?? [],
            'modules' => $draft['modules'] ?? [],
            'status' => TenantStatus::from($draft['status']),
            'trial_days' => $draft['status'] === 'trial' ? (int) $draft['trial_days'] : null,
            'limits' => collect($draft)->only(['max_employees', 'max_admins', 'max_branches', 'storage_limit_mb'])->map(fn ($v) => $v === null || $v === '' ? null : (int) $v)->all(),
            'country_code' => isset($draft['country_code']) ? strtoupper($draft['country_code']) : null,
            'timezone' => $draft['timezone'],
            'locale' => $draft['locale'],
            'currency' => strtoupper($draft['currency']),
            'date_format' => $draft['date_format'],
            'week_starts_on' => (int) $draft['week_starts_on'],
            'financial_year_start_month' => (int) $draft['financial_year_start_month'],
            'hr_policy' => $draft['hr_policy'] ?? [],
            'domain' => ($draft['domain_type'] ?? 'none') !== 'none'
                ? ['type' => $draft['domain_type'], 'domain' => $draft['domain']]
                : null,
        ];

        $result = $provisioner->provision($payload);

        // Optional subscription: the plan drives modules, limits and invoicing from day one.
        if (! empty($draft['plan_id']) && $draft['status'] !== 'pending') {
            app(\App\Services\Billing\SubscriptionService::class)->subscribe(
                $result->tenant,
                \App\Models\Plan::findOrFail($draft['plan_id']),
                ['trial' => $draft['status'] === 'trial', 'trial_days' => $payload['trial_days']],
            );
        }
        $request->session()->forget(self::KEY);

        return redirect()->route('platform.tenants.show', $result->tenant)
            ->with('status', __('onboarding.launched', ['company' => $result->tenant->name, 'email' => $result->owner->email]));
    }

    /** @return array<string,mixed> */
    private function validateStep(int $step, array $input, array $draft): array
    {
        $validator = match ($step) {
            1 => Validator::make($input, self::companyRules() + ['slug' => ['required', 'string', 'max:63']]),
            2 => Validator::make($input, ['industry_key' => ['required', Rule::exists('industries', 'key')->where('is_active', true)]]),
            3 => Validator::make($input, [
                'branding' => ['nullable', 'array'],
                'branding.product_name' => ['nullable', 'string', 'max:120'],
                'branding.primary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'branding.secondary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'branding.accent_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'branding.sidebar_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'branding.login_heading' => ['nullable', 'string', 'max:160'],
                'branding.welcome_message' => ['nullable', 'string', 'max:500'],
                'branding.support_email' => ['nullable', 'email', 'max:190'],
                'branding.support_phone' => ['nullable', 'string', 'max:32'],
                'branding.show_powered_by' => ['nullable', 'boolean'],
            ]),
            4 => Validator::make($input, [
                'owner_name' => ['required', 'string', 'max:120'],
                'owner_email' => ['required', 'email', 'max:190'],
                // Not needed when the person already has an account, or a password is already in the draft.
                'owner_password' => [
                    Rule::requiredIf(fn () => empty($draft['owner_password_hash'])
                        && ! User::query()->where('email', Str::lower(trim((string) ($input['owner_email'] ?? ''))))->exists()),
                    'nullable', 'string', 'confirmed', PasswordRule::defaults(),
                ],
            ]),
            5 => Validator::make($input, [
                'modules' => ['nullable', 'array'],
                'modules.*' => ['string', Rule::in($this->modules->catalogue()->keys()->all())],
            ]),
            6 => Validator::make($input, [
                'status' => ['required', Rule::in(['trial', 'active', 'pending'])],
                'plan_id' => ['nullable', 'prohibited_if:status,pending', Rule::exists('plans', 'id')->where('is_active', true)],
                'trial_days' => ['nullable', 'required_if:status,trial', 'integer', 'between:1,365'],
                'max_employees' => ['nullable', 'integer', 'min:1', 'max:1000000'],
                'max_admins' => ['nullable', 'integer', 'min:1', 'max:10000'],
                'max_branches' => ['nullable', 'integer', 'min:1', 'max:100000'],
                'storage_limit_mb' => ['nullable', 'integer', 'min:10', 'max:10000000'],
            ]),
            7 => Validator::make($input, self::regionalRules()),
            8 => Validator::make($input, [
                'hr_policy' => ['nullable', 'array'],
                'hr_policy.template_key' => ['nullable', Rule::exists('industries', 'key')->where('is_active', true)],
                'hr_policy.apply' => ['nullable', 'array'],
                'hr_policy.apply.*' => [Rule::in(TenantProvisioner::POLICY_PARTS)],
            ]),
            9 => Validator::make($input, [
                'domain_type' => ['required', Rule::in(['none', TenantDomain::TYPE_SUBDOMAIN, TenantDomain::TYPE_CUSTOM])],
                'domain' => ['nullable', 'required_unless:domain_type,none', 'string', 'max:253'],
            ]),
        };

        $data = $validator->validate();

        if ($step === 1) {
            $data['slug'] = Str::lower(trim($data['slug']));
            if ($error = $this->slugs->error($data['slug'])) {
                throw ValidationException::withMessages(['slug' => $error]);
            }
        }
        if ($step === 3) {
            try {
                $data['branding'] = app(BrandingSanitizer::class)->sanitize(array_filter($data['branding'] ?? [], fn ($v) => $v !== null && $v !== ''));
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['branding' => $e->getMessage()]);
            }
        }
        if ($step === 5) {
            // Store the full dependency closure so the review shows exactly what will be enabled.
            $keys = [];
            foreach ($data['modules'] ?? [] as $key) {
                $keys = array_merge($keys, $this->modules->dependencyClosure($key));
            }
            $data['modules'] = array_values(array_unique($keys));
        }
        if ($step === 8) {
            $data['hr_policy'] = [
                'template_key' => $data['hr_policy']['template_key'] ?? ($draft['industry_key'] ?? null),
                'apply' => array_values($data['hr_policy']['apply'] ?? []),
            ];
        }
        if ($step === 9) {
            if ($data['domain_type'] === 'none') {
                $data['domain'] = null;
            } else {
                $this->assertDomainAvailable($data['domain_type'], (string) $data['domain']);
            }
        }

        return $data;
    }

    private function assertDomainAvailable(string $type, string $input): void
    {
        if ($type === TenantDomain::TYPE_SUBDOMAIN && ! config('hrms.subdomain_base')) {
            throw ValidationException::withMessages(['domain_type' => __('domains.errors.no_subdomain_base')]);
        }
        $domains = app(DomainService::class);
        $host = $domains->normalizeInput($input, $type);
        $domains->assertValidHost($host, $type);
        if (TenantDomain::withoutTenancy()->where('domain', $host)->exists()) {
            throw ValidationException::withMessages(['domain' => __('domains.errors.taken')]);
        }
    }

    private function draft(Request $request): array
    {
        return (array) $request->session()->get(self::KEY, []);
    }

    private function firstIncomplete(Request $request): int
    {
        return min(10, (int) ($this->draft($request)['completed'] ?? 0) + 1);
    }

    private function summary(array $draft): array
    {
        $industry = isset($draft['industry_key']) ? Industry::query()->where('key', $draft['industry_key'])->first() : null;

        return [
            'industry' => $industry?->name,
            'modules' => $this->modules->catalogue()->only($draft['modules'] ?? [])->pluck('name')->values()->all(),
            'domain' => ($draft['domain_type'] ?? 'none') !== 'none'
                ? app(DomainService::class)->normalizeInput((string) $draft['domain'], $draft['domain_type'])
                : null,
        ];
    }
}
