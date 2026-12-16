<?php

namespace App\Http\Controllers;

use App\Models\Candidate;
use App\Models\JobOffer;
use App\Models\PrejoinDocument;
use App\Services\Modules\ModuleManager;
use App\Services\Talent\PrejoinService;
use App\Support\Files\SecureFiles;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Candidate pre-joining portal (token link, no account) and the HR side of it. */
class PrejoinController extends Controller
{
    public function __construct(private readonly PrejoinService $prejoin, private readonly TenantContext $context) {}

    private function offer(string $token): JobOffer
    {
        abort_unless(app(ModuleManager::class)->isUsable('recruitment'), 404);

        return $this->prejoin->find($token) ?? abort(404);
    }

    public function show(string $token): View
    {
        $offer = $this->offer($token)->load('application.candidate', 'application.opening', 'prejoinDocuments');

        return view('careers.prejoin', ['offer' => $offer, 'token' => $token, 'settings' => $this->prejoin->settings(),
            'tenant' => $this->context->get()->loadMissing('branding'), 'data' => (array) ($offer->prejoin_data ?? [])]);
    }

    public function save(Request $request, string $token): RedirectResponse
    {
        $offer = $this->offer($token);
        $v = $request->validate([
            'phone' => ['required', 'string', 'max:32', 'regex:/^[0-9 +().-]+$/'], 'personal_email' => ['nullable', 'email', 'max:190'],
            'date_of_birth' => ['required', 'date', 'before:-14 years', 'after:1900-01-01'], 'gender' => ['nullable', Rule::in(\App\Models\Employee::GENDERS)],
            'current_address' => ['required', 'string', 'max:1000'], 'permanent_address' => ['nullable', 'string', 'max:1000'],
            'emergency_name' => ['required', 'string', 'max:120'], 'emergency_relation' => ['nullable', 'string', 'max:60'],
            'emergency_phone' => ['required', 'string', 'max:32', 'regex:/^[0-9 +().-]+$/'],
            'confirm' => ['accepted'],
        ]);
        unset($v['confirm']);
        $this->prejoin->saveDetails($offer, $v, true);

        return back()->with('status', __('prejoin.saved'));
    }

    public function upload(Request $request, string $token): RedirectResponse
    {
        $offer = $this->offer($token);
        $v = $request->validate(['label' => ['required', 'string', 'max:190'], 'file' => ['required', 'file', 'max:10240']]);
        $this->prejoin->upload($offer, $v['label'], $request->file('file'));

        return back()->with('status', __('prejoin.uploaded'));
    }

    public function removeDocument(string $token, int $id): RedirectResponse
    {
        $offer = $this->offer($token);
        $this->prejoin->removeDocument(PrejoinDocument::query()->where('job_offer_id', $offer->id)->findOrFail($id));

        return back()->with('status', __('prejoin.removed'));
    }

    // ---- HR side (recruitment.*) ----

    public function settings(): View
    {
        return view('tenant.recruitment.prejoin-settings', ['settings' => $this->prejoin->settings()]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'documents' => ['nullable', 'string', 'max:2000'], 'instructions' => ['nullable', 'string', 'max:5000'],
            'retention_days' => ['nullable', 'integer', 'between:30,3650'],
        ]);
        $this->prejoin->saveSettings([
            'documents' => array_values(array_unique(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 100), preg_split('/\r?\n/', (string) ($v['documents'] ?? '')))))),
            'instructions' => $v['instructions'] ?? null, 'retention_days' => $v['retention_days'] ?? null,
        ]);

        return back()->with('status', __('prejoin.settings_saved'));
    }

    public function resend(JobOffer $offer): RedirectResponse
    {
        $link = $this->prejoin->invite($offer);

        return back()->with('status', __('prejoin.invited'))->with('share_link', $link);
    }

    public function download(int $id): Response
    {
        $doc = PrejoinDocument::query()->findOrFail($id);
        app(\App\Services\Audit\AuditLogger::class)->log('recruitment.prejoin_document_viewed', $doc->offer);

        return SecureFiles::download($doc->path, $doc->label, true);
    }

    public function erase(Request $request, Candidate $candidate): RedirectResponse
    {
        abort_if($candidate->applications()->whereNotNull('employee_id')->exists(), 422, __('prejoin.errors.hired'));
        $this->prejoin->anonymize($candidate, $request->user());

        return redirect()->route('tenant.recruitment.candidates')->with('status', __('prejoin.erased'));
    }
}
