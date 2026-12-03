<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paquetes de publicación (reemplazan Oro/Plata/Bronce, el posicionamiento y los planes de 7/15/30 días):
 *  - paquetes_publicacion: catálogo que edita el administrador (1, 10, 20 y 100 propiedades; cada una dura "dias").
 *  - compras_paquete: lo que compró cada cuenta y cuántas publicaciones ya gastó.
 *  - propiedades: borrado suave (deleted_at), marca de "gratis" y qué compra la publicó.
 * Las tablas viejas (membresias, planes_membresia, planes_publicacion, ofertas...) NO se borran: quedan como historial.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paquetes_publicacion', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 60);
            $table->unsignedInteger('cantidad')->unique();      // cuántas propiedades se pueden publicar
            $table->unsignedSmallInteger('dias')->default(60);  // cuánto dura cada propiedad publicada
            $table->unsignedBigInteger('precio');                // COP
            $table->boolean('activo')->default(true);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();
        });

        Schema::create('compras_paquete', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('paquete_publicacion_id')->nullable()->constrained('paquetes_publicacion')->nullOnDelete();
            // Copia de lo comprado: si el administrador cambia o borra el paquete, el historial no cambia
            $table->string('nombre', 60);
            $table->unsignedInteger('cantidad');
            $table->unsignedSmallInteger('dias');
            $table->unsignedBigInteger('precio');
            $table->unsignedInteger('usadas')->default(0);
            $table->string('pago_referencia', 60)->nullable();
            $table->timestamps();
            $table->index('user_id');
        });

        Schema::table('propiedades', function (Blueprint $table) {
            $table->softDeletes();                                  // al vencer, la propiedad se "elimina" pero se puede recuperar
            $table->boolean('es_gratis')->default(false);           // usó una de las publicaciones gratis (dura 30 días)
            $table->unsignedBigInteger('compra_paquete_id')->nullable()->index();
        });

        // Cuántas publicaciones gratis ya gastó cada cuenta (no se recupera aunque la propiedad se borre o venza)
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('gratis_usadas')->default(0);
        });

        // Paquetes iniciales (el administrador los edita desde su panel)
        $ahora = now();
        DB::table('paquetes_publicacion')->insert([
            ['nombre' => 'Publicación individual', 'cantidad' => 1, 'dias' => 60, 'precio' => 9900, 'activo' => true, 'orden' => 1, 'created_at' => $ahora, 'updated_at' => $ahora],
            ['nombre' => 'Paquete 10', 'cantidad' => 10, 'dias' => 60, 'precio' => 49900, 'activo' => true, 'orden' => 2, 'created_at' => $ahora, 'updated_at' => $ahora],
            ['nombre' => 'Paquete 20', 'cantidad' => 20, 'dias' => 60, 'precio' => 89900, 'activo' => true, 'orden' => 3, 'created_at' => $ahora, 'updated_at' => $ahora],
            ['nombre' => 'Paquete 100', 'cantidad' => 100, 'dias' => 60, 'precio' => 349900, 'activo' => true, 'orden' => 4, 'created_at' => $ahora, 'updated_at' => $ahora],
        ]);

        // Lo que ya estaba publicado: las primeras (según lo que tiene permitido cada cuenta) cuentan como gratis y duran 30 días;
        // el resto, 60 días. Lo que ya tenía fecha de vencimiento la conserva.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "UPDATE propiedades SET es_gratis = true WHERE id IN (
                    SELECT t.id FROM (
                        SELECT p.id, ROW_NUMBER() OVER (PARTITION BY p.user_id ORDER BY p.id) AS n, COALESCE(u.publicaciones_gratis, 1) AS g
                        FROM propiedades p JOIN users u ON u.id = p.user_id
                        WHERE p.estado = 'publicada'
                    ) t WHERE t.n <= t.g
                )"
            );
            DB::statement(
                "UPDATE users u SET gratis_usadas = (SELECT COUNT(*) FROM propiedades p WHERE p.user_id = u.id AND p.es_gratis = true)"
            );
            DB::statement(
                "UPDATE propiedades
                 SET publicada_hasta = NOW() + (CASE WHEN es_gratis THEN INTERVAL '30 days' ELSE INTERVAL '60 days' END)
                 WHERE estado = 'publicada' AND publicada_hasta IS NULL"
            );
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('gratis_usadas');
        });
        Schema::table('propiedades', function (Blueprint $table) {
            $table->dropColumn(['deleted_at', 'es_gratis', 'compra_paquete_id']);
        });
        Schema::dropIfExists('compras_paquete');
        Schema::dropIfExists('paquetes_publicacion');
    }
};
