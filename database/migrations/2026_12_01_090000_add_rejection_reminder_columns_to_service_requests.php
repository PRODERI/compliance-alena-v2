<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fecha del rechazo y recordatorios al cliente mientras no corrige. Las rechazadas que vienen de v1 quedan sin
 * fecha y por eso no reciben recordatorios.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->timestamp('rejected_at')->nullable()->after('ddi_last_reminder_at');
            $table->unsignedSmallInteger('rejection_reminders_sent')->default(0)->after('rejected_at');
            $table->timestamp('rejection_last_reminder_at')->nullable()->after('rejection_reminders_sent');
        });
    }

    public function down(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropColumn(['rejected_at', 'rejection_reminders_sent', 'rejection_last_reminder_at']);
        });
    }
};
