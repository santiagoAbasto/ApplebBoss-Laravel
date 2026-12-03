<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El origen de cada nota de venta (PROTOCOLO-WHATSAPP.md, sección 5): de qué anuncio salió, por dónde se cerró,
 * dónde está el cliente y lo que cuesta cobrar y enviar. Solo agrega columnas.
 *
 * pedido_id enlaza la nota con el pedido web que la originó: es único, así el ingreso de una venta web
 * se cuenta una sola vez (en la nota) y no dos (pedido + nota).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->string('origen', 20)->nullable();        // meta · organico · recomendado · local · web
            $table->string('plataforma', 20)->nullable();    // facebook · instagram · whatsapp · messenger · audience_network
            $table->string('campania', 150)->nullable();
            $table->string('conjunto', 150)->nullable();
            $table->string('anuncio', 150)->nullable();
            $table->string('canal_cierre', 20)->nullable();  // whatsapp · web · local · telefono
            $table->string('ciudad', 80)->nullable();
            $table->decimal('costo_envio', 10, 2)->nullable();
            $table->decimal('comision_cobro', 10, 2)->nullable();
            $table->foreignId('pedido_id')->nullable()->unique()->constrained('pedidos')->nullOnDelete();
            $table->index('origen');
        });
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->dropForeign(['pedido_id']);
            $table->dropUnique(['pedido_id']);
            $table->dropIndex(['origen']);
            $table->dropColumn([
                'origen', 'plataforma', 'campania', 'conjunto', 'anuncio', 'canal_cierre', 'ciudad',
                'costo_envio', 'comision_cobro', 'pedido_id',
            ]);
        });
    }
};
