<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * De dónde vino cada pedido web (UTMs, fbclid, IDs de campaña, conjunto y anuncio) y lo que hace falta para
 * avisarle a Meta la compra por la API de conversiones. Solo agrega columnas.
 *
 * meta_consentimiento: el comprador aceptó las cookies de publicidad. Sin eso, a Meta no se le manda nada
 * y fbp, fbc y el user agent quedan vacíos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 150)->nullable();
            $table->string('utm_content', 150)->nullable();
            $table->string('utm_term', 150)->nullable();
            $table->string('fbclid', 255)->nullable();
            $table->string('meta_campana_id', 30)->nullable();
            $table->string('meta_conjunto_id', 30)->nullable();
            $table->string('meta_anuncio_id', 30)->nullable();
            $table->string('pagina_entrada', 300)->nullable();
            $table->boolean('meta_consentimiento')->default(false);
            $table->string('meta_fbp', 100)->nullable();
            $table->string('meta_fbc', 255)->nullable();
            $table->string('meta_user_agent', 300)->nullable();
            $table->index('utm_campaign');
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropIndex(['utm_campaign']);
            $table->dropColumn([
                'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'fbclid',
                'meta_campana_id', 'meta_conjunto_id', 'meta_anuncio_id', 'pagina_entrada',
                'meta_consentimiento', 'meta_fbp', 'meta_fbc', 'meta_user_agent',
            ]);
        });
    }
};
