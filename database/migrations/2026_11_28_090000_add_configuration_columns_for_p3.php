<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MFA por app de Filament (opcional para cada usuario).
        Schema::table('users', function (Blueprint $table) {
            $table->text('app_authentication_secret')->nullable()->after('remember_token');
            $table->text('app_authentication_recovery_codes')->nullable()->after('app_authentication_secret');
        });

        // Empresa propia (PRODERI): no aparece en la lista de clientes. Se marca en la app o en el ETL.
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('is_internal')->default(false)->after('is_active');
        });

        // Roles que se pueden asignar a usuarios de empresas cliente (hoy Admin y Standard).
        Schema::table('roles', function (Blueprint $table) {
            $table->boolean('is_client_role')->default(false)->after('title');
        });
    }

    public function down(): void
    {
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn('is_client_role'));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('is_internal'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['app_authentication_secret', 'app_authentication_recovery_codes']));
    }
};
