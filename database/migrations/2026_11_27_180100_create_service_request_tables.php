<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('user_operador_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('code')->unique();
            $table->string('type_service');
            $table->string('name_of_the_evaluated')->nullable();
            $table->string('identification_number')->nullable()->index();
            $table->string('type_document')->nullable();
            $table->string('person_type')->nullable();
            $table->string('counterparty')->nullable();
            $table->string('workstation')->nullable();
            $table->string('phone_1')->nullable();
            $table->string('phone_2')->nullable();
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->longText('customer_comment')->nullable();
            $table->longText('operador_comment')->nullable();
            $table->longText('operador_to_customer_comment')->nullable();
            $table->longText('observacion')->nullable();
            $table->json('ai_response')->nullable();
            $table->string('ai_response_status')->nullable();
            $table->string('result')->nullable()->default('Sin Definir');
            $table->boolean('is_pep')->nullable();
            $table->string('status')->default('Pendiente')->index();
            $table->timestamp('intensified_at')->nullable();
            $table->text('intensified_reason')->nullable();
            $table->text('ddi_requested_docs')->nullable();
            $table->timestamp('ddi_docs_uploaded_at')->nullable();
            $table->dateTime('date_end_service')->nullable();
            $table->string('contact_person_name')->nullable();
            $table->string('contact_person_position')->nullable();
            $table->string('contact_person_email')->nullable();
            $table->string('num_consult')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('created_at');
        });

        // Una fila por archivo: reemplaza los JSON formats, result_document y los campos de concepto de v1.
        Schema::create('service_request_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('service_request_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('disk');
            $table->string('path', 1024);
            $table->string('original_name')->nullable();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['service_request_id', 'kind']);
        });

        // repeater_key guarda la clave del repetidor de v1 para reconstruir el JSON original (P12).
        Schema::create('service_request_members', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('service_request_id')->constrained()->cascadeOnDelete();
            $table->string('repeater_key')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('type_document')->nullable();
            $table->string('identification_number')->nullable();
            $table->string('name')->nullable();
            $table->string('role')->nullable();
            $table->timestamps();
        });

        Schema::create('document_reads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_request_id')->constrained()->cascadeOnDelete();
            $table->string('ip_address');
            $table->string('browser');
            $table->string('device');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_reads');
        Schema::dropIfExists('service_request_members');
        Schema::dropIfExists('service_request_documents');
        Schema::dropIfExists('service_requests');
    }
};
