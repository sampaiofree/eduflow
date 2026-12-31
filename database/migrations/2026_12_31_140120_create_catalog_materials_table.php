<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('catalog_materials', function (Blueprint $table) {
            $table->foreignId('licensing_item_id')->primary()->constrained('licensing_items')->cascadeOnDelete();
            $table->string('revision', 64)->nullable();
            $table->string('storage_key', 64)->nullable();
            $table->string('free_ceiling', 16)->nullable();
            $table->json('snapshot')->nullable();
            $table->string('pending_revision', 64)->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->string('failed_revision', 64)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('catalog_materials');
    }
};
