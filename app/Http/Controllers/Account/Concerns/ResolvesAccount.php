<?php

namespace App\Http\Controllers\Account\Concerns;

use App\Contracts\SecuredAccount;
use App\Services\Auth\AuthArea;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

trait ResolvesAccount
{
    /** @return array{0:AuthArea,1:SecuredAccount&Model} */
    protected function resolve(Request $request): array
    {
        $area = AuthArea::fromRequest($request);
        $account = Auth::guard($area->guard())->user();
        abort_unless($account instanceof SecuredAccount, 403);

        return [$area, $account];
    }

    /** Re-authentication for sensitive actions. */
    protected function confirmPassword(Request $request, SecuredAccount&Model $account, string $field = 'password'): void
    {
        $request->validate([$field => ['required', 'string', 'max:500']]);

        if (! Hash::check($request->input($field), $account->password)) {
            throw ValidationException::withMessages([$field => __('auth.password')]);
        }
    }

    protected function layout(AuthArea $area): string
    {
        return $area->isTenant() ? 'layouts.tenant' : 'layouts.platform';
    }
}
