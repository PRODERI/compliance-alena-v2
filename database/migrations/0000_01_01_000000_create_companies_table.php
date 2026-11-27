<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('identification_type')->nullable();
            $table->string('nit')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('billing_time')->nullable();
            $table->string('payment_days')->nullable();
            $table->longText('contract')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('company_services', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->string('service_type');
            $table->decimal('price', 15, 2)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'service_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_services');
        Schema::dropIfExists('companies');
    }
};
