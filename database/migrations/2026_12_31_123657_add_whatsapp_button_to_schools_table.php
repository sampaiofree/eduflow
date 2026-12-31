<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            $table->boolean('whatsapp_button_enabled')->default(false);
            $table->json('whatsapp_button_pages')->nullable();
            $table->unsignedSmallInteger('whatsapp_button_delay')->default(0);
            $table->string('whatsapp_button_message', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            $table->dropColumn(['whatsapp_button_enabled', 'whatsapp_button_pages', 'whatsapp_button_delay', 'whatsapp_button_message']);
        });
    }
};
