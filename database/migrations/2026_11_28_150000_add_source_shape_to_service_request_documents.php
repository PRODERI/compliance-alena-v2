<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Forma original del archivo en los JSON de v1, para reconstruirlos igual (webhook, vistas por cliente):
     * source_shape 'object' → {source_key: ruta}; 'list' → [ruta, …]; 'string' → "ruta".
     */
    public function up(): void
    {
        Schema::table('service_request_documents', function (Blueprint $table) {
            $table->string('source_key')->nullable()->after('position');
            $table->string('source_shape', 10)->default('object')->after('source_key');
        });
    }

    public function down(): void
    {
        Schema::table('service_request_documents', fn (Blueprint $table) => $table->dropColumn(['source_key', 'source_shape']));
    }
};
