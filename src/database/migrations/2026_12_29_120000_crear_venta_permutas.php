<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Los equipos que el cliente entrega en parte de pago: puede ser más de uno por venta.
 * Las ventas anteriores no tienen filas aquí y siguen leyéndose de ventas.entregado_* (un solo equipo).
 * Solo crea la tabla nueva: no toca los datos que ya hay.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venta_permutas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained('ventas')->cascadeOnDelete();
            $table->string('tipo', 30);
            // Igual que ventas.entregado_*: el equipo vive en su inventario, sin clave foránea
            $table->unsignedBigInteger('celular_id')->nullable()->index();
            $table->unsignedBigInteger('computadora_id')->nullable()->index();
            $table->unsignedBigInteger('producto_general_id')->nullable()->index();
            $table->unsignedBigInteger('producto_apple_id')->nullable()->index();
            // Lo que se le reconoció al cliente por el equipo (su precio de costo al recibirlo)
            $table->decimal('valor', 12, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venta_permutas');
    }
};
