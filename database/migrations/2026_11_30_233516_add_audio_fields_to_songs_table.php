<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('songs', function (Blueprint $table) {
            $table->string('audio_path')->nullable();
            $table->string('clip_path')->nullable();
            $table->decimal('clip_start', 10, 3)->nullable();
            $table->decimal('duration_seconds', 10, 3)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('songs', function (Blueprint $table) {
            $table->dropColumn([
                'audio_path',
                'clip_path',
                'clip_start',
                'duration_seconds',
            ]);
        });
    }
};
