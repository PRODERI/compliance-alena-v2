<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Representante legal del evaluado. Cada tipo de contraparte dice para qué tipos de persona se pide
 * (p. ej. Cliente y Proveedor, persona jurídica); en los demás casos no se muestra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('counterparty_types', function (Blueprint $table) {
            $table->json('legal_representative_person_types')->nullable()->after('requires_detail');
        });

        Schema::table('service_requests', function (Blueprint $table) {
            $table->string('legal_representative_name')->nullable()->after('counterparty_detail');
            $table->string('legal_representative_identification', 50)->nullable()->after('legal_representative_name');
        });

        // Configuración inicial pedida por el negocio; luego se edita en Tipos de contraparte.
        DB::table('counterparty_types')->whereIn('name', ['Cliente', 'Proveedor'])
            ->whereNull('legal_representative_person_types')
            ->update(['legal_representative_person_types' => json_encode(['Juridica'])]);
    }

    public function down(): void
    {
        Schema::table('service_requests', fn (Blueprint $table) => $table->dropColumn(['legal_representative_name', 'legal_representative_identification']));
        Schema::table('counterparty_types', fn (Blueprint $table) => $table->dropColumn('legal_representative_person_types'));
    }
};
