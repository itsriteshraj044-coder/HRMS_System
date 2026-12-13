<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\PaymentCheckout;
use App\Services\Billing\Entitlements;
use App\Services\Billing\Gateways\GatewayRegistry;
use App\Services\Billing\Gateways\PayPalGateway;
use App\Services\Billing\InvoicePdf;
use App\Services\Billing\Pricing;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The workspace's own subscription, usage, invoices and online payment. */
class BillingController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Entitlements $entitlements,
        private readonly GatewayRegistry $gateways,
    ) {}

    public function index(Pricing $pricing): View
    {
        $tenant = $this->context->get();
        $sub = $this->entitlements->currentSubscription($tenant);

        return view('tenant.billing.index', [
            'tenant' => $tenant,
            'subscription' => $sub,
            'periodAmount' => $sub ? $pricing->subscriptionPeriodAmount($sub) : null,
            'usage' => $this->entitlements->usageReport($tenant),
            'invoices' => Invoice::query()->where('status', '!=', Invoice::DRAFT)->latest('id')->paginate(15),
        ]);
    }

    public function show(Invoice $invoice): View
    {
        abort_if($invoice->status === Invoice::DRAFT, 404);
        $invoice->load(['items', 'payments']);

        return view('tenant.billing.invoice', [
            'invoice' => $invoice,
            'gateways' => $invoice->isOpen() ? $this->gateways->enabled() : [],
        ]);
    }

    public function pdf(Invoice $invoice, InvoicePdf $pdf): Response
    {
        abort_if($invoice->status === Invoice::DRAFT, 404);

        return $pdf->download($invoice);
    }

    public function checkout(Request $request, Invoice $invoice): RedirectResponse
    {
        $v = $request->validate(['gateway' => ['required', Rule::in(array_map(fn ($g) => $g->key(), $this->gateways->enabled()))]]);
        abort_unless($invoice->isOpen() && $invoice->balanceMinor() > 0, 422);

        $checkout = $this->gateways->get($v['gateway'])->createCheckout(
            $invoice,
            route('tenant.billing.return', ['invoice' => $invoice, 'gateway' => $v['gateway']]),
        );

        return redirect()->away($checkout->url);
    }

    /**
     * Buyer returns from the gateway. Razorpay/Stripe settle by webhook;
     * PayPal orders are captured here (and the webhook is idempotent).
     */
    public function return(Request $request, Invoice $invoice, string $gateway): RedirectResponse
    {
        if ($gateway === 'paypal' && ($token = $request->query('token'))) {
            $checkout = PaymentCheckout::query()->where('invoice_id', $invoice->id)->where('gateway', 'paypal')->where('external_id', (string) $token)->first();
            $gw = $this->gateways->get('paypal');
            if ($checkout !== null && $gw instanceof PayPalGateway && $gw->isEnabled() && ($capture = $gw->capture($checkout)) !== null) {
                try {
                    $this->gateways->settle('paypal', $checkout->external_id, $capture['payment_id'], $capture['amount_minor'], $capture['currency']);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return redirect()->route('tenant.billing.invoices.show', $invoice)->with('status', $invoice->fresh()->status === Invoice::PAID ? __('billing.payment.thanks') : __('billing.payment.processing'));
    }
}
