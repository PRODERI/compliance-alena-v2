<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Recordatorios al cliente por documentos pendientes de la Debida Diligencia Intensificada. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->unsignedTinyInteger('ddi_reminders_sent')->default(0)->after('ddi_docs_uploaded_at');
            $table->timestamp('ddi_last_reminder_at')->nullable()->after('ddi_reminders_sent');
        });
    }

    public function down(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropColumn(['ddi_reminders_sent', 'ddi_last_reminder_at']);
        });
    }
};
