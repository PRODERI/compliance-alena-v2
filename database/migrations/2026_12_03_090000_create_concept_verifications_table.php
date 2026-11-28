<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Código de verificación de cada concepto emitido (el QR del PDF lleva a /verificar/{código}). Si el resultado de
 * la solicitud cambia, el código anterior queda reemplazado y se emite uno nuevo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('concept_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('service_request_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32)->unique();
            $table->string('result');
            $table->timestamp('issued_at');
            $table->timestamp('replaced_at')->nullable();
            $table->timestamps();

            $table->index(['service_request_id', 'replaced_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('concept_verifications');
    }
};
