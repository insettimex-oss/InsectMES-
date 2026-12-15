<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_invoice_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketplace_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_order_id', 100)->index();
            $table->string('buyer_name')->nullable();
            $table->string('buyer_email')->nullable();
            $table->string('status', 30)->default('OPEN')->index();
            $table->string('message_status', 30)->default('READY')->index();
            $table->text('token_hash')->unique();
            $table->text('token_ciphertext');
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reactivated_at')->nullable();
            $table->timestamp('message_sent_at')->nullable();
            $table->string('rfc', 13)->nullable();
            $table->string('legal_name')->nullable();
            $table->string('tax_regime', 10)->nullable();
            $table->string('postal_code', 5)->nullable();
            $table->string('cfdi_use', 10)->nullable();
            $table->string('fiscal_email')->nullable();
            $table->string('fiscal_phone', 40)->nullable();
            $table->text('notes')->nullable();
            $table->text('message_text')->nullable();
            $table->json('submitted_payload')->nullable();
            $table->timestamps();

            $table->index(['external_order_id', 'status'], 'invoice_request_order_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_invoice_requests');
    }
};
