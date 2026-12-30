<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ofertas para quien tiene cuenta en la tienda: se cargan en el panel (Ventas y operación → Ofertas para clientes)
 * y cada cliente las ve en «Mi cuenta». Tabla nueva: no toca ningún dato existente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promos_clientes', function (Blueprint $table) {
            $table->id();
            $table->string('titulo', 120);
            $table->string('descripcion', 500)->nullable();
            $table->string('codigo', 40)->nullable();      // lo que el cliente dice o escribe para pedirla
            $table->string('enlace', 500)->nullable();     // a dónde lleva el botón; sin enlace, el botón abre WhatsApp
            $table->string('boton', 40)->nullable();
            $table->boolean('solo_nuevos')->default(false); // solo cuentas creadas hace poco (PromoCliente::DIAS_NUEVA)
            $table->boolean('activa')->default(true);
            $table->date('vence_en')->nullable();          // último día en que se ve; null = sin fecha de cierre
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promos_clientes');
    }
};
