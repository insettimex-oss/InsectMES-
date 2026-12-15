<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('marketplace', 30)->default('MERCADOLIBRE');
            $table->string('site_id', 20)->default('MLM');
            $table->string('name');
            $table->string('seller_id', 80)->nullable()->index();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->string('scope')->nullable();
            $table->string('status', 30)->default('PENDING_AUTH')->index();
            $table->string('last_error')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('marketplace_customer_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketplace_account_id')->constrained()->cascadeOnDelete();
            $table->string('external_customer_id', 100);
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('alegra_contact_id', 100)->nullable();
            $table->timestamps();
            $table->unique(['marketplace_account_id', 'external_customer_id'], 'marketplace_customer_link_unique');
        });

        Schema::create('marketplace_product_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketplace_account_id')->constrained()->cascadeOnDelete();
            $table->string('external_item_id', 100);
            $table->string('seller_sku', 120)->nullable();
            $table->foreignId('part_id')->nullable()->constrained()->nullOnDelete();
            $table->string('alegra_item_id', 100)->nullable();
            $table->timestamps();
            $table->unique(['marketplace_account_id', 'external_item_id'], 'marketplace_product_link_unique');
            $table->index(['marketplace_account_id', 'seller_sku']);
        });

        Schema::create('marketplace_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketplace_account_id')->constrained()->cascadeOnDelete();
            $table->string('external_order_id', 100);
            $table->string('external_status', 50)->nullable()->index();
            $table->string('sync_status', 40)->default('RECEIVED')->index();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_buyer_id', 100)->nullable()->index();
            $table->string('buyer_nickname')->nullable();
            $table->string('buyer_name')->nullable();
            $table->string('buyer_email')->nullable();
            $table->string('buyer_phone', 80)->nullable();
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->string('currency', 10)->default('MXN');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('alegra_contact_id', 100)->nullable();
            $table->string('alegra_invoice_id', 100)->nullable()->index();
            $table->string('alegra_invoice_status', 40)->nullable();
            $table->string('last_error')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['marketplace_account_id', 'external_order_id'], 'marketplace_order_unique');
        });

        Schema::create('marketplace_order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketplace_order_id')->constrained()->cascadeOnDelete();
            $table->string('external_item_id', 100);
            $table->string('seller_sku', 120)->nullable()->index();
            $table->string('title')->nullable();
            $table->decimal('quantity', 14, 4)->default(0);
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->string('currency', 10)->default('MXN');
            $table->foreignId('part_id')->nullable()->constrained()->nullOnDelete();
            $table->string('alegra_item_id', 100)->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();
        });

        Schema::create('marketplace_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketplace_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_event_id', 150)->unique();
            $table->string('topic', 80)->index();
            $table->string('resource', 250);
            $table->string('external_user_id', 100)->nullable();
            $table->string('status', 30)->default('RECEIVED')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->json('payload');
            $table->text('last_error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_webhook_events');
        Schema::dropIfExists('marketplace_order_items');
        Schema::dropIfExists('marketplace_orders');
        Schema::dropIfExists('marketplace_product_links');
        Schema::dropIfExists('marketplace_customer_links');
        Schema::dropIfExists('marketplace_accounts');
    }
};
