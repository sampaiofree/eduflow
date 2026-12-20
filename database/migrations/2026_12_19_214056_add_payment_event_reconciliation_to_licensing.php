<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('licensing_events', function (Blueprint $table): void {
            $table->text('payload')->nullable();
            $table->foreignId('webhook_id')->nullable()->constrained('enrollment_webhooks')->restrictOnDelete();
        });
        Schema::create('licensing_order_reversals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('licensing_orders')->restrictOnDelete();
            $table->string('item_key', 64);
            $table->string('product_code', 255)->nullable();
            $table->string('offer_code', 255);
            $table->unsignedBigInteger('amount_cents');
            $table->timestamp('received_at');
            $table->unique(['order_id', 'item_key'], 'lic_reversal_item_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('licensing_events')->exists() || DB::table('licensing_order_reversals')->exists()) {
            throw new RuntimeException('Preserve os eventos financeiros de licenciamento.');
        }
        Schema::dropIfExists('licensing_order_reversals');
        Schema::table('licensing_events', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('webhook_id');
            $table->dropColumn('payload');
        });
    }
};
