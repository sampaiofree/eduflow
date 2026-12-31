<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_registrations', function (Blueprint $table): void {
            $table->string('whatsapp', 15)->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->unsignedTinyInteger('code_attempts')->default(0);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->string('whatsapp', 15)->nullable();
            $table->timestamp('whatsapp_verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['whatsapp', 'whatsapp_verified_at']));
        Schema::table('partner_registrations', fn (Blueprint $table) => $table->dropColumn(['whatsapp', 'email_verified_at', 'code_attempts']));
    }
};
