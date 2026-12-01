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
        Schema::table('text', function (Blueprint $table) {
            Schema::table('songs', function (Blueprint $table) {
                $table->text('artist')->nullable()->change();
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('text', function (Blueprint $table) {
            Schema::table('songs', function (Blueprint $table) {
                $table->string('artist', 2048)->nullable()->change();
            });
        });
    }
};
