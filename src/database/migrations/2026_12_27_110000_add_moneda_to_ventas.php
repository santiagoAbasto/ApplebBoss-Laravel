<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * En qué moneda pagó el cliente y a qué cambio. Los montos siguen guardados en bolivianos.
 * Las ventas anteriores quedan sin moneda: se leen como pagadas en bolivianos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->string('moneda', 3)->nullable();
            // USD: Bs que se recibieron por dólar. BOB: el dólar del día, para pasar la ganancia a dólares.
            $table->decimal('tipo_cambio', 10, 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->dropColumn(['moneda', 'tipo_cambio']);
        });
    }
};
