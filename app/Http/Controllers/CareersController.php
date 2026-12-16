<?php

namespace App\Http\Controllers;

use App\Models\JobOffer;
use App\Models\JobOpening;
use App\Services\Modules\ModuleManager;
use App\Services\Talent\RecruitmentService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public, branded career page per workspace (no sign-in): open public
 * jobs, application form with résumé upload and consent, and the
 * candidate's offer response page (single-use token).
 */
class CareersController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly ModuleManager $modules) {}

    private function guard(): void
    {
        abort_unless($this->modules->isUsable('recruitment'), 404);
    }

    public function index(): View
    {
        $this->guard();

        return view('careers.index', [
            'tenant' => $this->context->get()->loadMissing('branding'),
            'openings' => JobOpening::query()->with(['department:id,name', 'branch:id,name'])->where('status', 'open')->where('is_public', true)
                ->where(fn ($q) => $q->whereNull('closes_on')->orWhereDate('closes_on', '>=', today()))->latest('published_at')->get(),
        ]);
    }

    public function show(string $slug): View
    {
        $this->guard();
        $opening = JobOpening::query()->where('slug', $slug)->where('is_public', true)->where('status', 'open')->firstOrFail();

        return view('careers.show', ['tenant' => $this->context->get()->loadMissing('branding'), 'opening' => $opening]);
    }

    public function apply(Request $request, string $slug, RecruitmentService $recruitment): RedirectResponse
    {
        $this->guard();
        $opening = JobOpening::query()->where('slug', $slug)->where('is_public', true)->firstOrFail();
        // Honeypot: bots fill every field.
        if (filled($request->input('website'))) {
            return redirect()->route('tenant.careers.show', $slug)->with('status', __('careers.thanks'));
        }
        $v = $request->validate([
            'first_name' => ['required', 'string', 'max:100'], 'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190'], 'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +().-]+$/'],
            'current_company' => ['nullable', 'string', 'max:150'], 'linkedin_url' => ['nullable', 'url:https', 'max:255'],
            'cover_letter' => ['nullable', 'string', 'max:5000'],
            'resume' => ['required', 'file', 'max:5120'],
            'consent' => ['accepted'],
        ]);
        $recruitment->apply($opening, $v + ['source' => 'career_page'], $request->file('resume'));

        return redirect()->route('tenant.careers.show', $slug)->with('status', __('careers.thanks'));
    }

    public function offer(string $token): View
    {
        $offer = $this->findOffer($token);

        return view('careers.offer', ['tenant' => $this->context->get()->loadMissing('branding'), 'offer' => $offer?->load('application.opening', 'application.candidate', 'designation'), 'token' => $token]);
    }

    public function respond(Request $request, string $token, RecruitmentService $recruitment): RedirectResponse
    {
        $offer = $this->findOffer($token) ?? abort(404);
        $v = $request->validate(['response' => ['required', 'in:accept,decline']]);
        $prejoinLink = $recruitment->respond($offer, $v['response'] === 'accept');

        // On acceptance the candidate continues straight to the pre-joining portal.
        return $prejoinLink !== null
            ? redirect()->to($prejoinLink)->with('status', __('careers.offer_accepted'))
            : redirect()->route('tenant.careers.index')->with('status', __('careers.offer_declined'));
    }

    private function findOffer(string $token): ?JobOffer
    {
        if (strlen($token) !== 48) {
            return null;
        }

        return JobOffer::query()->where('token_hash', hash('sha256', $token))->where('status', 'sent')->first();
    }
}
