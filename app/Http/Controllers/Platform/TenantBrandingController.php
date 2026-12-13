<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Modules\ModuleManager;
use App\Services\Tenancy\BrandingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TenantBrandingController extends Controller
{
    public function __construct(private readonly BrandingService $branding) {}

    public function edit(Tenant $tenant, ModuleManager $modules): View
    {
        return view('platform.tenants.branding', [
            'tenant' => $tenant,
            'branding' => $this->branding->for($tenant),
            'assets' => array_keys(BrandingService::ASSETS),
            'delegable' => BrandingService::DELEGABLE,
            'modules' => $modules->catalogue()->only($modules->enabledKeys($tenant))->values(),
        ]);
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $request->validate(self::rules() + [
            'show_powered_by' => ['nullable', 'boolean'],
            'module_labels' => ['nullable', 'array'],
            'module_labels.*' => ['nullable', 'string', 'max:60'],
            'tenant_editable_fields' => ['nullable', 'array'],
            'tenant_editable_fields.*' => [Rule::in(BrandingService::DELEGABLE)],
        ]);

        $this->branding->update(
            $tenant,
            $request->only(array_merge(self::TEXT_INPUTS, ['show_powered_by', 'module_labels'])),
            self::files($request),
            (array) $request->input('remove', []),
            allowed: null,
            editableFields: (array) $request->input('tenant_editable_fields', []),
        );

        return back()->with('status', __('branding.saved'));
    }

    public const TEXT_INPUTS = [
        'product_name', 'primary_color', 'secondary_color', 'accent_color', 'sidebar_color',
        'login_heading', 'welcome_message', 'footer_text', 'copyright_text',
        'support_email', 'support_phone', 'support_url', 'social_links', 'terminology',
    ];

    /** Shared by platform + tenant branding forms. */
    public static function rules(): array
    {
        $image = ['nullable', 'file', 'max:'.BrandingService::MAX_KB];
        $rules = [
            'product_name' => ['nullable', 'string', 'max:120'],
            'login_heading' => ['nullable', 'string', 'max:160'],
            'welcome_message' => ['nullable', 'string', 'max:500'],
            'footer_text' => ['nullable', 'string', 'max:500'],
            'copyright_text' => ['nullable', 'string', 'max:200'],
            'support_email' => ['nullable', 'email', 'max:190'],
            'support_phone' => ['nullable', 'string', 'max:32'],
            'support_url' => ['nullable', 'url:http,https', 'max:255'],
            'social_links' => ['nullable', 'array'],
            'social_links.*' => ['nullable', 'url:http,https', 'max:255'],
            'terminology' => ['nullable', 'array'],
            'terminology.*' => ['nullable', 'string', 'max:40'],
            'remove' => ['nullable', 'array'],
            'remove.*' => [Rule::in(array_keys(BrandingService::ASSETS))],
        ];
        foreach (['primary_color', 'secondary_color', 'accent_color', 'sidebar_color'] as $c) {
            $rules[$c] = ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        }
        foreach (array_keys(BrandingService::ASSETS) as $asset) {
            $rules[$asset] = $image;
        }

        return $rules;
    }

    /** @return array<string,UploadedFile> */
    public static function files(Request $request): array
    {
        return collect(array_keys(BrandingService::ASSETS))
            ->filter(fn ($a) => $request->hasFile($a))
            ->mapWithKeys(fn ($a) => [$a => $request->file($a)])
            ->all();
    }
}
