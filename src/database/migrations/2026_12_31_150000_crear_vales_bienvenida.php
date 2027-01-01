<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El vale de bienvenida (App\Support\ValeBienvenida): uno por cuenta de cliente, con su código personal, y una sola vez
 * por persona. Los índices únicos de correo y teléfono del canje hacen que dos cuentas de la misma persona no cobren
 * dos vales, aunque los dos canjes lleguen al mismo tiempo.
 *
 * Solo crea la tabla y suma al pedido una columna con valor por defecto: no toca ningún dato existente.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Agregar la columna a pedidos pide un turno exclusivo un instante: si otra operación larga la tiene, mejor fallar
        // en 10 s (la migración se deshace entera) que dejar la tienda esperando
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '10s'");
        }

        Schema::create('vales_bienvenida', function (Blueprint $table) {
            $table->id();
            // Si se borra la cuenta, el vale (y lo que canjeó) se queda: si no, ese correo y teléfono volverían a servir
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('codigo', 20)->unique();
            $table->decimal('monto', 10, 2);
            $table->timestamp('canjeado_en')->nullable();
            $table->string('canje_tipo', 10)->nullable();   // pedido | venta
            $table->unsignedBigInteger('canje_id')->nullable();
            $table->string('email_canje', 191)->nullable()->unique();     // normalizado (ValeBienvenida::correo)
            $table->string('telefono_canje', 20)->nullable()->unique();   // solo dígitos, con 591
            $table->timestamps();
            $table->index(['canje_tipo', 'canje_id']);
        });

        // Cada correo y teléfono que participó en un canje (el de la compra y el de la cuenta), para siempre: el índice
        // único hace que la misma persona no cobre un segundo vale con otra cuenta ni poniendo otro dato en la compra.
        Schema::create('vale_identidades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vale_id')->constrained('vales_bienvenida')->cascadeOnDelete();
            $table->string('valor', 191)->unique();   // correo o teléfono normalizado (ValeBienvenida::correo / telefono)
            $table->timestamps();
        });

        Schema::table('pedidos', function (Blueprint $table) {
            // Lo que descontó el vale: el total ya viene con el descuento hecho
            $table->decimal('vale_descuento', 10, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', fn (Blueprint $table) => $table->dropColumn('vale_descuento'));
        Schema::dropIfExists('vale_identidades');
        Schema::dropIfExists('vales_bienvenida');
    }
};
