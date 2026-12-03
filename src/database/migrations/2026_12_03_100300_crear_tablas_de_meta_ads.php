<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marketing → Meta Ads. Dos fuentes que no se mezclan (DASHBOARD-COMERCIAL.md):
 *  - meta_insights: lo que Meta dice (gasto, alcance, conversaciones, compras ATRIBUIDAS), importado de su CSV.
 *  - meta_registro: la planilla REGISTRO-VENTAS-META.csv (conversaciones con interés, cotizaciones, pérdidas).
 * Las ventas que cuentan salen de la tabla ventas (y de los pedidos web pagados sin nota).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meta_insights', function (Blueprint $table) {
            $table->id();
            $table->date('fecha');
            $table->string('campana_id', 30)->nullable();
            $table->string('campana', 200)->nullable();
            $table->string('conjunto_id', 30)->nullable();
            $table->string('conjunto', 200)->nullable();
            $table->string('anuncio_id', 30)->nullable();
            $table->string('anuncio', 200)->nullable();
            $table->string('plataforma', 40)->default('');
            // grupo = día + anuncio: al importar, las filas de ese día y anuncio se reemplazan (con o sin desglose
            // por plataforma), así re-importar nunca duplica el gasto. clave = grupo + plataforma.
            $table->string('grupo', 64)->index();
            $table->string('clave', 64)->unique();
            $table->decimal('gasto', 12, 2)->default(0);
            $table->unsignedInteger('impresiones')->default(0);
            $table->unsignedInteger('alcance')->default(0);
            $table->unsignedInteger('clics')->default(0);
            $table->unsignedInteger('conversaciones')->default(0);
            $table->unsignedInteger('compras')->default(0);
            $table->decimal('valor_compras', 12, 2)->default(0);
            $table->timestamps();
            $table->index('fecha');
        });

        Schema::create('meta_registro', function (Blueprint $table) {
            $table->id();
            $table->date('fecha')->nullable();
            $table->string('cliente', 80)->nullable();
            $table->string('telefono_ultimos4', 4)->nullable();
            $table->string('origen', 30)->nullable();
            $table->string('canal', 20)->nullable();
            $table->string('campania', 150)->nullable();
            $table->string('anuncio', 150)->nullable();
            $table->string('producto', 200)->nullable();
            $table->string('condicion', 30)->nullable();
            $table->decimal('precio_cotizado_bs', 12, 2)->nullable();
            $table->string('vendedor', 80)->nullable();
            $table->string('ciudad', 80)->nullable();
            $table->string('estado', 30)->nullable();
            $table->string('nota_venta', 40)->nullable();
            $table->decimal('facturado_bs', 12, 2)->nullable();
            $table->decimal('costo_bs', 12, 2)->nullable();
            $table->decimal('comision_bs', 12, 2)->nullable();
            $table->decimal('envio_bs', 12, 2)->nullable();
            $table->decimal('margen_bs', 12, 2)->nullable();
            $table->decimal('utilidad_bs', 12, 2)->nullable();
            $table->string('motivo_perdida', 60)->nullable();
            $table->string('observaciones', 500)->nullable();
            $table->timestamps();
            $table->index('fecha');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meta_registro');
        Schema::dropIfExists('meta_insights');
    }
};
