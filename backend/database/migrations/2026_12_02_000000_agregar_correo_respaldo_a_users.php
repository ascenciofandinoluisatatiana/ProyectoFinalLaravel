<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Correo de respaldo (recuperar o cambiar el correo de la cuenta).
 *
 *   users.correo_respaldo  → segundo correo de la persona. Es obligatorio al crear una cuenta nueva
 *                            (registro, administrador, inmobiliaria creando agentes), pero queda vacío
 *                            en las cuentas que ya existían: esas personas lo agregan desde su perfil.
 *
 * No cambia ningún dato existente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('correo_respaldo', 255)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['correo_respaldo']);
            $table->dropColumn('correo_respaldo');
        });
    }
};
