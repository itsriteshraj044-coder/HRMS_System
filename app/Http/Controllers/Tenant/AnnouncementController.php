<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\Branch;
use App\Models\Department;
use App\Notifications\InfoNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Operations\AnnouncementService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function __construct(private readonly AnnouncementService $announcements, private readonly TenantContext $context) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $manage = Gate::allows('announcements.manage');
        $items = ($manage && $request->query('view') === 'all' ? Announcement::query() : $this->announcements->visibleTo($user))
            ->withCount('reads')->orderByDesc('is_pinned')->orderByDesc('publish_at')->paginate(15)->withQueryString();
        $reads = AnnouncementRead::query()->where('user_id', $user->id)->whereIn('announcement_id', $items->pluck('id'))->get()->keyBy('announcement_id');

        return view('tenant.announcements.index', [
            'items' => $items, 'reads' => $reads, 'manage' => $manage, 'viewAll' => $manage && $request->query('view') === 'all',
            'departments' => $manage ? Department::query()->orderBy('name')->pluck('name', 'id')->all() : [],
            'branches' => $manage ? Branch::query()->orderBy('name')->pluck('name', 'id')->all() : [],
            'tz' => $this->context->get()->timezone,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tid = $this->context->id();
        $v = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:20000'],
            'audience' => ['required', Rule::in(['all', 'departments', 'branches'])],
            'department_ids' => ['nullable', 'required_if:audience,departments', 'array'], 'department_ids.*' => [Rule::exists('departments', 'id')->where('tenant_id', $tid)],
            'branch_ids' => ['nullable', 'required_if:audience,branches', 'array'], 'branch_ids.*' => [Rule::exists('branches', 'id')->where('tenant_id', $tid)],
            'publish_at' => ['nullable', 'date'], 'expires_at' => ['nullable', 'date', 'after:now'],
        ]);
        $tz = $this->context->get()->timezone;
        $a = Announcement::create([
            'title' => $v['title'], 'body' => $v['body'], 'audience' => $v['audience'],
            'audience_ids' => match ($v['audience']) { 'departments' => array_map('intval', $v['department_ids']), 'branches' => array_map('intval', $v['branch_ids']), default => null },
            'is_pinned' => $request->boolean('is_pinned'), 'requires_acknowledgement' => $request->boolean('requires_acknowledgement'),
            'publish_at' => isset($v['publish_at']) ? Carbon::parse($v['publish_at'], $tz)->setTimezone(config('app.timezone')) : now(),
            'expires_at' => isset($v['expires_at']) ? Carbon::parse($v['expires_at'], $tz)->setTimezone(config('app.timezone')) : null,
            'created_by_user_id' => $request->user()->id,
        ]);
        app(AuditLogger::class)->log('announcement.published', $a, new: ['title' => $a->title]);
        if ($request->boolean('notify') && $a->publish_at->lte(now())) {
            Notification::send($this->announcements->audienceUsers($a)->reject(fn ($u) => $u->id === $request->user()->id),
                new InfoNotification('announcement', ['title' => $a->title], route('tenant.announcements.show', $a->id)));
        }

        return redirect()->route('tenant.announcements.index')->with('status', __('announcements.published'));
    }

    public function show(Request $request, int $id): View
    {
        $a = Announcement::query()->with('createdBy:id,name')->findOrFail($id);
        $manage = Gate::allows('announcements.manage');
        abort_unless($manage || $this->announcements->isVisibleTo($a, $request->user()), 404);
        $this->announcements->markRead($a, $request->user());

        return view('tenant.announcements.show', [
            'a' => $a, 'manage' => $manage, 'tz' => $this->context->get()->timezone,
            'read' => AnnouncementRead::query()->where('announcement_id', $a->id)->where('user_id', $request->user()->id)->first(),
            'stats' => $manage ? ['reads' => $a->reads()->count(), 'acks' => $a->reads()->whereNotNull('acknowledged_at')->count(), 'audience' => $this->announcements->audienceUsers($a)->count()] : null,
        ]);
    }

    public function acknowledge(Request $request, int $id): RedirectResponse
    {
        $a = Announcement::query()->findOrFail($id);
        abort_unless($this->announcements->isVisibleTo($a, $request->user()), 404);
        $this->announcements->markRead($a, $request->user(), true);

        return back()->with('status', __('announcements.acknowledged'));
    }

    public function destroy(int $id): RedirectResponse
    {
        $a = Announcement::query()->findOrFail($id);
        app(AuditLogger::class)->log('announcement.deleted', $a, old: ['title' => $a->title]);
        $a->delete();

        return redirect()->route('tenant.announcements.index')->with('status', __('announcements.deleted'));
    }
}
