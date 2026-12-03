<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cada evento que la tienda le manda a Meta por la API de conversiones. event_id es único: un pedido produce
 * un solo «purchase-<id>» aunque su estado cambie mil veces o el job se encole dos veces.
 * No guarda datos personales: el correo y el teléfono se hashean al enviar y no se guardan acá.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meta_eventos', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 80)->unique();
            $table->string('evento', 40);
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->nullOnDelete();
            $table->string('estado', 20)->default('pendiente'); // pendiente · enviado · error · fallido · descartado
            $table->unsignedSmallInteger('intentos')->default(0);
            $table->string('ultimo_error', 500)->nullable();
            $table->timestamp('enviado_en')->nullable();
            $table->timestamps();
            $table->index('estado');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meta_eventos');
    }
};
