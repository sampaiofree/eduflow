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
        Schema::create('school_storage_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('account_id', 32);
            $table->string('bucket', 63);
            $table->text('access_key_id');
            $table->text('secret_access_key');
            $table->timestamp('verified_at');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['account_id', 'bucket']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('school_storage_settings');
    }
};
