<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers + Content-Security-Policy with a per-request
 * nonce (used by @vite and the Livewire script tag).
 *
 * 'unsafe-eval' is required by Alpine.js (bundled with Livewire) to evaluate
 * x-* expressions; no inline scripts are allowed without the nonce.
 *
 * Violations are reported to /csp-report (logged, rate limited). With
 * HRMS_CSP_REPORT_STRICT=true a second, report-only policy WITHOUT
 * 'unsafe-eval' is sent so operators can measure what a strict policy
 * would block before switching (see SECURITY.md).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $script = ["'self'", "'nonce-{$nonce}'", "'unsafe-eval'"];
        $style = ["'self'", "'unsafe-inline'"];
        $connect = ["'self'"];

        if (Vite::isRunningHot()) {
            $hot = rtrim((string) file_get_contents(public_path('hot')));
            $script[] = $hot;
            $style[] = $hot;
            $connect[] = $hot;
            $connect[] = preg_replace('#^http#', 'ws', $hot);
        }

        $directives = fn (array $script) => [
            "default-src 'self'",
            'script-src '.implode(' ', $script),
            'style-src '.implode(' ', $style),
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            'connect-src '.implode(' ', $connect),
            "frame-ancestors 'none'",
            "form-action 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            'report-uri '.route('csp.report', [], false),
        ];
        $policy = $directives($script);
        if ($request->isSecure()) {
            $policy[] = 'upgrade-insecure-requests';
        }
        $csp = implode('; ', $policy);

        $headers = [
            'Content-Security-Policy' => $csp,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(self), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];

        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }
        if (config('hrms.csp.report_strict')) {
            $headers['Content-Security-Policy-Report-Only'] = implode('; ', $directives(array_values(array_diff($script, ["'unsafe-eval'"]))));
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
