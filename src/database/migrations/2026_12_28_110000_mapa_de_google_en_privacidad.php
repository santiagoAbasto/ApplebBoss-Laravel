<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El mapa del delivery pasa a ser de Google y, al marcar el punto, Google recibe esa ubicación para decir la zona y la
 * calle. La política de privacidad lo tiene que contar. Solo cambia esa frase: si la página ya se editó, no se toca.
 */
return new class extends Migration
{
    private const ANTES = 'el mapa del delivery usa OpenStreetMap;';

    private const AHORA = 'el mapa del delivery también es de Google Maps, que recibe el punto que marcas para decirnos la zona y la calle, según sus <a href="https://maps.google.com/help/terms_maps/">condiciones</a> y su <a href="https://policies.google.com/privacy">política de privacidad</a> (si Google no responde, usamos OpenStreetMap);';

    public function up(): void
    {
        $this->cambiar(self::ANTES, self::AHORA);
    }

    public function down(): void
    {
        $this->cambiar(self::AHORA, self::ANTES);
    }

    private function cambiar(string $de, string $a): void
    {
        $texto = DB::table('pages')->where('slug', 'privacidad')->value('content');
        if (is_string($texto) && str_contains($texto, $de)) {
            DB::table('pages')->where('slug', 'privacidad')->update(['content' => str_replace($de, $a, $texto), 'updated_at' => now()]);
        }
    }
};
