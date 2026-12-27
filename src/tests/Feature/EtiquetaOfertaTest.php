<?php

namespace Tests\Feature;

use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EtiquetaOfertaTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_etiqueta_oferta_de_la_ficha_llega_a_la_tienda_sin_tocar_el_precio(): void
    {
        $celular = Celular::create([
            'modelo' => 'iPhone 18 Pro', 'capacidad' => '256 GB', 'color' => 'Negro', 'bateria' => '100',
            'es_proveedor' => false, 'procedencia' => 'Tienda', 'estado_imei' => 'libre', 'estado' => 'disponible', 'precio_venta' => 16000,
        ]);
        $ficha = CatalogoPublicacion::create([
            'producto_tipo' => 'celular', 'producto_id' => $celular->id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
            'titulo' => 'iPhone 18 Pro 256 GB Negro', 'slug' => 'iphone-18-pro-256-gb-negro', 'resumen' => 'Disponible.',
            'condicion' => 'Nuevo', 'categoria' => 'celulares', 'tags' => ['Oferta'],
        ]);

        $this->get('/productos/' . $ficha->slug)->assertOk()->assertInertia(fn ($p) => $p
            ->where('product.oferta', true)
            ->where('product.price', 16000)
            ->where('product.promo_price', null));

        $ficha->update(['tags' => []]);
        $this->get('/productos/' . $ficha->slug)->assertOk()->assertInertia(fn ($p) => $p->where('product.oferta', false));
    }
}
