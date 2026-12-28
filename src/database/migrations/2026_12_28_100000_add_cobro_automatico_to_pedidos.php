<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lo que el banco o Binance saben del pago de cada pedido (ver App\Support\Pagos\CobroDetectado). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $t) {
            $t->string('cobro_id', 80)->nullable()->unique();     // id del QR en el banco, o de la transacción en Binance: un pago sirve para un solo pedido
            $t->string('cobro_estado', 12)->nullable()->index(); // pendiente | pagado | anulado | revisar
            $t->text('cobro_qr')->nullable();                    // el QR en PNG y base64; se borra al pagar o anular
            $t->json('cobro_datos')->nullable();                 // lo que informaron: quién pagó, cuánto y cuándo
            $t->timestamp('cotizado_en')->nullable()->index();   // cuándo se fijó su monto en USDT: un pago anterior no es suyo
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $t) {
            $t->dropUnique(['cobro_id']);
            $t->dropIndex(['cobro_estado']);
            $t->dropIndex(['cotizado_en']);
            $t->dropColumn(['cobro_id', 'cobro_estado', 'cobro_qr', 'cobro_datos', 'cotizado_en']);
        });
    }
};
