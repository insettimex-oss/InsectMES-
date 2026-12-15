<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_orders', function (Blueprint $table): void {
            $table->string('pack_id', 100)->nullable()->after('external_order_id')->index();
        });

        Schema::table('marketplace_invoice_requests', function (Blueprint $table): void {
            $table->unsignedInteger('message_attempts')->default(0)->after('message_status');
            $table->text('message_last_error')->nullable()->after('message_attempts');
            $table->string('message_external_id', 150)->nullable()->after('message_last_error');
            $table->string('message_path', 500)->nullable()->after('message_external_id');
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_invoice_requests', function (Blueprint $table): void {
            $table->dropColumn(['message_attempts', 'message_last_error', 'message_external_id', 'message_path']);
        });

        Schema::table('marketplace_orders', function (Blueprint $table): void {
            $table->dropColumn('pack_id');
        });
    }
};
