<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\PaymentGatewayEvent;
use App\Models\TaxRate;
use App\Models\Tenant;
use App\Services\Billing\InvoicePdf;
use App\Services\Billing\InvoiceService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class InvoiceController extends Controller
{
    public function __construct(private readonly InvoiceService $invoices) {}

    public function index(Request $request): View
    {
        $f = $request->validate([
            'status' => ['nullable', Rule::in([Invoice::DRAFT, Invoice::ISSUED, Invoice::PARTIALLY_PAID, Invoice::PAID, Invoice::VOID, 'overdue'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $invoices = Invoice::withoutTenancy()->with('tenant:id,name,slug')
            ->when($f['status'] ?? null, function ($q, $s) {
                $s === 'overdue'
                    ? $q->whereIn('status', Invoice::OPEN)->whereDate('due_date', '<', now()->toDateString())
                    : $q->where('status', $s);
            })
            ->when($f['q'] ?? null, function ($q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn ($w) => $w->where('number', 'like', $like)->orWhereHas('tenant', fn ($t) => $t->where('name', 'like', $like)->orWhere('slug', 'like', $like)));
            })
            ->latest('id')->paginate(25)->withQueryString();

        return view('platform.billing.invoices.index', ['invoices' => $invoices, 'filters' => $f]);
    }

    public function create(Tenant $tenant): View
    {
        return view('platform.billing.invoices.create', [
            'tenant' => $tenant,
            'taxRates' => TaxRate::query()->where('is_active', true)->orderBy('name')->get(),
            'defaultTax' => TaxRate::forCountry($tenant->country_code),
        ]);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $v = $request->validate([
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.type' => ['required', Rule::in(InvoiceItem::MANUAL_TYPES)],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit_price' => ['required', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
            'tax_rate_id' => ['nullable', 'string'],
            'coupon' => ['nullable', 'string', 'max:40'],
            'due_days' => ['nullable', 'integer', 'min:0', 'max:180'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'issue' => ['nullable', 'boolean'],
        ]);
        $currency = strtoupper($v['currency']);
        $items = array_map(fn ($i) => [
            'type' => $i['type'],
            'description' => $i['description'],
            'quantity' => (int) $i['quantity'],
            'unit_minor' => Money::toMinor($i['unit_price'], $currency),
        ], array_values($v['items']));

        $options = [
            'currency' => $currency,
            'kind' => 'manual',
            'notes' => $v['notes'] ?? null,
            'due_days' => $v['due_days'] ?? null,
            'issue' => $request->boolean('issue'),
        ];
        $taxChoice = $v['tax_rate_id'] ?? 'auto';
        if ($taxChoice === 'none') {
            $options['no_tax'] = true;
        } elseif ($taxChoice !== 'auto' && $taxChoice !== '') {
            $options['tax_rate'] = TaxRate::where('is_active', true)->find($taxChoice)
                ?? throw ValidationException::withMessages(['tax_rate_id' => __('validation.exists', ['attribute' => 'tax'])]);
        }
        if (! blank($v['coupon'] ?? null)) {
            $options['coupon'] = Coupon::where('code', strtoupper(trim($v['coupon'])))->first()
                ?? throw ValidationException::withMessages(['coupon' => __('billing.coupon.unknown')]);
        }

        $invoice = $this->invoices->create($tenant, $items, $options);

        return redirect()->route('platform.invoices.show', $invoice)->with('status', __('billing.invoice.created'));
    }

    public function show(Invoice $invoice): View
    {
        $invoice->load(['items', 'payments.recordedBy', 'tenant']);

        return view('platform.billing.invoices.show', ['invoice' => $invoice]);
    }

    public function issue(Invoice $invoice): RedirectResponse
    {
        $this->invoices->issue($invoice);

        return back()->with('status', __('billing.invoice.issued_ok'));
    }

    public function void(Request $request, Invoice $invoice): RedirectResponse
    {
        $v = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->invoices->void($invoice, $v['reason']);

        return back()->with('status', __('billing.invoice.voided'));
    }

    public function recordPayment(Request $request, Invoice $invoice): RedirectResponse
    {
        $v = $request->validate([
            'method' => ['required', Rule::in(Payment::MANUAL_METHODS)],
            'amount' => ['required', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
            'paid_at' => ['required', 'date', 'before_or_equal:now'],
            'reference' => ['nullable', 'string', 'max:191'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->invoices->recordPayment($invoice, [
            'method' => $v['method'],
            'amount_minor' => Money::toMinor($v['amount'], $invoice->currency),
            'paid_at' => $v['paid_at'],
            'reference' => $v['reference'] ?? null,
            'notes' => $v['notes'] ?? null,
            'admin' => $request->user('platform'),
        ]);

        return back()->with('status', __('billing.payment.recorded'));
    }

    public function pdf(Invoice $invoice, InvoicePdf $pdf): Response
    {
        return $pdf->download($invoice);
    }

    public function events(): View
    {
        return view('platform.billing.events', ['events' => PaymentGatewayEvent::query()->latest('id')->paginate(50)]);
    }
}
