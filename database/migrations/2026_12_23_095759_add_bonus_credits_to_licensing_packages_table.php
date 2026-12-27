<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('licensing_packages', function (Blueprint $table): void {
            $table->unsignedInteger('bonus_credits')->default(0);
            $table->string('sales_badge', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('licensing_packages', function (Blueprint $table): void {
            $table->dropColumn(['bonus_credits', 'sales_badge']);
        });
    }
};
