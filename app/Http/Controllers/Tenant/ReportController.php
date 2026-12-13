<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Department;
use App\Models\SavedReport;
use App\Services\Hr\EmployeeImporter;
use App\Services\Reporting\ReportService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports, private readonly TenantContext $context) {}

    public function dashboard(Request $request): View
    {
        return view('tenant.reports.dashboard', ['a' => $this->reports->analytics($request->user(), $this->context->get()->timezone)]);
    }

    public function index(Request $request): View
    {
        return view('tenant.reports.index', [
            'catalogue' => $this->reports->catalogue($request->user()),
            'saved' => SavedReport::query()->where(fn ($q) => $q->where('user_id', $request->user()->id)->orWhere('is_shared', true))->orderBy('name')->get(),
        ]);
    }

    public function show(Request $request, string $key): View|StreamedResponse
    {
        $from = $this->date($request->query('from')) ?? today()->startOfYear();
        $to = $this->date($request->query('to')) ?? today();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $filters = ['from' => $from, 'to' => $to, 'by' => (string) $request->query('by', 'department')];
        $result = $this->reports->run($key, $request->user(), $filters);
        if ($request->query('format') === 'csv') {
            abort_unless(Gate::allows('reports.export'), 403);

            return $this->csv($key.'-'.now()->format('Ymd'), $result);
        }

        return view('tenant.reports.show', ['key' => $key, 'result' => $result, 'filters' => $filters, 'dimensions' => ReportService::DIMENSIONS]);
    }

    public function builder(Request $request): View|StreamedResponse
    {
        $saved = $request->query('saved') ? SavedReport::query()->where(fn ($q) => $q->where('user_id', $request->user()->id)->orWhere('is_shared', true))->findOrFail($request->query('saved')) : null;
        $config = $saved?->config ?? [
            'columns' => (array) $request->query('columns', ['employee_code', 'display_name', 'department', 'designation', 'date_of_joining']),
            'status' => in_array($request->query('status'), ['current', 'exited', 'all'], true) ? $request->query('status') : 'current',
            'department_id' => $request->query('department_id') ? (int) $request->query('department_id') : null,
            'branch_id' => $request->query('branch_id') ? (int) $request->query('branch_id') : null,
        ];
        $result = $this->reports->builder($request->user(), $config);
        if ($request->query('format') === 'csv') {
            abort_unless(Gate::allows('reports.export'), 403);

            return $this->csv(($saved?->name ? \Illuminate\Support\Str::slug($saved->name) : 'employees').'-'.now()->format('Ymd'), $result);
        }

        return view('tenant.reports.builder', [
            'result' => $result, 'config' => $config, 'saved' => $saved, 'columns' => $this->reports->builderColumns(),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id')->all(), 'branches' => Branch::query()->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $tid = $this->context->id();
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'columns' => ['required', 'array', 'max:40'], 'columns.*' => ['string', Rule::in(array_keys($this->reports->builderColumns()))],
            'status' => ['required', Rule::in(['current', 'exited', 'all'])],
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('tenant_id', $tid)], 'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('tenant_id', $tid)],
        ]);
        $r = SavedReport::create(['user_id' => $request->user()->id, 'name' => $v['name'], 'is_shared' => $request->boolean('is_shared') && Gate::allows('reports.manage'),
            'config' => ['columns' => array_values($v['columns']), 'status' => $v['status'], 'department_id' => $v['department_id'] ?? null, 'branch_id' => $v['branch_id'] ?? null]]);

        return redirect()->route('tenant.reports.builder', ['saved' => $r->id])->with('status', __('reports.saved'));
    }

    public function destroySaved(Request $request, int $id): RedirectResponse
    {
        $r = SavedReport::query()->findOrFail($id);
        abort_unless($r->user_id === $request->user()->id || Gate::allows('reports.manage'), 403);
        $r->delete();

        return redirect()->route('tenant.reports.index')->with('status', __('reports.deleted'));
    }

    private function csv(string $name, array $result): StreamedResponse
    {
        return response()->streamDownload(function () use ($result) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_map([EmployeeImporter::class, 'csvSafe'], $result['columns']));
            foreach ($result['rows'] as $row) {
                fputcsv($out, array_map(fn ($v) => EmployeeImporter::csvSafe((string) $v), $row));
            }
            fclose($out);
        }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function date(mixed $v): ?Carbon
    {
        if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d', $v)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
