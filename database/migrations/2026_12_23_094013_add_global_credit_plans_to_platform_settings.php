<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->json('credit_plans')->nullable();
        });
        Schema::table('licensing_packages', function (Blueprint $table): void {
            $table->boolean('global_credits')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('licensing_packages', function (Blueprint $table): void {
            $table->dropColumn('global_credits');
        });
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->dropColumn('credit_plans');
        });
    }
};
