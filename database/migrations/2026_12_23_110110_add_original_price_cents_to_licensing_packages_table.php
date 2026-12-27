<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('licensing_packages', function (Blueprint $table): void {
            $table->unsignedBigInteger('original_price_cents')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('licensing_packages', function (Blueprint $table): void {
            $table->dropColumn('original_price_cents');
        });
    }
};
