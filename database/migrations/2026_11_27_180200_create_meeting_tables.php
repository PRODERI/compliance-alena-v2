<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_documents', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->date('date')->nullable();
            $table->time('date_start')->nullable();
            $table->time('date_end')->nullable();
            $table->string('modality')->nullable();
            $table->longText('objective')->nullable();
            $table->longText('work_schedule')->nullable();
            $table->longText('performed_activities')->nullable();
            $table->longText('conclusions_and_commitments')->nullable();
            $table->foreignUuid('company_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('signature_status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('meeting_assistants', function (Blueprint $table) {
            $table->id();
            $table->string('fullname');
            $table->string('position');
            $table->string('email');
            $table->timestamps();
        });

        Schema::create('meeting_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_assistant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('meeting_document_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->boolean('approved')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('browser')->nullable();
            $table->string('device')->nullable();
            $table->longText('comment')->nullable();
            $table->timestamp('approval_date')->nullable();
            $table->timestamps();

            $table->unique(['meeting_assistant_id', 'meeting_document_id'], 'meeting_signatures_assistant_document_unique');
        });

        Schema::create('meeting_evidences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_document_id')->constrained()->cascadeOnDelete();
            $table->string('disk')->default('s3');
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_evidences');
        Schema::dropIfExists('meeting_signatures');
        Schema::dropIfExists('meeting_assistants');
        Schema::dropIfExists('meeting_documents');
    }
};
