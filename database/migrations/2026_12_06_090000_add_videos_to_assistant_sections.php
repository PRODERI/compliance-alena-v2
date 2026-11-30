<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_sections', function (Blueprint $table) {
            $table->json('videos')->nullable()->after('body')->comment('Videos guía [{title, path}] que el asistente puede mostrar');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_sections', function (Blueprint $table) {
            $table->dropColumn('videos');
        });
    }
};
