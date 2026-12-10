<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            $table->char('enrollment_api_token_hash', 64)->nullable()->unique();
        });
        Schema::table('enrollments', function (Blueprint $table): void {
            $table->char('external_payload_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table): void {
            $table->dropColumn('external_payload_hash');
        });
        Schema::table('schools', function (Blueprint $table): void {
            $table->dropUnique(['enrollment_api_token_hash']);
            $table->dropColumn('enrollment_api_token_hash');
        });
    }
};
