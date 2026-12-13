<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_pages_send_security_headers_and_a_nonce_based_csp(): void
    {
        $this->tenant(['slug' => 'acme']);
        $response = $this->get('/t/acme/login')->assertOk();

        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        preg_match("/'nonce-([^']+)'/", $csp, $m);
        $this->assertNotEmpty($m[1] ?? null);
        // Every <script> tag on the page carries the nonce.
        preg_match_all('/<script\b[^>]*>/i', $response->getContent(), $tags);
        foreach ($tags[0] as $tag) {
            $this->assertStringContainsString('nonce="'.$m[1].'"', $tag, "Script tag without nonce: {$tag}");
        }
    }

    public function test_hsts_only_on_https(): void
    {
        $this->get('http://localhost/')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security');
    }

    public function test_csp_reports_violations_and_optional_strict_report_only_policy(): void
    {
        $res = $this->get('/');
        $this->assertStringContainsString('report-uri /csp-report', $res->headers->get('Content-Security-Policy'));
        $this->assertFalse($res->headers->has('Content-Security-Policy-Report-Only'));

        config(['hrms.csp.report_strict' => true]);
        $strict = $this->get('/')->headers->get('Content-Security-Policy-Report-Only');
        $this->assertNotNull($strict);
        $this->assertStringNotContainsString('unsafe-eval', $strict);

        $logged = [];
        \Illuminate\Support\Facades\Log::shouldReceive('channel')->andReturnSelf();
        \Illuminate\Support\Facades\Log::shouldReceive('warning')->andReturnUsing(function ($msg, $ctx) use (&$logged) { $logged[] = $ctx; });
        $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'],
            json_encode(['csp-report' => ['violated-directive' => 'script-src', 'blocked-uri' => 'https://evil.example/x.js?token=secret', 'document-uri' => 'https://app.test/t/acme?x=1']]))
            ->assertNoContent();
        $this->assertCount(1, $logged);
        $this->assertSame('https://evil.example/x.js', $logged[0]['blocked'], 'Query strings are stripped');
    }
}
