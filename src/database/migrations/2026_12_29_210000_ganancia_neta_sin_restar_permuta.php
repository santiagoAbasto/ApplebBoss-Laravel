<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La permuta es parte del pago (decisión del dueño, 29-12-2026): la ganancia guardada de una venta ya no resta el
 * equipo recibido, que entra al inventario y descuenta su costo cuando se vende. Solo se corrigen las ventas cuya
 * ganancia guardada sale exactamente de la fórmula anterior; las que no cuadran quedan como están. Repetirla no cambia nada.
 */
return new class extends Migration
{
    private const ANTERIOR = 'COALESCE(subtotal, 0) - COALESCE(descuento, 0) - valor_permuta - COALESCE(precio_invertido, 0)';
    private const NUEVA = 'COALESCE(subtotal, 0) - COALESCE(descuento, 0) - COALESCE(precio_invertido, 0)';

    public function up(): void
    {
        DB::table('ventas')->where('valor_permuta', '>', 0)->whereNotNull('ganancia_neta')
            ->whereRaw('ABS(ganancia_neta - (' . self::ANTERIOR . ')) < 0.01')
            ->update(['ganancia_neta' => DB::raw(self::NUEVA)]);
    }

    public function down(): void
    {
        DB::table('ventas')->where('valor_permuta', '>', 0)->whereNotNull('ganancia_neta')
            ->whereRaw('ABS(ganancia_neta - (' . self::NUEVA . ')) < 0.01')
            ->update(['ganancia_neta' => DB::raw(self::ANTERIOR)]);
    }
};
