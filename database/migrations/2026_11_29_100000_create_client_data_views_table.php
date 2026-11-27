<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vistas de datos por cliente (D10, P12): qué vista de base de datos expone las solicitudes de qué empresa.
 * La administra Root; `client-views:sync` (re)crea las vistas a partir de esta tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_data_views', function (Blueprint $table) {
            $table->id();
            $table->string('view_name', 64)->unique();
            $table->foreignUuid('company_id')->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_data_views');
    }
};
