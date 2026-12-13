<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Branch;
use App\Models\Employee;
use App\Notifications\InfoNotification;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Operations\AssetService;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AssetController extends Controller
{
    public function __construct(private readonly AssetService $assets, private readonly RecordScope $scope, private readonly TenantContext $context) {}

    /** Register (assets.manage) or "my assets" + assets of people in scope. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $me = $this->scope->employeeFor($user);
        $manage = Gate::allows('assets.manage');
        $status = in_array($request->query('status'), Asset::STATUSES, true) ? $request->query('status') : null;
        $q = trim((string) $request->query('q'));
        $ids = $this->scope->visibleEmployeeIds($user, 'assets.view');

        $assets = Asset::query()->with(['currentAssignment.employee:id,public_id,display_name', 'branch:id,name'])
            ->when(! $manage, fn ($w) => $w->whereHas('currentAssignment', fn ($a) => $ids === null ? $a : $a->whereIn('employee_id', $ids ?: [0])))
            ->when($status, fn ($w, $s) => $w->where('status', $s))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('tag', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('name', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('serial_number', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->orderBy('tag')->paginate(30)->withQueryString();

        return view('tenant.assets.index', [
            'assets' => $assets, 'manage' => $manage, 'status' => $status, 'q' => $q,
            'mine' => $me ? AssetAssignment::query()->with('asset')->where('employee_id', $me->id)->whereNull('returned_on')->get() : collect(),
            'branches' => Branch::query()->orderBy('name')->pluck('name', 'id')->all(),
            'counts' => $manage ? Asset::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status') : collect(),
            'currency' => $this->context->get()->currency,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $asset = Asset::create($this->validated($request));
        app(AuditLogger::class)->log('asset.created', $asset, new: ['tag' => $asset->tag]);

        return redirect()->route('tenant.assets.show', $asset)->with('status', __('assets.saved'));
    }

    public function show(Request $request, Asset $asset): View
    {
        $asset->load(['assignments' => fn ($q) => $q->latest('id'), 'assignments.employee:id,public_id,display_name', 'currentAssignment.employee', 'branch']);
        $holder = $asset->currentAssignment?->employee;
        abort_unless(Gate::allows('assets.manage') || ($holder && $this->scope->canSeeEmployee($request->user(), 'assets.view', $holder)), 403);

        return view('tenant.assets.show', [
            'asset' => $asset, 'manage' => Gate::allows('assets.manage'),
            'employees' => Gate::allows('assets.manage') ? Employee::query()->current()->orderBy('display_name')->pluck('display_name', 'id')->all() : [],
            'branches' => Branch::query()->orderBy('name')->pluck('name', 'id')->all(),
            'isHolder' => $holder && $holder->user_id === $request->user()->id,
        ]);
    }

    public function update(Request $request, Asset $asset): RedirectResponse
    {
        $v = $this->validated($request, $asset);
        if ($asset->status === 'assigned' && $v['status'] !== 'assigned') {
            unset($v['status']); // status changes away from "assigned" happen through a return
        } elseif ($asset->status !== 'assigned' && $v['status'] === 'assigned') {
            $v['status'] = $asset->status;
        }
        $asset->update($v);

        return back()->with('status', __('assets.saved'));
    }

    public function assign(Request $request, Asset $asset): RedirectResponse
    {
        $v = $request->validate([
            'employee_id' => ['required', Rule::exists('employees', 'id')->where('tenant_id', $this->context->id())],
            'assigned_on' => ['required', 'date'], 'expected_return_on' => ['nullable', 'date', 'after_or_equal:assigned_on'], 'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $employee = Employee::query()->with('user')->findOrFail($v['employee_id']);
        $this->assets->assign($asset, $employee, $v['assigned_on'], $v['expected_return_on'] ?? null, $v['notes'] ?? null, $request->user());
        $employee->user?->notify(new InfoNotification('asset_assigned', ['asset' => $asset->name, 'tag' => $asset->tag], route('tenant.assets.index')));

        return back()->with('status', __('assets.assigned'));
    }

    public function return(Request $request, Asset $asset): RedirectResponse
    {
        $v = $request->validate(['returned_on' => ['required', 'date'], 'condition' => ['required', Rule::in(Asset::CONDITIONS)], 'notes' => ['nullable', 'string', 'max:1000']]);
        $this->assets->return($asset, $v['returned_on'], $v['condition'], $v['notes'] ?? null);

        return back()->with('status', __('assets.returned'));
    }

    /** The holder confirms receipt. */
    public function acknowledge(Request $request, int $assignmentId): RedirectResponse
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        AssetAssignment::query()->where('employee_id', $me->id)->whereNull('returned_on')->findOrFail($assignmentId)->forceFill(['acknowledged' => true])->save();

        return back()->with('status', __('assets.acknowledged'));
    }

    private function validated(Request $request, ?Asset $asset = null): array
    {
        $tid = $this->context->id();
        $v = $request->validate([
            'tag' => ['required', 'string', 'max:50', Rule::unique('assets', 'tag')->where('tenant_id', $tid)->ignore($asset?->id)],
            'name' => ['required', 'string', 'max:150'], 'category' => ['nullable', 'string', 'max:100'],
            'brand' => ['nullable', 'string', 'max:100'], 'model' => ['nullable', 'string', 'max:100'], 'serial_number' => ['nullable', 'string', 'max:150'],
            'purchased_on' => ['nullable', 'date'], 'warranty_until' => ['nullable', 'date'],
            'currency' => ['nullable', 'required_with:cost', 'string', 'size:3', 'alpha'], 'cost' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('tenant_id', $tid)],
            'status' => ['nullable', Rule::in(Asset::STATUSES)], 'condition' => ['required', Rule::in(Asset::CONDITIONS)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $cur = isset($v['currency']) ? strtoupper($v['currency']) : null;
        $v['currency'] = $cur;
        $v['cost_minor'] = $cur && ($v['cost'] ?? '') !== '' ? Money::toMinor($v['cost'], $cur) : null;
        unset($v['cost']);
        $v['status'] = $v['status'] ?? ($asset?->status ?? 'available');

        return $v;
    }
}
