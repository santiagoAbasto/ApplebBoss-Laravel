<?php

namespace App\Http\Controllers\Concerns;

use App\Models\CatalogoPublicacion;
use App\Models\Credito;
use App\Models\CreditoPermuta;
use App\Models\ReservaItem;
use App\Models\Venta;
use App\Models\VentaItem;
use App\Models\VentaPermuta;
use App\Support\CondicionInventario;
use App\Support\Pagos\TipoDeCambio;
use App\Support\SinCostos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Lo común de los equipos de inventario (celulares, computadoras…): historial de ventas,
 * permutas y reservas, publicación en la tienda, protección al eliminar y condición en lote.
 *
 * El controlador indica en inventario() el tipo ("celular"), la columna de la venta ("celular_id")
 * y la del equipo recibido en permuta ("entregado_celular_id"). Si ventas no tiene columna propia
 * para el tipo (productos Apple), "venta" va en null y solo se usan los ítems de venta.
 */
trait EquipoDeInventario
{
    /** @return array{tipo: string, venta: ?string, permuta: string} */
    abstract protected function inventario(): array;

    /** Equipos con publicación en la tienda: id → publicado (true) o borrador (false). */
    protected function publicacionesEnTienda(): array
    {
        return CatalogoPublicacion::where('producto_tipo', $this->inventario()['tipo'])
            ->get(['producto_id', 'publicado'])
            ->mapWithKeys(fn ($p) => [(int) $p->producto_id => (bool) $p->publicado])
            ->all();
    }

    /** Equipos que figuran en ventas, permutas o reservas. */
    protected function idsConHistorial(): array
    {
        ['tipo' => $tipo, 'venta' => $venta, 'permuta' => $permuta] = $this->inventario();

        return VentaItem::where('tipo', $tipo)->pluck('producto_id')
            ->merge(ReservaItem::where('tipo', $tipo)->pluck('producto_id'))
            ->merge($venta ? Venta::whereNotNull($venta)->pluck($venta) : [])
            ->merge(Venta::whereNotNull($permuta)->pluck($permuta))
            ->merge(VentaPermuta::whereNotNull(VentaPermuta::COLUMNAS[$tipo])->pluck(VentaPermuta::COLUMNAS[$tipo]))
            ->merge(Credito::where('equipo_tipo', $tipo)->pluck('equipo_id'))
            ->merge(CreditoPermuta::whereNotNull(CreditoPermuta::COLUMNAS[$tipo])->pluck(CreditoPermuta::COLUMNAS[$tipo]))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /** Por qué no se puede eliminar (null si se puede). */
    protected function motivoBloqueo(Model $equipo): ?string
    {
        ['tipo' => $tipo, 'venta' => $venta, 'permuta' => $permuta] = $this->inventario();
        $id = $equipo->getKey();

        $enVentas = VentaItem::where('tipo', $tipo)->where('producto_id', $id)->exists()
            || Venta::where(fn ($q) => $venta ? $q->where($venta, $id)->orWhere($permuta, $id) : $q->where($permuta, $id))->exists()
            || VentaPermuta::where(VentaPermuta::COLUMNAS[$tipo], $id)->exists();
        if ($enVentas) {
            return 'Figura en una venta y se conserva para no perder el historial.';
        }

        if (Credito::where('equipo_tipo', $tipo)->where('equipo_id', $id)->exists()
            || CreditoPermuta::where(CreditoPermuta::COLUMNAS[$tipo], $id)->exists()) {
            return 'Figura en un crédito y se conserva para no perder el historial.';
        }

        if (ReservaItem::where('tipo', $tipo)->where('producto_id', $id)->exists()) {
            return 'Figura en una reserva y se conserva para no perder el historial.';
        }

        if (CatalogoPublicacion::where('producto_tipo', $tipo)->where('producto_id', $id)->exists()) {
            return 'Está en Productos en la tienda: primero elimina su publicación.';
        }

        return null;
    }

    protected function publicacionDe(Model $equipo): ?array
    {
        $pub = CatalogoPublicacion::where('producto_tipo', $this->inventario()['tipo'])
            ->where('producto_id', $equipo->getKey())
            ->first();
        if (! $pub) {
            return null;
        }

        $estado = $pub->estadoPublicacion();

        return [
            'titulo' => $pub->titulo,
            'estado' => $estado,
            'editar' => route('admin.catalogo.edit', $pub),
            'ver'    => $estado === 'Publicado' ? route('store.product', $pub->slug) : null,
        ];
    }

    /** Ventas, permutas y reservas en las que figura el equipo (lo más reciente primero). */
    protected function historialDe(Model $equipo): array
    {
        ['tipo' => $tipo, 'venta' => $venta, 'permuta' => $permuta] = $this->inventario();
        $id = $equipo->getKey();
        $movimientos = collect();

        VentaItem::where('tipo', $tipo)->where('producto_id', $id)
            ->with('venta:id,codigo_nota,fecha,nombre_cliente,user_id,created_at', 'venta.vendedor:id,name')
            ->get()
            ->each(function ($item) use ($movimientos) {
                if ($item->venta) {
                    $movimientos->push($this->movimientoVenta($item->venta, 'venta', 'Venta', (float) $item->subtotal));
                }
            });

        ($venta ? Venta::where($venta, $id)->with('vendedor:id,name')->get() : collect())
            ->each(fn ($v) => $movimientos->push($this->movimientoVenta($v, 'venta', 'Venta', (float) $v->subtotal)));

        // Va antes que la columna vieja: con varios equipos, cada uno muestra su propio valor y no el total de la venta
        VentaPermuta::where(VentaPermuta::COLUMNAS[$tipo], $id)
            ->without(['celular', 'computadora', 'productoGeneral', 'productoApple'])
            ->with('venta:id,codigo_nota,fecha,nombre_cliente,user_id,created_at', 'venta.vendedor:id,name')
            ->get()
            ->each(function ($p) use ($movimientos) {
                if ($p->venta) {
                    $movimientos->push($this->movimientoVenta($p->venta, 'permuta', 'Ingresó en permuta', (float) $p->valor));
                }
            });

        Venta::where($permuta, $id)->with('vendedor:id,name')->get()
            ->each(fn ($v) => $movimientos->push($this->movimientoVenta($v, 'permuta', 'Ingresó en permuta', (float) $v->valor_permuta)));

        ReservaItem::where('tipo', $tipo)->where('producto_id', $id)
            ->with('reserva:id,codigo_nota,estado,nombre_cliente,created_at')
            ->get()
            ->each(function ($item) use ($movimientos) {
                $r = $item->reserva;
                if (! $r) {
                    return;
                }
                $movimientos->push([
                    'tipo'    => 'reserva',
                    'titulo'  => 'Reserva',
                    'codigo'  => $r->codigo_nota,
                    'fecha'   => optional($r->created_at)->toDateString(),
                    'orden'   => optional($r->created_at)->timestamp ?? 0,
                    'detalle' => collect([$r->nombre_cliente, $r->estado ? 'Reserva ' . mb_strtolower($r->estado) : null])->filter()->implode(' · '),
                    'monto'   => (float) $item->subtotal,
                    'url'     => route('admin.reservas.boleta', $r->id),
                    'externo' => true,
                ]);
            });

        return $movimientos
            ->unique(fn ($m) => $m['tipo'] . ':' . $m['codigo'])
            ->sortByDesc('orden')
            ->map(fn ($m) => collect($m)->except('orden')->all())
            ->values()
            ->all();
    }

    /**
     * Un equipo que el cliente entrega en permuta, validado con las MISMAS reglas del inventario y estado «permuta».
     * Devuelve [datos validados, equipo vendido que vuelve a la tienda o null]. Los errores salen con las claves del
     * inventario ("imei_1"); la venta les pone delante la posición del equipo.
     */
    public function validarPermuta(array $datos): array
    {
        $vuelve = $this->equipoQueVuelve($datos);
        $faltan = $this->faltantes($datos);

        try {
            // Lo que entra en permuta se paga en Bs: un equipo cargado en dólares que vuelve deja de seguir al dólar
            $validos = $this->validar(new Request(['estado' => 'permuta'] + $datos), $vuelve) + ['costo_usd' => null, 'margen_usd' => null];
        } catch (ValidationException $e) {
            throw ValidationException::withMessages($e->errors() + $faltan);
        }
        if ($faltan) {
            throw ValidationException::withMessages($faltan);
        }

        return [$validos, $vuelve];
    }

    /**
     * Lo que un equipo que entra en permuta (o una unidad del proveedor que se vende) trae sí o sí, además de lo que
     * pide su inventario: [campo => mensaje]. Cada inventario dice los suyos (celular: SIM, serie y batería).
     */
    public function datosCompletos(): array
    {
        return [];
    }

    /** Los campos de datosCompletos() que llegan vacíos, con su mensaje: [campo => [mensaje]]. */
    public function faltantes(array $datos): array
    {
        return collect($this->datosCompletos())
            ->filter(fn (string $mensaje, string $campo) => blank($datos[$campo] ?? null))
            ->map(fn (string $mensaje) => [$mensaje])
            ->all();
    }

    /**
     * Precio en dólares de un equipo propio (moneda=USD): se guardan el costo y la ganancia en USD, y el precio en Bs sigue
     * al paralelo (ProductoDeProveedor). Va ANTES de validar(): pone en el pedido el costo y el precio en Bs de hoy, que
     * quedan guardados para lo que lee la base directo. Devuelve lo que se suma a los datos validados: en Bs (moneda=BOB)
     * borra los dólares; sin «moneda» (la API, un formulario viejo) o en una unidad de proveedor no toca nada.
     */
    protected function preciosEnMoneda(Request $request, Model $equipo): array
    {
        if ($equipo->es_proveedor || ! $request->filled('moneda')) {
            return [];
        }

        $datos = $request->validate([
            'moneda'    => ['required', Rule::in(['BOB', 'USD'])],
            'costo_usd' => ['exclude_unless:moneda,USD', 'required', 'numeric', 'gt:0', 'max:999999.99'],
            'venta_usd' => ['exclude_unless:moneda,USD', 'required', 'numeric', 'gt:0', 'max:999999.99', 'gte:costo_usd'],
        ], [
            'moneda.in'          => 'Elige si el precio va en bolivianos o en dólares.',
            'costo_usd.required' => 'Escribe el costo en dólares.',
            'venta_usd.required' => 'Escribe el precio de venta en dólares.',
            'costo_usd.numeric'  => 'Escribe un monto válido.',
            'venta_usd.numeric'  => 'Escribe un monto válido.',
            'costo_usd.gt'       => 'El costo tiene que ser mayor a 0.',
            'venta_usd.gt'       => 'El precio de venta tiene que ser mayor a 0.',
            'costo_usd.max'      => 'El monto es demasiado grande.',
            'venta_usd.max'      => 'El monto es demasiado grande.',
            'venta_usd.gte'      => 'El precio de venta no puede ser menor al costo.',
        ]);

        if ($datos['moneda'] === 'BOB') {
            return ['costo_usd' => null, 'margen_usd' => null];
        }

        if (TipoDeCambio::bobPorDolar() <= 0) {
            throw ValidationException::withMessages([
                'costo_usd' => 'Ahora no tenemos el dólar paralelo para pasar el precio a bolivianos. Vuelve a intentar en unos minutos o carga el precio en bolivianos.',
            ]);
        }

        $usd = [
            'costo_usd'  => round((float) $datos['costo_usd'], 2),
            'margen_usd' => round((float) $datos['venta_usd'] - (float) $datos['costo_usd'], 2),
        ];
        $hoy = $equipo->newInstance($usd); // el mismo cálculo que la tienda (ProductoDeProveedor)
        $request->merge(['precio_costo' => $hoy->precio_costo, 'precio_venta' => $hoy->precio_venta]);

        return $usd;
    }

    /** El equipo ya vendido que el cliente devuelve (se reactiva en vez de rechazarse). Solo los celulares lo usan. */
    protected function equipoQueVuelve(array $datos): ?Model
    {
        return null;
    }

    /** Las sugerencias del formulario para la venta; al vendedor no le viajan las procedencias (son del administrador). */
    public function sugerenciasDePermuta(): array
    {
        $sugerencias = $this->sugerencias();

        return SinCostos::aplica(auth()->user()) ? array_diff_key($sugerencias, ['procedencias' => true]) : $sugerencias;
    }

    private function movimientoVenta(Venta $venta, string $tipo, string $titulo, float $monto): array
    {
        $fecha = $venta->fecha ? Carbon::parse($venta->fecha) : $venta->created_at;

        return [
            'tipo'    => $tipo,
            'titulo'  => $titulo,
            'codigo'  => $venta->codigo_nota,
            'fecha'   => optional($fecha)->toDateString(),
            'orden'   => optional($fecha)->timestamp ?? 0,
            'detalle' => collect([$venta->nombre_cliente, $venta->vendedor?->name ? 'Vendedor: ' . $venta->vendedor->name : null])->filter()->implode(' · '),
            'monto'   => $monto,
            'url'     => route('admin.ventas.edit', $venta->id),
            'externo' => false,
        ];
    }

    /** Solo vuelve a páginas del propio sistema. */
    protected function destinoSeguro(mixed $url, string $porDefecto): string
    {
        if (! is_string($url) || $url === '' || str_contains($url, '\\')) {
            return $porDefecto;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return $url;
        }

        return str_starts_with($url, rtrim(url('/'), '/') . '/') ? $url : $porDefecto;
    }

    /**
     * Marca varios equipos como Nuevo o Seminuevo de una vez; sus publicaciones se actualizan solas.
     * Textos: 'un' o 'una', el nombre en singular y en plural ("celular" / "celulares").
     */
    protected function marcarCondicion(Request $request, string $clase, string $articulo, string $singular, string $plural): RedirectResponse
    {
        $datos = $request->validate([
            'ids'       => 'required|array|min:1|max:500',
            'ids.*'     => 'integer|distinct',
            'condicion' => CondicionInventario::regla(),
        ], CondicionInventario::MENSAJES + ['ids.required' => "Elige al menos {$articulo} {$singular}."]);

        $equipos = $clase::whereIn('id', $datos['ids'])->get();
        $equipos->each(fn ($equipo) => $equipo->update(['condicion' => $datos['condicion']]));

        $n = $equipos->count();

        return back()->with('success', "Listo: {$n} " . ($n === 1 ? "{$singular} quedó" : "{$plural} quedaron") . " como {$datos['condicion']}.");
    }
}
