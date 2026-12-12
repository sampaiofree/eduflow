<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollment_webhook_purchases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('enrollment_webhook_id')->constrained()->restrictOnDelete();
            $table->char('reference', 64);
            $table->mediumText('data');
            $table->json('results');
            $table->string('status', 16);
            $table->foreignId('notice_enrollment_id')->nullable()->constrained('enrollments')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['enrollment_webhook_id', 'reference'], 'webhook_purchases_reference_unique');
            $table->index(['school_id', 'enrollment_webhook_id', 'status'], 'webhook_purchases_pending_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_webhook_purchases');
    }
};
