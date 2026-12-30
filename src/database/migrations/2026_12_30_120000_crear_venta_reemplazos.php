<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El equipo vendido que vuelve a la tienda para cambiarlo por otro (por desgaste, una falla…): qué equipo, por qué,
 * desde cuándo y en cuántos días se entrega el reemplazo. Con esto sale la constancia que se le manda al cliente.
 * Solo crea la tabla nueva: no toca las ventas que ya hay.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venta_reemplazos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->unique()->constrained('ventas')->cascadeOnDelete();
            $table->string('equipo');
            $table->string('motivo');
            $table->date('recibido_en');
            $table->unsignedSmallInteger('plazo_dias')->default(14);
            $table->text('notas')->nullable();
            $table->string('estado', 20)->default('pendiente'); // pendiente | entregado
            $table->date('entregado_en')->nullable();
            $table->timestamp('constancia_enviada_en')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venta_reemplazos');
    }
};
