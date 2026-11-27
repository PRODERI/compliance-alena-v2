<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catálogos de negocio editables desde la aplicación. `value` es el string que se guarda en las
     * tablas (el mismo de v1); `label` y `color` son lo que se muestra; `settings` guarda reglas
     * propias de cada catálogo (validaciones, valor por defecto, banderas).
     */
    public function up(): void
    {
        Schema::create('catalog_items', function (Blueprint $table) {
            $table->id();
            $table->string('catalog');
            $table->string('value');
            $table->string('label');
            $table->string('color')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->json('settings')->nullable();
            $table->timestamps();

            $table->unique(['catalog', 'value']);
            $table->index(['catalog', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_items');
    }
};
