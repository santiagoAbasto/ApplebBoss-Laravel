<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El enlace anterior de una ficha que cambió de nombre. Con él la tienda responde 301 a la ficha de hoy en vez de 404:
 * Search Console (03-12-2026) marcaba 12 «no se ha encontrado» y casi todos eran fichas renombradas.
 * Lo llena solo CatalogoPublicacion cada vez que una ficha cambia de slug.
 */
return new class extends Migration
{
    /** Enlaces que Google todavía visita y la ficha que hoy vende ese mismo equipo (anterior => actual). */
    private const CONOCIDOS = [
        'iphone-13-128-gb-azul-esim'                  => 'iphone-13-128-gb-medianoche-esim',
        'iphone-13-128-gb-negro'                      => 'iphone-13-128-gb-medianoche-chip-fisico',
        'iphone-13-128-gb-negro-chip-fisico'          => 'iphone-13-128-gb-medianoche-chip-fisico',
        'iphone-17e-256-gb'                           => 'iphone-17e-256-gb-esim',
        'iphone-17-pro-max-512-gb-silver-chip-fisico' => 'iphone-17-pro-max-512-gb-plata-chip-fisico',
        'iphone-18-pro-256-gb-vino-esim'              => 'iphone-18-pro-256-gb-borgona-esim',
        'iphone-18-pro-512-gb'                        => 'iphone-18-pro-512-gb-esim',
        'iphone-18-pro-max-512-gb-vino-esim'          => 'iphone-18-pro-max-512-gb-borgona-esim',
        'iphone-18-pro-max-512-gb-vino-chip-fisico'   => 'iphone-18-pro-max-512-gb-borgona-chip-fisico',
        'iphone-18-pro-max-1-tb'                      => 'iphone-18-pro-max-1-tb-esim',
        'iphone-18-pro-max-1-tb-vino'                 => 'iphone-18-pro-max-1-tb-borgona-esim',
        'iphone-18-pro-max-1-tb-vino-esim'            => 'iphone-18-pro-max-1-tb-borgona-esim',
        'apple-watch-series-11-42-mm-gold-pink'       => 'apple-watch-series-11-42-mm-oro-rosa',
        'apple-watch-series-11-46-mm-negro'           => 'apple-watch-series-11-46-mm-negro-azabache',
        'apple-watch-series-12-42-mm'                 => 'apple-watch-series-12-42-mm-oro-claro',
        'apple-watch-se-3a-generacion-44-mm'          => 'apple-watch-se-3a-generacion-44-mm-medianoche',
        'ipad-11a-generacion-256-gb'                  => 'ipad-a16-256-gb',
    ];

    public function up(): void
    {
        Schema::create('catalogo_slugs_anteriores', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->foreignId('publicacion_id')->constrained('catalogo_publicaciones')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        foreach (self::CONOCIDOS as $anterior => $actual) {
            $id = DB::table('catalogo_publicaciones')->where('slug', $actual)->value('id');
            // Solo si la ficha de hoy existe y ninguna ficha usa todavía el enlace anterior
            if ($id && ! DB::table('catalogo_publicaciones')->where('slug', $anterior)->exists()) {
                DB::table('catalogo_slugs_anteriores')->insert(['slug' => $anterior, 'publicacion_id' => $id, 'created_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('catalogo_slugs_anteriores');
    }
};
