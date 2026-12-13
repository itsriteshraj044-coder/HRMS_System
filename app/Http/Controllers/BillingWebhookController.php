<?php

namespace App\Http\Controllers;

use App\Services\Billing\Gateways\GatewayRegistry;
use App\Services\Billing\Gateways\InvalidWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public gateway webhook endpoint (CSRF-exempt, signature-verified).
 * Duplicate deliveries are acknowledged without re-processing.
 */
class BillingWebhookController extends Controller
{
    public function __invoke(Request $request, string $gateway, GatewayRegistry $registry): JsonResponse
    {
        abort_unless(in_array($gateway, GatewayRegistry::KEYS, true), 404);
        $driver = $registry->get($gateway);
        abort_unless($driver->isEnabled(), 404);

        try {
            $event = $driver->parseWebhook($request);
        } catch (InvalidWebhook $e) {
            return response()->json(['message' => 'Invalid signature.'], 400);
        }

        $status = $registry->handle($driver, $event);

        // Non-2xx on failure so the gateway retries; the event row keeps the error.
        return response()->json(['status' => $status], $status === 'failed' ? 500 : 200);
    }
}
