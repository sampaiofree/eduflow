<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['enrollment_webhooks', 'enrollment_webhook_purchases'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->string('identification_strategy', 32)->default('offer_only');
            });
        }
        foreach (['payment_offer_mappings', 'enrollments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $product = $table->string('external_product_id')->nullable();
                if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                    $product->collation('utf8mb4_bin');
                }
            });
        }
        Schema::table('payment_offer_mappings', function (Blueprint $table): void {
            $legacy = $table->string('legacy_offer_id')->nullable()->virtualAs('CASE WHEN external_product_id IS NULL THEN external_offer_id ELSE NULL END');
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                $legacy->collation('utf8mb4_bin');
            }
            $table->unique(['school_id', 'external_product_id', 'external_offer_id'], 'payment_offers_product_unique');
            $table->unique(['school_id', 'legacy_offer_id'], 'payment_offers_legacy_unique');
        });
        Schema::table('payment_offer_mappings', function (Blueprint $table): void {
            $table->dropUnique(['school_id', 'external_offer_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('payment_offer_mappings')->whereNotNull('external_product_id')->exists()
            || DB::table('enrollments')->whereNotNull('external_product_id')->exists()
            || DB::table('enrollment_webhook_purchases')->where('identification_strategy', 'product_offer')->exists()
            || DB::table('enrollment_webhooks')->where('identification_strategy', 'product_offer')->exists()) {
            throw new RuntimeException('A identificação composta já está em uso. Preserve os dados e aplique uma migration corretiva.');
        }
        Schema::table('payment_offer_mappings', function (Blueprint $table): void {
            $table->unique(['school_id', 'external_offer_id']);
            $table->dropUnique('payment_offers_product_unique');
            $table->dropUnique('payment_offers_legacy_unique');
            $table->dropColumn('legacy_offer_id');
        });
        foreach (['payment_offer_mappings', 'enrollments'] as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn('external_product_id'));
        }
        foreach (['enrollment_webhooks', 'enrollment_webhook_purchases'] as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn('identification_strategy'));
        }
    }
};
