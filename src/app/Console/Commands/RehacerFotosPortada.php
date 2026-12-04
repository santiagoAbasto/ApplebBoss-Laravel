<?php

namespace App\Console\Commands;

use App\Models\HomeSection;
use App\Services\ImagenPortadaService;
use Illuminate\Console\Command;

/**
 * Rehace las copias de las fotos de la portada grande desde sus originales, con las medidas actuales de
 * ImagenPortadaService::VARIANTES. Se corre una vez después de cambiar esas medidas; los originales no se tocan.
 */
class RehacerFotosPortada extends Command
{
    protected $signature = 'portada:rehacer-fotos';

    protected $description = 'Rehace las fotos de la portada grande desde sus originales, con la calidad actual';

    public function handle(ImagenPortadaService $imagenes): int
    {
        $hechas = HomeSection::where('type', 'hero')->get()->sum(fn (HomeSection $hero) => $imagenes->regenerar($hero));
        $this->info("Fotos de la portada grande rehechas: {$hechas}");

        return self::SUCCESS;
    }
}
