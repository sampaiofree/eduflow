<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            $table->string('operating_mode', 16)->nullable();
        });

        Schema::table('courses', function (Blueprint $table): void {
            $table->timestamp('first_published_at')->nullable();
        });

        Schema::create('platform_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->foreignId('official_school_id')->nullable()->constrained('schools')->restrictOnDelete();
        });

        DB::table('platform_settings')->insert(['id' => 1, 'official_school_id' => null]);
    }

    public function down(): void
    {
        if (DB::table('platform_settings')->whereNotNull('official_school_id')->exists()
            || DB::table('schools')->whereNotNull('operating_mode')->exists()
            || DB::table('courses')->whereNotNull('first_published_at')->exists()) {
            throw new RuntimeException('Preserve a identidade e modalidades já registradas. Pause as operações pelas configurações de licenciamento.');
        }

        Schema::dropIfExists('platform_settings');
        Schema::table('courses', function (Blueprint $table): void {
            $table->dropColumn('first_published_at');
        });
        Schema::table('schools', function (Blueprint $table): void {
            $table->dropColumn('operating_mode');
        });
    }
};
