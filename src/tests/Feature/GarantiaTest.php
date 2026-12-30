<?php

namespace Tests\Feature;

use App\Models\CatalogoPublicacion;
use App\Models\ModeloReferencia;
use Tests\TestCase;

class GarantiaTest extends TestCase
{
    public function test_la_garantia_se_deriva_de_la_condicion(): void
    {
        $this->assertSame(12, (new CatalogoPublicacion(['condicion' => 'Nuevo']))->garantiaCobertura()['meses']);
        $this->assertSame(4, (new CatalogoPublicacion(['condicion' => 'Seminuevo']))->garantiaCobertura()['meses']);
        $this->assertFalse((new CatalogoPublicacion(['condicion' => 'Nuevo']))->garantiaCobertura()['extendida']);
    }

    public function test_mas_que_el_estandar_es_garantia_extendida(): void
    {
        $cob = (new CatalogoPublicacion(['condicion' => 'Seminuevo', 'garantia_meses' => 6]))->garantiaCobertura();

        $this->assertSame(6, $cob['meses']);
        $this->assertSame(2, $cob['extra']);      // 6 − 4 estándar
        $this->assertTrue($cob['extendida']);
    }

    public function test_sin_condicion_no_inventa_garantia(): void
    {
        $this->assertNull((new CatalogoPublicacion([]))->garantiaCobertura());
    }

    public function test_un_accesorio_solo_tiene_el_plazo_de_la_politica(): void
    {
        $accesorio = function (?array $sistema, ?int $aMano = null) {
            $pub = new CatalogoPublicacion(['producto_tipo' => 'producto_general', 'condicion' => 'Nuevo', 'garantia_meses' => $aMano]);
            $pub->setRelation('modeloReferencia', $sistema ? (new ModeloReferencia())->forceFill(['datos' => ['sistema' => $sistema]]) : null);
            return $pub->garantiaCobertura();
        };

        $this->assertSame(12, $accesorio(['categoria' => 'Cargador', 'grupo' => 'Originales de Apple'])['meses']);
        $this->assertSame(3, $accesorio(['categoria' => 'Cargador', 'grupo' => 'Certificados'])['meses']);
        // Una funda, un vidrio o un cargador de otra marca no prometen los 12 meses de un equipo nuevo
        $this->assertNull($accesorio(['categoria' => 'Funda', 'grupo' => 'Funda']));
        $this->assertNull($accesorio(['categoria' => 'Cargador', 'grupo' => 'Otras marcas']));
        $this->assertNull($accesorio(null));
        // El plazo cargado a mano en la publicación sí se muestra
        $this->assertSame(6, $accesorio(['categoria' => 'Control', 'grupo' => 'Control'], 6)['meses']);
        $this->assertFalse($accesorio(['categoria' => 'Control', 'grupo' => 'Control'], 6)['extendida']);
    }
}
