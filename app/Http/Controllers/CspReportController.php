<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Receives browser CSP violation reports (application/csp-report or
 * application/reports+json). Logs a compact, size-capped summary — no
 * cookies, no full URLs with query strings.
 */
class CspReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $raw = substr((string) $request->getContent(), 0, 8192);
        $data = json_decode($raw, true);
        $reports = isset($data['csp-report']) ? [$data['csp-report']] : array_map(fn ($r) => $r['body'] ?? [], is_array($data) && array_is_list($data) ? $data : []);
        $strip = fn ($u) => is_string($u) ? mb_substr(strtok($u, '?#') ?: $u, 0, 300) : null;
        foreach (array_slice($reports, 0, 5) as $r) {
            if (! is_array($r)) {
                continue;
            }
            Log::channel(config('hrms.csp.log_channel', config('logging.default')))->warning('CSP violation', [
                'directive' => mb_substr((string) ($r['violated-directive'] ?? $r['effectiveDirective'] ?? ''), 0, 100),
                'blocked' => $strip($r['blocked-uri'] ?? $r['blockedURL'] ?? null),
                'page' => $strip($r['document-uri'] ?? $r['documentURL'] ?? null),
                'disposition' => mb_substr((string) ($r['disposition'] ?? 'enforce'), 0, 20),
            ]);
        }

        return response()->noContent();
    }
}
