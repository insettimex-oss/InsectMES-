<?php

namespace App\Http\Controllers;

use App\Services\InvoicePortalService;
use App\Services\MercadoLibreIntegrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class InvoicePortalController extends Controller
{
    public function __construct(
        private readonly InvoicePortalService $portal,
        private readonly MercadoLibreIntegrationService $mercadoLibre,
    ) {}

    public function show(string $orderId, string $token): View
    {
        $request = $this->portal->findByToken($orderId, $token);
        abort_unless($request, 404);

        return view('invoice-portal.request', [
            'request' => $request,
            'orderId' => $orderId,
            'token' => $token,
            'expiresAt' => Carbon::parse($request->expires_at)->timezone(config('app.timezone')),
        ]);
    }

    public function submit(Request $httpRequest, string $orderId, string $token): View|RedirectResponse
    {
        $invoiceRequest = $this->portal->findByToken($orderId, $token);
        abort_unless($invoiceRequest, 404);

        $data = $httpRequest->validate([
            'rfc' => ['required', 'string', 'min:12', 'max:13', 'regex:/^[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}$/i'],
            'legal_name' => ['required', 'string', 'max:160'],
            'tax_regime' => ['required', 'string', 'max:10'],
            'postal_code' => ['required', 'digits:5'],
            'cfdi_use' => ['required', 'string', 'max:10'],
            'fiscal_email' => ['required', 'email', 'max:160'],
            'fiscal_phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $saved = $this->portal->submit($invoiceRequest, $data);
        } catch (\RuntimeException $exception) {
            return view('invoice-portal.request', [
                'request' => (object) array_merge((array) $invoiceRequest, ['status' => InvoicePortalService::EXPIRED]),
                'orderId' => $orderId,
                'token' => $token,
                'expiresAt' => Carbon::parse($invoiceRequest->expires_at)->timezone(config('app.timezone')),
                'error' => $exception->getMessage(),
            ]);
        }

        $this->mercadoLibre->queueInvoiceForInvoiceRequest($saved);

        return view('invoice-portal.success', [
            'request' => $saved,
            'orderId' => $orderId,
        ]);
    }

    public function reactivate(Request $request, int $invoiceRequest): RedirectResponse
    {
        $row = DB::table('marketplace_invoice_requests')->where('id', $invoiceRequest)->firstOrFail();
        $this->portal->createForDeliveredOrder((int) $row->marketplace_order_id, $row->delivered_at ? Carbon::parse($row->delivered_at) : null, true);

        return back()->with('toast', ['type' => 'success', 'message' => 'El enlace de factura se reactivó por 72 horas y el mensaje quedó listo para reenviarse.']);
    }
}
