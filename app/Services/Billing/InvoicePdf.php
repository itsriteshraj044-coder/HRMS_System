<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** Renders invoices with DomPDF (pure PHP, works on shared hosting). */
class InvoicePdf
{
    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing(['items', 'payments']);

        return Pdf::loadView('billing.invoice-pdf', [
            'invoice' => $invoice,
            'seller' => config('billing.seller'),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false])->output();
    }

    public function download(Invoice $invoice): Response
    {
        $name = 'invoice-'.preg_replace('/[^A-Za-z0-9_-]/', '-', $invoice->number ?? 'draft-'.$invoice->id).'.pdf';

        return response($this->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
