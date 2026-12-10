<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificates', function (Blueprint $table): void {
            $table->boolean('issue_enabled')->default(false);
            $table->string('template_front_path')->nullable();
            $table->string('template_back_path')->nullable();
            $table->json('layout_map')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('certificates', function (Blueprint $table): void {
            $table->dropColumn(['issue_enabled', 'template_front_path', 'template_back_path', 'layout_map']);
        });
    }
};
