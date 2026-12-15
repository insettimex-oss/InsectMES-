<?php

namespace Tests\Feature;

use App\Services\InvoicePortalService;
use App\Services\MercadoLibreIntegrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class InvoicePortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_delivered_order_generates_a_72_hour_invoice_link_and_accepts_fiscal_data(): void
    {
        $accountId = DB::table('marketplace_accounts')->insertGetId([
            'code' => 'ML-invoice-test', 'marketplace' => 'MERCADOLIBRE', 'site_id' => 'MLM',
            'name' => 'Cuenta de facturación', 'seller_id' => 'seller-invoice-test',
            'status' => 'CONNECTED', 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $orderId = DB::table('marketplace_orders')->insertGetId([
            'marketplace_account_id' => $accountId, 'external_order_id' => 'ML-ORDER-INVOICE-1',
            'external_status' => 'delivered', 'sync_status' => 'INVOICED', 'buyer_name' => 'Cliente Prueba',
            'buyer_email' => 'cliente@example.test', 'total_amount' => 199, 'currency' => 'MXN',
            'delivered_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $request = app(InvoicePortalService::class)->createForDeliveredOrder($orderId, now());
        $link = app(InvoicePortalService::class)->link($request);
        $token = Str::afterLast($link, '/');

        $this->get('/factura/ML-ORDER-INVOICE-1/'.$token)->assertOk()->assertSee('Solicita tu factura');
        $this->post('/factura/ML-ORDER-INVOICE-1/'.$token, [
            'rfc' => 'XAXX010101000', 'legal_name' => 'Cliente Prueba', 'tax_regime' => '616',
            'postal_code' => '64000', 'cfdi_use' => 'G03', 'fiscal_email' => 'cliente@example.test',
            'fiscal_phone' => '8180000000', 'notes' => 'Enviar por correo',
        ])->assertOk()->assertSee('Solicitud recibida');

        $this->assertDatabaseHas('marketplace_invoice_requests', [
            'external_order_id' => 'ML-ORDER-INVOICE-1', 'status' => InvoicePortalService::SUBMITTED,
            'rfc' => 'XAXX010101000', 'cfdi_use' => 'G03',
        ]);
    }

    public function test_ready_portal_message_is_sent_through_mercado_libre_post_sale_api(): void
    {
        $accountId = DB::table('marketplace_accounts')->insertGetId([
            'code' => 'ML-message-test', 'marketplace' => 'MERCADOLIBRE', 'site_id' => 'MLM',
            'name' => 'Cuenta de mensajería', 'seller_id' => 'seller-message-test',
            'access_token' => encrypt('access-token-test'), 'refresh_token' => encrypt('refresh-token-test'),
            'token_expires_at' => now()->addHour(), 'status' => 'CONNECTED', 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $orderId = DB::table('marketplace_orders')->insertGetId([
            'marketplace_account_id' => $accountId, 'external_order_id' => 'ML-ORDER-MESSAGE-1',
            'pack_id' => 'ML-PACK-MESSAGE-1', 'external_status' => 'delivered',
            'buyer_name' => 'Cliente Mensaje', 'buyer_email' => 'cliente@example.test',
            'raw_payload' => json_encode(['id' => 'ML-ORDER-MESSAGE-1', 'pack_id' => 'ML-PACK-MESSAGE-1'], JSON_THROW_ON_ERROR),
            'delivered_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $request = app(InvoicePortalService::class)->createForDeliveredOrder($orderId, now());

        Http::fake(function ($httpRequest) {
            if ($httpRequest->method() === 'GET') {
                return Http::response(['conversation_status' => ['path' => '/messages/packs/ML-PACK-MESSAGE-1/sellers/seller-message-test']], 200);
            }

            return Http::response(['id' => 'message-001'], 201);
        });

        $summary = app(MercadoLibreIntegrationService::class)->dispatchInvoicePortalMessages();

        $this->assertSame(1, $summary['messages_sent']);
        $this->assertDatabaseHas('marketplace_invoice_requests', [
            'id' => $request->id, 'message_status' => 'SENT', 'message_external_id' => 'message-001',
        ]);
        Http::assertSent(fn ($httpRequest): bool => $httpRequest->method() === 'POST'
            && str_contains($httpRequest->url(), '/messages/packs/ML-PACK-MESSAGE-1/sellers/seller-message-test')
            && $httpRequest['to']['user_id'] === '3037204279');
    }
}
