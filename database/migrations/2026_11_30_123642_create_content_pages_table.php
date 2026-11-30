<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('contents', function (Blueprint $table): void {
            $table->string('material_format', 8)->nullable();
            $table->unique(['id', 'school_id']);
        });
        DB::table('contents')->where('type', 'pdf')->where('access_level', '!=', 'paid')->update(['material_format' => 'pdf']);

        Schema::create('content_pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id');
            $table->foreignId('content_id');
            $table->string('image_path')->unique();
            $table->string('thumbnail_path')->index();
            $table->string('original_filename');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->unsignedInteger('sort_order');
            $table->timestamps();
            $table->index(['content_id', 'sort_order', 'id']);
            $table->foreign(['content_id', 'school_id'])->references(['id', 'school_id'])->on('contents')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('content_pages');
        Schema::table('contents', function (Blueprint $table): void {
            $table->dropUnique(['id', 'school_id']);
            $table->dropColumn('material_format');
        });
    }
};
