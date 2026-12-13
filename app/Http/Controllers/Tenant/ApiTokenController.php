<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Members create personal API tokens bound to this workspace. The plain token is shown once. */
class ApiTokenController extends Controller
{
    public const MAX_TOKENS = 10;

    public function __construct(private readonly TenantContext $context) {}

    public function index(Request $request): View
    {
        return view('tenant.account.api-tokens', [
            'tokens' => $request->user()->tokens()->where('tenant_id', $this->context->id())->latest()->get(),
            'plain' => session('api_token_plain'),
            'base' => url('/api/v1/'.config('hrms.tenant_path_prefix').'/'.$this->context->get()->slug),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'access' => ['required', Rule::in(['read', 'write'])],
            'expires_in_days' => ['required', 'integer', Rule::in([7, 30, 90, 365])],
        ]);
        $user = $request->user();
        abort_if($user->tokens()->where('tenant_id', $this->context->id())->count() >= self::MAX_TOKENS, 422, __('api.errors.too_many'));
        $result = $user->createToken($v['name'], $v['access'] === 'write' ? ['read', 'write'] : ['read'], now()->addDays((int) $v['expires_in_days']));
        $result->accessToken->forceFill(['tenant_id' => $this->context->id()])->save();
        app(AuditLogger::class)->log('api_token.created', null, new: ['name' => $v['name'], 'access' => $v['access']]);

        return redirect()->route('tenant.account.api-tokens')->with('api_token_plain', $result->plainTextToken)->with('status', __('api.token_created'));
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $token = $request->user()->tokens()->where('tenant_id', $this->context->id())->findOrFail($id);
        $token->delete();
        app(AuditLogger::class)->log('api_token.revoked', null, old: ['name' => $token->name]);

        return back()->with('status', __('api.token_revoked'));
    }
}
