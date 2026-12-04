<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foto de cada color del modelo: en el comparador y en la página del modelo, tocar un color cambia la foto del equipo.
 * {slug del color oficial: {ruta de la copia de 640 × 768, origen: el archivo de la biblioteca}}. La llena
 * catalogo:portadas-oficiales desde la biblioteca de imágenes oficiales; el seeder de modelos no toca esta columna.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modelos_referencia', function (Blueprint $table) {
            $table->json('fotos_colores')->nullable()->after('foto_actualizada_at');
        });
    }

    public function down(): void
    {
        Schema::table('modelos_referencia', function (Blueprint $table) {
            $table->dropColumn('fotos_colores');
        });
    }
};
