<?php

namespace App\Services\Talent;

use App\Models\Candidate;
use App\Models\Document;
use App\Models\Employee;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\PrejoinDocument;
use App\Models\TenantSetting;
use App\Models\User;
use App\Notifications\Talent\PrejoinInviteNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Modules\ModuleManager;
use App\Support\Files\SecureFiles;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pre-joining portal: after a candidate accepts an offer they get a
 * private link (48-char token, SHA-256 stored, valid until 30 days after
 * the joining date) to submit personal details and requested documents.
 * HR sees the submission on the application; hiring copies the details and
 * documents into the new employee record. Also: candidate data retention.
 */
class PrejoinService
{
    public const MAX_DOCUMENTS = 15;

    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    /** @return array{documents:list<string>, instructions:?string, retention_days:?int} */
    public function settings(): array
    {
        $v = (array) (TenantSetting::query()->where('group', 'recruitment')->where('key', 'prejoin')->value('value') ?? []);

        return [
            'documents' => array_values(array_filter((array) ($v['documents'] ?? ['ID proof', 'Address proof', 'Education certificates', 'Passport-size photo']))),
            'instructions' => $v['instructions'] ?? null,
            'retention_days' => isset($v['retention_days']) && $v['retention_days'] !== '' ? (int) $v['retention_days'] : null,
        ];
    }

    public function saveSettings(array $values): void
    {
        $row = TenantSetting::query()->firstOrNew(['group' => 'recruitment', 'key' => 'prejoin']);
        $row->value = array_merge($this->settings(), $values);
        $row->save();
    }

    /** Issue (or re-issue) the portal link and email it. Returns the plain token. */
    public function invite(JobOffer $offer): string
    {
        if ($offer->status !== 'accepted') {
            throw ValidationException::withMessages(['action' => __('prejoin.errors.not_accepted')]);
        }
        $raw = Str::random(48);
        $offer->forceFill(['prejoin_token_hash' => hash('sha256', $raw), 'prejoin_expires_at' => $offer->joining_date->copy()->addDays(30)->endOfDay()])->save();
        $offer->loadMissing('application.candidate', 'application.opening');
        $tenant = $this->context->get();
        Notification::route('mail', $offer->application->candidate->email)->notify(new PrejoinInviteNotification(
            $tenant->name, $offer->application->opening->title, route('tenant.prejoin.show', ['tenant' => $tenant->slug, 'token' => $raw]), $offer->joining_date,
        ));
        $this->audit->log('recruitment.prejoin_invited', $offer);

        return $raw;
    }

    public function find(string $token): ?JobOffer
    {
        if (strlen($token) !== 48) {
            return null;
        }
        $offer = JobOffer::query()->where('prejoin_token_hash', hash('sha256', $token))->where('status', 'accepted')->first();

        // The token is cleared on hire, so only an open, unexpired portal matches.
        return $offer && $offer->prejoin_expires_at?->isFuture() ? $offer : null;
    }

    public function saveDetails(JobOffer $offer, array $data, bool $submit): void
    {
        $offer->forceFill(['prejoin_data' => $data, 'prejoin_submitted_at' => $submit ? now() : $offer->prejoin_submitted_at])->save();
    }

    public function upload(JobOffer $offer, string $label, UploadedFile $file): PrejoinDocument
    {
        if ($offer->prejoinDocuments()->count() >= self::MAX_DOCUMENTS) {
            throw ValidationException::withMessages(['file' => __('prejoin.errors.too_many', ['max' => self::MAX_DOCUMENTS])]);
        }
        $stored = SecureFiles::store($file, 'prejoin', errorKey: 'file');

        return PrejoinDocument::create(['job_offer_id' => $offer->id, 'label' => mb_substr($label, 0, 190), 'path' => $stored['path'], 'mime' => $stored['mime'], 'size' => $stored['size']]);
    }

    public function removeDocument(PrejoinDocument $doc): void
    {
        SecureFiles::delete($doc->path);
        $doc->delete();
    }

    /** Fields from the portal that pre-fill the employee record on hire. */
    public function employeeFields(JobOffer $offer): array
    {
        $d = (array) ($offer->prejoin_data ?? []);

        return array_filter([
            'phone' => $d['phone'] ?? null, 'personal_email' => $d['personal_email'] ?? null, 'date_of_birth' => $d['date_of_birth'] ?? null,
            'gender' => $d['gender'] ?? null, 'current_address' => $d['current_address'] ?? null, 'permanent_address' => $d['permanent_address'] ?? null,
            'emergency_contacts' => ! empty($d['emergency_name']) ? [['name' => $d['emergency_name'], 'relation' => $d['emergency_relation'] ?? null, 'phone' => $d['emergency_phone'] ?? null]] : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** After hire: move uploaded documents into the employee's documents (when the module is on), then close the portal. */
    public function transferToEmployee(JobOffer $offer, Employee $employee, ?User $by): void
    {
        $useDocuments = app(ModuleManager::class)->isUsable('documents');
        foreach ($offer->prejoinDocuments as $doc) {
            if ($useDocuments) {
                Document::create(['employee_id' => $employee->id, 'title' => $doc->label, 'category' => 'id_proof', 'path' => $doc->path, 'mime' => $doc->mime,
                    'size' => $doc->size, 'visible_to_employee' => true, 'uploaded_by_user_id' => $by?->id]);
                $doc->delete();
            }
        }
        $offer->forceFill(['prejoin_token_hash' => null])->save();
    }

    /** Erase a candidate's personal data (résumé, contact details, portal data and files). Keeps anonymous pipeline statistics. */
    public function anonymize(Candidate $candidate, ?User $by): void
    {
        DB::transaction(function () use ($candidate, $by) {
            SecureFiles::delete($candidate->resume_path);
            foreach (JobOffer::query()->whereIn('job_application_id', JobApplication::query()->where('candidate_id', $candidate->id)->select('id'))->with('prejoinDocuments')->get() as $offer) {
                foreach ($offer->prejoinDocuments as $doc) {
                    $this->removeDocument($doc);
                }
                $offer->forceFill(['prejoin_data' => null, 'prejoin_token_hash' => null, 'token_hash' => null, 'terms' => null])->save();
            }
            JobApplication::query()->where('candidate_id', $candidate->id)->update(['cover_letter' => null]);
            $candidate->forceFill([
                'first_name' => __('prejoin.anonymous'), 'last_name' => null, 'email' => 'erased-'.$candidate->public_id.'@invalid.local',
                'phone' => null, 'current_company' => null, 'linkedin_url' => null, 'resume_path' => null, 'notes' => null, 'anonymized_at' => now(),
            ])->save();
            $this->audit->log('recruitment.candidate_erased', $candidate, new: ['by' => $by ? 'user' : 'retention']);
        });
    }

    /**
     * Retention: erase candidates whose applications are all closed (rejected / withdrawn)
     * and who have had no activity for the configured number of days. Hired candidates are kept
     * (their data now lives in the employee record). Returns count erased.
     */
    public function applyRetention(): int
    {
        $days = $this->settings()['retention_days'];
        if (! $days) {
            return 0;
        }
        $cutoff = now()->subDays($days);
        $n = 0;
        $candidates = Candidate::query()->whereNull('anonymized_at')->where('updated_at', '<', $cutoff)
            ->whereDoesntHave('applications', fn ($q) => $q->whereNotIn('stage', ['rejected', 'withdrawn']))
            ->whereDoesntHave('applications', fn ($q) => $q->where('updated_at', '>=', $cutoff))
            ->whereHas('applications')->limit(500)->get();
        foreach ($candidates as $c) {
            $this->anonymize($c, null);
            $n++;
        }

        return $n;
    }
}
