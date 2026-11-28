<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Una conversación del asistente se cierra sola tras un tiempo sin actividad, con un mensaje de despedida. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_conversations', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->after('user_id');
            $table->index(['closed_at', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::table('assistant_conversations', function (Blueprint $table) {
            $table->dropIndex(['closed_at', 'updated_at']);
            $table->dropColumn('closed_at');
        });
    }
};
