<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AttendanceImport;
use App\Models\AttendanceSite;
use App\Models\Branch;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Time\AttendancePolicy;
use App\Services\Time\AttendanceService;
use App\Services\Time\BiometricImporter;
use App\Support\Tenancy\TenantContext;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Punch policy, attendance sites (IP / geofence / QR), QR kiosk, QR punch and biometric import. */
class AttendancePolicyController extends Controller
{
    public function __construct(private readonly AttendancePolicy $policy, private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('tenant.attendance.policy', [
            'settings' => $this->policy->settings(),
            'sites' => AttendanceSite::query()->with('branch:id,name')->orderBy('name')->get(),
            'branches' => Branch::query()->orderBy('name')->pluck('name', 'id')->all(),
            'imports' => AttendanceImport::query()->with('user:id,name')->latest()->limit(10)->get(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'mode' => ['required', Rule::in(AttendancePolicy::MODES)],
            'ot_min_minutes' => ['required', 'integer', 'between:0,600'], 'ot_round_minutes' => ['required', 'integer', 'between:0,120'],
            'ot_round_mode' => ['required', Rule::in(['down', 'nearest', 'up'])],
        ]);
        if ($v['mode'] !== 'open' && ! AttendanceSite::query()->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['mode' => __('attendance.policy.errors.no_sites')]);
        }
        $this->policy->save(array_map(fn ($x) => is_numeric($x) ? (int) $x : $x, $v));
        $this->audit->log('attendance.policy_updated', null, new: $v);

        return back()->with('status', __('attendance.policy.saved'));
    }

    public function storeSite(Request $request): RedirectResponse
    {
        $site = AttendanceSite::create($this->validatedSite($request) + ['qr_secret' => Str::random(40)]);
        $this->audit->log('attendance.site_created', $site, new: ['name' => $site->name]);

        return back()->with('status', __('attendance.policy.site_saved'));
    }

    public function updateSite(Request $request, int $id): RedirectResponse
    {
        $site = AttendanceSite::query()->findOrFail($id);
        $site->update($this->validatedSite($request) + ['is_active' => $request->boolean('is_active')]);
        if ($request->boolean('rotate_qr')) {
            $site->forceFill(['qr_secret' => Str::random(40)])->save();
        }

        return back()->with('status', __('attendance.policy.site_saved'));
    }

    /** Full-screen rotating QR for a reception tablet. */
    public function kiosk(int $id): View
    {
        $site = AttendanceSite::query()->where('is_active', true)->where('qr_enabled', true)->findOrFail($id);
        $code = $this->policy->qrCode($site);
        $url = route('tenant.attendance.qr', ['site' => $site->id, 'code' => $code]);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(360, 1), new SvgImageBackEnd)))->writeString($url);

        return view('tenant.attendance.kiosk', ['site' => $site, 'svg' => $svg, 'refresh' => AttendancePolicy::QR_WINDOW - (now()->getTimestamp() % AttendancePolicy::QR_WINDOW) + 1]);
    }

    /** Employee scanned the kiosk QR: confirm screen (the punch itself is a POST). */
    public function scan(Request $request, RecordScope $scope): View
    {
        $me = $scope->employeeFor($request->user()) ?? abort(404, __('attendance.errors.no_employee'));

        return view('tenant.attendance.scan', ['me' => $me, 'site' => AttendanceSite::query()->where('is_active', true)->findOrFail((int) $request->query('site')),
            'code' => (string) $request->query('code')]);
    }

    public function scanPunch(Request $request, RecordScope $scope, AttendanceService $attendance): RedirectResponse
    {
        $me = $scope->employeeFor($request->user()) ?? abort(404);
        $v = $request->validate(['site' => ['required', 'integer'], 'code' => ['required', 'string', 'max:64']]);
        $record = $attendance->punch($me, $request->ip(), null, ['qr_site' => (int) $v['site'], 'qr_code' => $v['code']]);

        return redirect()->route('tenant.attendance.my')->with('status', $record->check_out_at ? __('attendance.checked_out') : __('attendance.checked_in'));
    }

    public function import(Request $request, BiometricImporter $importer): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:10240']]);
        $file = $request->file('file');
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) ?: '';
        $format = strtolower($file->getClientOriginalExtension()) === 'xlsx' && in_array($mime, ['application/zip', 'application/octet-stream', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], true)
            ? 'xlsx' : (in_array($mime, ['text/plain', 'text/csv', 'application/csv'], true) ? 'csv' : null);
        if ($format === null) {
            throw ValidationException::withMessages(['file' => __('employees.import_errors.format')]);
        }
        $result = $importer->import($file->getRealPath(), $format, $file->getClientOriginalName(), $request->user(), $this->context->get()->timezone);

        return back()->with('status', __('attendance.import.done', ['records' => $result->records, 'skipped' => $result->skipped, 'errors' => count($result->errors ?? [])]));
    }

    private function validatedSite(Request $request): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('tenant_id', $this->context->id())],
            'latitude' => ['nullable', 'required_with:longitude,radius_m', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'radius_m' => ['nullable', 'required_with:latitude', 'integer', 'between:20,5000'],
            'ip_ranges' => ['nullable', 'string', 'max:2000'],
        ]);
        $ranges = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) ($v['ip_ranges'] ?? '')))));
        foreach ($ranges as $r) {
            [$ip, $bits] = array_pad(explode('/', $r, 2), 2, null);
            $okIp = filter_var($ip, FILTER_VALIDATE_IP) !== false;
            $okBits = $bits === null || (ctype_digit($bits) && (int) $bits <= (str_contains($ip, ':') ? 128 : 32));
            if (! $okIp || ! $okBits) {
                throw ValidationException::withMessages(['ip_ranges' => __('attendance.policy.errors.ip', ['value' => $r])]);
            }
        }
        $v['ip_ranges'] = $ranges ?: null;
        $v['qr_enabled'] = $request->boolean('qr_enabled');

        return $v;
    }
}
