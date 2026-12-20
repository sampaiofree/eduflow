<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            $table->timestamp('smtp_verified_at')->nullable();
            $table->text('licensing_payment_secret')->nullable();
            $table->string('licensing_payment_account', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('schools', fn (Blueprint $table) => $table->dropColumn(['smtp_verified_at', 'licensing_payment_secret', 'licensing_payment_account']));
    }
};
