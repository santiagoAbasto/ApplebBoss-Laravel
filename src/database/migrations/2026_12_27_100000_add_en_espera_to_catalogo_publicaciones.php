<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Una ficha repetida (mismo nombre y condición que otra más barata) espera oculta y sale sola cuando la visible se vende.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalogo_publicaciones', function (Blueprint $table) {
            $table->boolean('en_espera')->default(false)->after('publicado');
        });
    }

    public function down(): void
    {
        Schema::table('catalogo_publicaciones', function (Blueprint $table) {
            $table->dropColumn('en_espera');
        });
    }
};
