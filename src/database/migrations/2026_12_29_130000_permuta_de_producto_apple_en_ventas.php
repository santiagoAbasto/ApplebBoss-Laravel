<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La permuta de un producto Apple (iPad, AirPods, Apple Watch…) existe desde el 27-12-2026, pero en Postgres
 * la columna ventas.tipo_permuta nació como enum y su CHECK solo acepta celular, computadora y producto_general:
 * la venta fallaba al guardar. SQLite (las pruebas) no aplica ese CHECK.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('ALTER TABLE ventas DROP CONSTRAINT IF EXISTS ventas_tipo_permuta_check');
        DB::statement("ALTER TABLE ventas ADD CONSTRAINT ventas_tipo_permuta_check CHECK (tipo_permuta IN ('celular', 'computadora', 'producto_general', 'producto_apple'))");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('ALTER TABLE ventas DROP CONSTRAINT IF EXISTS ventas_tipo_permuta_check');
        // NOT VALID: las ventas ya guardadas con producto_apple no impiden volver atrás.
        DB::statement("ALTER TABLE ventas ADD CONSTRAINT ventas_tipo_permuta_check CHECK (tipo_permuta IN ('celular', 'computadora', 'producto_general')) NOT VALID");
    }
};
