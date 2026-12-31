<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->text('pix_code')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('plans')->where('checkout_mode', 'pix')->orWhereNotNull('pix_code')->exists()) {
            throw new RuntimeException('Há planos com Pix. Preserve seus códigos e altere a modalidade antes de reverter a migração.');
        }

        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn('pix_code');
        });
    }
};
