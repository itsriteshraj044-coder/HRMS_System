<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\UserPreference;
use App\Support\Notifications\NotificationPreferences;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** In-app notification centre (this workspace only) and messaging-channel preferences. */
class NotificationController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function index(Request $request): View
    {
        $unreadOnly = $request->query('filter') === 'unread';

        return view('tenant.notifications.index', [
            'items' => $request->user()->notifications()->where('tenant_id', $this->context->id())->when($unreadOnly, fn ($q) => $q->whereNull('read_at'))->latest()->paginate(30)->withQueryString(),
            'unreadOnly' => $unreadOnly,
        ]);
    }

    /** Open one notification: mark it read and follow its link (same workspace only). */
    public function open(Request $request, string $id): RedirectResponse
    {
        $n = $request->user()->notifications()->where('tenant_id', $this->context->id())->findOrFail($id);
        $n->markAsRead();
        $url = (string) ($n->data['url'] ?? '');
        $tenantBase = url('/'.config('hrms.tenant_path_prefix').'/'.$this->context->get()->slug);

        return str_starts_with($url, $tenantBase) ? redirect()->to($url) : redirect()->route('tenant.notifications.index');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->where('tenant_id', $this->context->id())->update(['read_at' => now()]);

        return back()->with('status', __('notifications.all_read'));
    }

    public function preferences(Request $request): RedirectResponse
    {
        $v = $request->validate(['channels' => ['nullable', 'array'], 'channels.*' => ['nullable', 'array'], 'channels.*.*' => [Rule::in(NotificationPreferences::CATEGORIES)]]);
        foreach (app(\App\Services\Notifications\MessagingChannels::class)->enabled() as $channel) {
            UserPreference::query()->updateOrCreate(['user_id' => $request->user()->id, 'key' => 'notifications.'.$channel.'_on'],
                ['value' => array_values(array_intersect((array) ($v['channels'][$channel] ?? []), NotificationPreferences::CATEGORIES))]);
        }

        return back()->with('status', __('notifications.preferences_saved'));
    }
}
