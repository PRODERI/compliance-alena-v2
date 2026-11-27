<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('counterparty_types', function (Blueprint $table) {
            // Tipos de servicio en los que se ofrece la contraparte (null = todos). Reemplaza la regla
            // fija de v1 "Cliente solo en DD, Cliente DDI solo en DDI".
            $table->json('service_types')->nullable()->after('document_config');
            // Pide una descripción libre al elegirla (p. ej. "Otros").
            $table->boolean('requires_detail')->default(false)->after('service_types');
        });

        Schema::table('service_requests', function (Blueprint $table) {
            // Descripción libre de la contraparte cuando su tipo la pide (en v1 se perdía).
            $table->string('counterparty_detail')->nullable()->after('counterparty');
        });
    }

    public function down(): void
    {
        Schema::table('service_requests', fn (Blueprint $table) => $table->dropColumn('counterparty_detail'));
        Schema::table('counterparty_types', fn (Blueprint $table) => $table->dropColumn(['service_types', 'requires_detail']));
    }
};
