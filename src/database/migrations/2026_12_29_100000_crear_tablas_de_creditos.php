<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ventas a crédito directo con la tienda: el crédito (cliente, equipo copiado, plan y firma), su cronograma, los
 * pagos, la bitácora, los equipos recibidos en permuta y los documentos del cliente. Solo tablas nuevas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creditos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->string('estado', 20)->default('por_firmar')->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();

            // El cliente, tal como firmó
            $table->string('tipo_cliente', 20); // contrato | independiente
            $table->string('nombre');
            $table->string('ci_numero', 20);
            $table->string('ci_complemento', 5)->nullable();
            $table->string('ci_expedido', 5)->nullable();
            $table->date('fecha_nacimiento')->nullable();
            $table->string('domicilio');
            $table->string('ciudad', 60);
            $table->string('telefono', 30)->index();
            $table->string('correo');
            $table->string('ocupacion')->nullable();
            $table->string('nit', 20)->nullable();
            $table->json('referencias');
            $table->json('garante')->nullable();
            $table->string('ciudad_entrega', 60)->nullable();
            $table->boolean('envio_sin_costo')->default(false);
            $table->boolean('mdm')->default(false); // equipo administrado por la tienda hasta el pago total

            // El equipo: tipo e id del inventario y la copia que imprime el contrato (sin costo)
            $table->string('equipo_tipo', 20);
            $table->unsignedBigInteger('equipo_id');
            $table->json('equipo');

            // El plan: la permuta se descuenta del precio a crédito y el resto se financia
            $table->string('plan', 10); // tienda (cuotas iguales, la 1.ª al firmar) | inicial (cuota inicial + cuotas)
            $table->decimal('precio_contado', 12, 2); // el del inventario al crear: solo para el personal, no va al contrato
            $table->decimal('precio_credito', 12, 2); // «Precio de venta en la modalidad a crédito»
            $table->decimal('valor_permuta', 12, 2)->default(0);
            $table->decimal('monto_financiado', 12, 2);
            $table->decimal('cuota_inicial', 12, 2); // plan «inicial»: la inicial; plan «tienda»: la cuota 1
            $table->decimal('saldo_financiado', 12, 2); // monto financiado − cuota inicial (plan «inicial»)
            $table->decimal('tasa_mensual', 5, 2);
            $table->unsignedSmallInteger('numero_cuotas'); // tienda: todas; inicial: las mensuales, sin la inicial
            $table->date('fecha_primera_cuota'); // tienda: la de la firma; inicial: la primera mensual
            $table->decimal('cuota_mensual', 12, 2);
            $table->decimal('total_intereses', 12, 2);
            $table->decimal('total_a_pagar', 12, 2);
            // Semáforo interno frente al contado (nunca va al cliente): se fija al firmar
            $table->decimal('riesgo_tasa', 7, 2)->nullable(); // tasa mensual equivalente, en %
            $table->string('riesgo_nivel', 10)->nullable(); // verde | rojo
            $table->timestamp('riesgo_revisado_en')->nullable(); // casilla «Revisé el riesgo» (si estaba en rojo)

            // La firma electrónica (prueba del acuerdo; el título ejecutivo es el impreso con reconocimiento notarial)
            $table->string('firma_nonce', 64)->nullable();
            $table->timestamp('firmado_en')->nullable();
            $table->string('firma_ip', 45)->nullable();
            $table->string('firma_navegador')->nullable();
            $table->string('firma_cliente')->nullable(); // PNG, disco privado
            $table->string('firma_garante')->nullable();
            $table->string('firma_tienda')->nullable();
            $table->string('firmante_tienda')->nullable();
            $table->timestamp('autoriza_buro_en')->nullable();
            $table->timestamp('acepta_mdm_en')->nullable();
            $table->string('contrato_pdf')->nullable();
            $table->string('contrato_sha256', 64)->nullable();
            $table->timestamp('contrato_enviado_en')->nullable();
            $table->date('notario_el')->nullable();
            $table->string('notario_nota')->nullable();
            $table->date('imei_registrado_el')->nullable(); // IMEI registrados a nombre de la tienda en la operadora

            // El cierre
            $table->timestamp('pagado_en')->nullable();
            $table->timestamp('constancia_enviada_en')->nullable();
            $table->timestamp('imei_traspasado_en')->nullable();
            $table->foreignId('imei_traspasado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cerrado_en')->nullable(); // resuelto o anulado
            $table->text('motivo_cierre')->nullable();
            $table->timestamps();
        });

        Schema::create('credito_cuotas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credito_id')->constrained('creditos')->cascadeOnDelete();
            $table->unsignedSmallInteger('numero'); // desde 1; la 1 vence al firmar si hay cuota al firmar
            $table->date('vence_el');
            $table->decimal('capital', 12, 2);
            $table->decimal('interes', 12, 2);
            $table->decimal('monto', 12, 2);
            $table->decimal('saldo_restante', 12, 2);
            $table->decimal('pagado', 12, 2)->default(0);
            $table->date('pagada_el')->nullable();
            $table->timestamps();
            $table->unique(['credito_id', 'numero']);
        });

        Schema::create('credito_pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credito_id')->constrained('creditos')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('monto', 12, 2);
            $table->string('metodo', 20);
            $table->date('pagado_el');
            $table->string('nota')->nullable();
            $table->boolean('liquidacion')->default(false); // pago anticipado del total
            $table->timestamp('anulado_en')->nullable();
            $table->foreignId('anulado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_anulacion')->nullable();
            $table->timestamps();
        });

        Schema::create('credito_eventos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credito_id')->constrained('creditos')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tipo', 30);
            $table->text('texto');
            // Un aviso automático lleva su clave (recordatorio:3:-3): el índice único impide mandarlo dos veces
            $table->string('clave', 60)->nullable();
            $table->date('proximo_contacto')->nullable();
            $table->timestamp('atendido_en')->nullable();
            $table->timestamps();
            $table->unique(['credito_id', 'clave']);
            $table->index('proximo_contacto');
        });

        Schema::create('credito_permutas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credito_id')->constrained('creditos')->cascadeOnDelete();
            $table->string('tipo', 20);
            $table->foreignId('celular_id')->nullable()->constrained('celulares')->nullOnDelete();
            $table->foreignId('computadora_id')->nullable()->constrained('computadoras')->nullOnDelete();
            $table->foreignId('producto_general_id')->nullable()->constrained('productos_generales')->nullOnDelete();
            $table->foreignId('producto_apple_id')->nullable()->constrained('productos_apple')->nullOnDelete();
            $table->decimal('valor', 12, 2);
            $table->timestamps();
        });

        Schema::create('credito_documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credito_id')->constrained('creditos')->cascadeOnDelete();
            $table->string('tipo', 30);
            $table->string('ruta'); // disco privado
            $table->string('nombre_original');
            $table->string('mime', 100);
            $table->unsignedInteger('tamano');
            $table->foreignId('subido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subido_desde', 10); // panel | celular
            $table->timestamps();
            $table->index(['credito_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credito_documentos');
        Schema::dropIfExists('credito_permutas');
        Schema::dropIfExists('credito_eventos');
        Schema::dropIfExists('credito_pagos');
        Schema::dropIfExists('credito_cuotas');
        Schema::dropIfExists('creditos');
    }
};
