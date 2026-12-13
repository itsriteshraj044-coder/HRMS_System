<?php

namespace Tests\Feature\Talent;

use App\Models\Candidate;
use App\Models\Document;
use App\Models\Employee;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\JobOpening;
use App\Notifications\Talent\OfferLetterNotification;
use App\Notifications\Talent\PrejoinInviteNotification;
use App\Services\Modules\ModuleManager;
use App\Services\Talent\PrejoinService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class PrejoinTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('id.pdf', "%PDF-1.4\n%%EOF");
    }

    private function acceptedOffer(): array
    {
        Notification::fake();
        Storage::fake(config('hrms.tenant_disk'));
        $result = $this->provision(['slug' => 'acme', 'currency' => 'INR']);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, ['recruitment', 'onboarding', 'documents']);
        $owner = $this->owner($result);
        $opening = $this->asTenant($tenant, fn () => JobOpening::create(['title' => 'Analyst', 'slug' => 'analyst', 'employment_type' => 'full_time', 'description' => 'x', 'status' => 'open', 'currency' => 'INR']));
        $this->actingAsMember($owner, $tenant)->post('/t/acme/recruitment/candidates', ['job_opening_id' => $opening->id, 'first_name' => 'Nina', 'email' => 'nina@example.test', 'source' => 'referral']);
        $app = $this->asTenant($tenant, fn () => JobApplication::firstOrFail());
        $this->post("/t/acme/recruitment/applications/{$app->public_id}/offers", ['currency' => 'INR', 'annual_salary' => '600000', 'joining_date' => today()->addWeeks(2)->toDateString(),
            'expires_on' => today()->addWeek()->toDateString(), 'send' => '1']);
        $offerUrl = null;
        Notification::assertSentOnDemand(OfferLetterNotification::class, function ($n) use (&$offerUrl) { $offerUrl = $n->url; return true; });
        auth()->logout();
        $this->post('/t/acme/offers/'.basename(parse_url($offerUrl, PHP_URL_PATH)), ['response' => 'accept'])->assertRedirect();
        $url = null;
        Notification::assertSentOnDemand(PrejoinInviteNotification::class, function ($n, $channels, $notifiable) use (&$url) {
            $url = $n->url;

            return $notifiable->routes['mail'] === 'nina@example.test';
        });

        return [$tenant, $owner, $app, basename(parse_url($url, PHP_URL_PATH))];
    }

    public function test_candidate_portal_details_documents_and_hire_transfer(): void
    {
        [$tenant, $owner, $app, $token] = $this->acceptedOffer();
        $this->get('/t/acme/joining/'.str_repeat('x', 48))->assertNotFound();
        $this->get('/t/acme/joining/'.$token)->assertOk()->assertSee('Nina');
        $this->post('/t/acme/joining/'.$token, ['phone' => '98765 43210', 'date_of_birth' => '1998-04-02', 'current_address' => 'MG Road', 'emergency_name' => 'Ravi', 'emergency_phone' => '12345'])
            ->assertSessionHasErrors('confirm');
        $this->post('/t/acme/joining/'.$token, ['phone' => '98765 43210', 'date_of_birth' => '1998-04-02', 'gender' => 'female', 'current_address' => 'MG Road',
            'emergency_name' => 'Ravi', 'emergency_relation' => 'Brother', 'emergency_phone' => '12345', 'confirm' => '1'])->assertSessionHasNoErrors();
        $this->post('/t/acme/joining/'.$token.'/documents', ['label' => 'ID proof', 'file' => UploadedFile::fake()->createWithContent('x.pdf', '<?php')])->assertSessionHasErrors('file');
        $this->post('/t/acme/joining/'.$token.'/documents', ['label' => 'ID proof', 'file' => $this->pdf()])->assertSessionHasNoErrors();
        $offer = $this->asTenant($tenant, fn () => JobOffer::firstOrFail());
        $this->assertNotNull($offer->prejoin_submitted_at);
        $this->assertSame('MG Road', $offer->prejoin_data['current_address']);
        $this->assertStringNotContainsString('MG Road', (string) \DB::table('job_offers')->value('prejoin_data'), 'Stored encrypted');

        $this->actingAsMember($owner, $tenant)->get("/t/acme/recruitment/applications/{$app->public_id}")->assertOk()->assertSee('MG Road')->assertSee('ID proof');
        $this->post("/t/acme/recruitment/applications/{$app->public_id}/hire")->assertRedirect();
        $emp = $this->asTenant($tenant, fn () => Employee::where('first_name', 'Nina')->firstOrFail());
        $this->assertSame('98765 43210', $emp->phone);
        $this->assertSame('1998-04-02', $emp->date_of_birth->toDateString());
        $this->assertSame('Ravi', $emp->emergency_contacts[0]['name']);
        $this->assertSame(1, $this->asTenant($tenant, fn () => Document::where('employee_id', $emp->id)->count()), 'Uploads moved into employee documents');

        auth()->logout();
        $this->get('/t/acme/joining/'.$token)->assertNotFound();
    }

    public function test_retention_and_manual_erasure(): void
    {
        Notification::fake();
        Storage::fake(config('hrms.tenant_disk'));
        $result = $this->provision(['slug' => 'acme']);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, ['recruitment']);
        $owner = $this->owner($result);
        $opening = $this->asTenant($tenant, fn () => JobOpening::create(['title' => 'Dev', 'slug' => 'dev', 'employment_type' => 'full_time', 'description' => 'x', 'status' => 'open']));
        $this->post('/t/acme/careers/dev/apply', ['first_name' => 'Old', 'email' => 'old@example.test', 'consent' => '1', 'resume' => $this->pdf()]);
        $this->post('/t/acme/careers/dev/apply', ['first_name' => 'Fresh', 'email' => 'fresh@example.test', 'consent' => '1', 'resume' => $this->pdf()]);
        $old = $this->asTenant($tenant, fn () => Candidate::where('first_name', 'Old')->firstOrFail());
        $resume = $old->resume_path;
        $this->asTenant($tenant, fn () => JobApplication::query()->where('candidate_id', $old->id)->update(['stage' => 'rejected']));

        $this->actingAsMember($owner, $tenant)->put('/t/acme/recruitment/settings', ['documents' => "PAN\nAadhaar", 'retention_days' => 180])->assertSessionHasNoErrors();
        $this->assertSame(['PAN', 'Aadhaar'], $this->asTenant($tenant, fn () => app(PrejoinService::class)->settings()['documents']));

        $this->travel(200)->days();
        $this->asTenant($tenant, fn () => JobApplication::query()->whereHas('candidate', fn ($q) => $q->where('first_name', 'Fresh'))->update(['updated_at' => now()]));
        Artisan::call('hrms:recruitment-retention');
        $old->refresh();
        $this->assertNotNull($old->anonymized_at);
        $this->assertNull($old->resume_path);
        Storage::disk(config('hrms.tenant_disk'))->assertMissing($resume);
        $this->assertNull($this->asTenant($tenant, fn () => Candidate::where('first_name', 'Fresh')->value('anonymized_at')), 'Open applications are kept');

        $fresh = $this->asTenant($tenant, fn () => Candidate::where('first_name', 'Fresh')->firstOrFail());
        $this->post("/t/acme/recruitment/candidates/{$fresh->public_id}/erase")->assertRedirect('/t/acme/recruitment/candidates');
        $this->assertSame(__('prejoin.anonymous'), $fresh->fresh()->first_name);
    }
}
