<?php

namespace App\Support\Meta;

use App\Models\CatalogCategory;
use App\Models\CatalogoPublicacion;
use App\Support\Seo\UrlPublica;
use Illuminate\Support\Str;

/**
 * El feed del catálogo de Meta, armado en el momento desde la base (CATALOGO-DINAMICO-META.md). Nada a mano.
 *
 *  - Entra solo lo publicado de Apple Boss (MySkin no), con condición, foto, marca conocida y precio en bolivianos.
 *  - id «<tipo>-<id>»: el mismo que mandan el píxel y la CAPI. Estable: es la unidad del inventario.
 *  - Vendido o sin unidades → no entra. Apartado por un pedido sin pagar o una reserva → «out of stock» (puede
 *    volver). Etiquetado «a pedido» → «available for order», nunca «in stock».
 *  - Se arma en cada lectura (sin caché): reservar o vender una unidad única se refleja en la lectura siguiente.
 */
class FeedCatalogo
{
    public const COLUMNAS = [
        'id', 'title', 'description', 'availability', 'condition', 'price', 'sale_price', 'link', 'image_link',
        'brand', 'product_type', 'item_group_id', 'custom_label_0', 'custom_label_1',
    ];

    /** Condición de la ficha → la de Meta. Sin condición cargada, el producto no entra. */
    private const CONDICION = [
        'Nuevo'           => 'new',
        'Seminuevo'       => 'used',
        'Open Box'        => 'used',
        'Reacondicionado' => 'refurbished',
    ];

    /** @var array<string,int> por qué quedó afuera cada producto (para el panel y las pruebas) */
    public array $excluidos = [];

    /** @return list<array<string,string>> */
    public function filas(): array
    {
        $pubs = CatalogoPublicacion::publicadoAhora()
            ->where(fn ($q) => $q->whereNull('storefront')->orWhere('storefront', CatalogoPublicacion::STOREFRONT_APPLE_BOSS))
            ->with(['imagenes', 'modeloReferencia'])
            ->orderBy('id')
            ->get();

        CatalogoPublicacion::precargarInventario($pubs);
        $categorias = CatalogCategory::query()->pluck('name', 'slug');

        $filas = [];
        foreach ($pubs as $pub) {
            $fila = $this->fila($pub, $categorias->all());
            if (is_string($fila)) {
                $this->excluidos[$fila] = ($this->excluidos[$fila] ?? 0) + 1;
                continue;
            }
            $filas[] = $fila;
        }

        return $filas;
    }

    /** La fila del feed, o el motivo por el que no entra. */
    private function fila(CatalogoPublicacion $pub, array $categorias): array|string
    {
        $condicion = self::CONDICION[$pub->condicion] ?? null;
        if ($condicion === null) {
            return 'sin condición';
        }

        $inventario = $pub->inventario();
        if (! $inventario) {
            return 'sin inventario';
        }

        $aPedido = $this->aPedido($pub);
        $disponible = $pub->productoDisponible();
        if (! $aPedido && ! $disponible && ! $this->apartado($pub, $inventario)) {
            return 'vendido o sin unidades';
        }

        $precio = $pub->precioVigente();
        if (! $precio || $precio <= 0) {
            return 'sin precio';
        }

        $imagen = $pub->imagenPrincipal();
        $urlImagen = $imagen ? ($imagen->urlDetail() ?? $imagen->urlMedium()) : null;
        if (! $urlImagen) {
            return 'sin foto';
        }

        $marca = $this->marca($pub, $inventario);
        if ($marca === null) {
            return 'sin marca';
        }

        $rebajado = $pub->precioPromocionalActivo();
        $promo = $rebajado !== null && $rebajado > 0 && $rebajado < $precio;
        $categoria = $pub->categoriaPublica();

        return [
            'id'             => Conversiones::idContenido($pub->producto_tipo, $pub->producto_id),
            'title'          => Str::limit(trim((string) $pub->titulo), 150, ''),
            'description'    => $this->descripcion($pub),
            'availability'   => $aPedido ? 'available for order' : ($disponible ? 'in stock' : 'out of stock'),
            'condition'      => $condicion,
            'price'          => self::bob($precio),
            'sale_price'     => $promo ? self::bob($rebajado) : '',
            'link'           => UrlPublica::de('productos/' . $pub->slug),
            'image_link'     => UrlPublica::absoluta($urlImagen) ?? $urlImagen,
            'brand'          => $marca,
            'product_type'   => (string) ($categorias[$categoria] ?? $categoria),
            'item_group_id'  => (string) ($pub->modeloReferencia?->slug ?? ''),
            'custom_label_0' => $aPedido ? 'a pedido' : ($promo ? 'oferta' : 'stock'),
            'custom_label_1' => mb_strtolower((string) $pub->condicion),
        ];
    }

    public static function bob(float $monto): string
    {
        return number_format($monto, 2, '.', '') . ' BOB';
    }

    /** Lo «a pedido» (se trae de EE. UU.) se marca con la etiqueta «a pedido» en la publicación. */
    private function aPedido(CatalogoPublicacion $pub): bool
    {
        return collect($pub->tags ?? [])->contains(fn ($t) => Str::slug((string) $t) === 'a-pedido');
    }

    /** Sigue en el inventario como disponible pero un pedido sin pagar o una reserva lo aparta. */
    private function apartado(CatalogoPublicacion $pub, mixed $inventario): bool
    {
        return $pub->producto_tipo !== 'producto_general' && $inventario->estado === 'disponible';
    }

    /** La marca real: la de la ficha, la del inventario o, en equipos Apple, su propio nombre. Si no se sabe, null. */
    private function marca(CatalogoPublicacion $pub, mixed $inventario): ?string
    {
        $deFicha = data_get($pub->modeloReferencia?->datos, 'sistema.marca');
        if (filled($deFicha)) {
            return (string) $deFicha;
        }

        if ($pub->producto_tipo === 'celular' && filled($inventario->marca ?? null)) {
            return $inventario->marca === 'iphone' ? 'Apple' : Str::title((string) $inventario->marca);
        }

        // Equipos (no accesorios genéricos) cuyo nombre ya dice qué Apple son. Sin distinguir mayúsculas: la ficha puede decir «Apple Tv 4k»
        if ($pub->producto_tipo !== 'producto_general'
            && preg_match('/\b(iPhone|iPad|iMac|MacBook|Mac mini|Mac Studio|AirPods|AirTag|Apple Watch|Apple TV|Apple Pencil|Magic Mouse|Magic Keyboard|Magic Trackpad)\b/iu', (string) $pub->titulo)) {
            return 'Apple';
        }

        return null;
    }

    /** Texto de la ficha. Nunca IMEI ni número de serie: cualquier tira de 12 o más dígitos se quita por las dudas. */
    private function descripcion(CatalogoPublicacion $pub): string
    {
        $texto = $pub->resumen ?: strip_tags((string) $pub->descripcion) ?: $pub->titulo;
        $texto = preg_replace('/\b\d{12,}\b/', '', html_entity_decode((string) $texto, ENT_QUOTES | ENT_HTML5));
        $texto = preg_replace('/\s+/u', ' ', $texto);

        return Str::limit(trim($texto), 5000, '');
    }
}
