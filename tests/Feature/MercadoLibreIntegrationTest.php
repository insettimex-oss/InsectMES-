<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MercadoLibreIntegrationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MercadoLibreIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config()->set('services.mercadolibre.client_id', 'ml-client-test');
        config()->set('services.mercadolibre.client_secret', 'ml-secret-test');
        config()->set('services.mercadolibre.redirect_uri', 'http://localhost/integrations/mercadolibre/oauth/callback');
        $user = User::query()->where('email', 'ti@insetti.com')->firstOrFail();
        $user->update(['must_change_password' => false]);
        $this->actingAs($user);
    }

    public function test_webhook_is_received_idempotently(): void
    {
        $payload = [
            '_id' => 'ml-event-001',
            'topic' => 'orders_v2',
            'resource' => '/orders/ML-ORDER-1',
            'user_id' => 'seller-001',
        ];

        $this->postJson('/webhooks/mercadolibre', $payload)->assertOk()->assertJson(['received' => true]);
        $this->postJson('/webhooks/mercadolibre', $payload)->assertOk();

        $this->assertDatabaseCount('marketplace_webhook_events', 1);
        $this->assertDatabaseHas('marketplace_webhook_events', [
            'external_event_id' => 'ml-event-001',
            'topic' => 'orders_v2',
            'status' => 'RECEIVED',
        ]);
    }

    public function test_order_sync_creates_customer_and_insectmes_sales_order(): void
    {
        $part = DB::table('parts')->where('active', true)->firstOrFail();
        $accountId = DB::table('marketplace_accounts')->insertGetId([
            'code' => 'ML-seller-001',
            'marketplace' => 'MERCADOLIBRE',
            'site_id' => 'MLM',
            'name' => 'Cuenta de prueba',
            'seller_id' => 'seller-001',
            'access_token' => encrypt('access-token-test'),
            'refresh_token' => encrypt('refresh-token-test'),
            'token_expires_at' => now()->addHour(),
            'status' => 'CONNECTED',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('marketplace_product_links')->insert([
            'marketplace_account_id' => $accountId,
            'external_item_id' => 'ML-ITEM-1',
            'seller_sku' => $part->code,
            'part_id' => $part->id,
            'alegra_item_id' => '70',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('marketplace_webhook_events')->insert([
            'marketplace_account_id' => $accountId,
            'external_event_id' => 'ml-event-002',
            'topic' => 'orders_v2',
            'resource' => '/orders/ML-ORDER-1',
            'external_user_id' => 'seller-001',
            'payload' => json_encode(['topic' => 'orders_v2', 'resource' => '/orders/ML-ORDER-1', 'user_id' => 'seller-001'], JSON_THROW_ON_ERROR),
            'status' => 'RECEIVED',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::fake([
            'https://api.mercadolibre.com/orders/ML-ORDER-1' => Http::response([
                'id' => 'ML-ORDER-1',
                'status' => 'paid',
                'total_amount' => 299.50,
                'currency_id' => 'MXN',
                'buyer' => ['id' => 'buyer-001', 'nickname' => 'comprador-test', 'first_name' => 'Alejandro', 'last_name' => 'Prueba', 'email' => 'buyer@example.test', 'phone' => ['number' => '5550000000']],
                'payments' => [['date_approved' => '2026-12-07T10:00:00.000-06:00']],
                'order_items' => [['item' => ['id' => 'ML-ITEM-1', 'seller_sku' => $part->code, 'title' => $part->description], 'quantity' => 2, 'unit_price' => 149.75]],
            ], 200),
        ]);

        $summary = app(MercadoLibreIntegrationService::class)->processPendingWebhooks();

        $this->assertSame(1, $summary['processed']);
        $this->assertDatabaseHas('marketplace_orders', ['external_order_id' => 'ML-ORDER-1', 'customer_id' => DB::table('customers')->where('code', 'like', 'ML-'.$accountId.'-%')->value('id')]);
        $this->assertDatabaseHas('sales_orders', ['number' => 'ML-ML-ORDER-1']);
        $this->assertDatabaseHas('sales_order_lines', ['ordered_quantity' => 2, 'part_id' => $part->id]);
        $this->assertDatabaseHas('marketplace_webhook_events', ['external_event_id' => 'ml-event-002', 'status' => 'PROCESSED']);
    }
}
