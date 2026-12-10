<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollment_webhooks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->char('key_hash', 64)->unique();
            $table->text('key');
            $table->boolean('enabled')->default(false);
            $table->json('mapping')->nullable();
            $table->timestamp('mapping_validated_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('testing_until')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('payment_offer_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $code = $table->string('external_offer_id');
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                $code->collation('utf8mb4_bin');
            }
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['school_id', 'external_offer_id']);
        });
        Schema::table('enrollments', function (Blueprint $table): void {
            $table->foreignId('enrollment_webhook_id')->nullable()->constrained()->restrictOnDelete();
            $code = $table->string('external_offer_id')->nullable();
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                $code->collation('utf8mb4_bin');
            }
            $table->index(['school_id', 'external_offer_id']);
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table): void {
            $table->dropForeign(['enrollment_webhook_id']);
            $table->dropIndex(['school_id', 'external_offer_id']);
            $table->dropColumn(['enrollment_webhook_id', 'external_offer_id']);
        });
        Schema::dropIfExists('payment_offer_mappings');
        Schema::dropIfExists('enrollment_webhooks');
    }
};
