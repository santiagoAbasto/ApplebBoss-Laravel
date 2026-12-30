<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

use App\Services\GeneradorCodigos;
use App\Models\User;
use App\Models\Celular;
use App\Models\Computadora;
use App\Models\ProductoGeneral;
use App\Models\ProductoApple;
use App\Models\VentaItem;
use App\Models\ServicioTecnico;
use App\Models\Reserva;
use App\Models\VentaPermuta;

class Venta extends Model
{
    use HasFactory;

    protected $fillable = [
        'nombre_cliente',
        'telefono_cliente',
        'correo_cliente',
        'correo_enviado_en',
        'fecha',
        'codigo_nota',
        'reserva_id',
        'tipo_venta',
        'es_permuta',
        'tipo_permuta',
        'cantidad',
        'precio_invertido',
        'precio_venta',
        'ganancia_neta',
        'subtotal',
        'descuento',
        'valor_permuta',
        'monto_reserva_aplicado',
        'celular_id',
        'computadora_id',
        'producto_general_id',
        'producto_apple_id',
        'entregado_celular_id',
        'entregado_computadora_id',
        'entregado_producto_general_id',
        'entregado_producto_apple_id',
        'metodo_pago',
        'inicio_tarjeta',
        'fin_tarjeta',
        'notas_adicionales',
        'user_id',
        'moneda',
        'tipo_cambio',
    ];

    protected $casts = ['correo_enviado_en' => 'datetime', 'resena_pedida_en' => 'datetime', 'costo_envio' => 'decimal:2', 'comision_cobro' => 'decimal:2'];

    /** El pedido web que originó esta nota (Support\Ventas\OrigenDeVenta): su ingreso se cuenta acá, una sola vez. */
    public function pedido(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    /**
     * Las notas pueden traer formato del editor: se guarda solo lo permitido (sin scripts ni atributos).
     * El texto plano de siempre se guarda igual que antes.
     */
    public function setNotasAdicionalesAttribute(?string $valor): void
    {
        $this->attributes['notas_adicionales'] = \App\Support\TextoEnriquecido::tieneFormato($valor)
            ? \App\Support\TextoEnriquecido::limpiar($valor)
            : (filled($valor) ? trim(strip_tags($valor)) : null);
    }

    /**
     * Generación automática del código de nota de venta
     * Formato: AT-V001, AT-V101, etc.
     */
    protected static function booted()
    {
        static::created(function (Venta $venta) {
            if (empty($venta->codigo_nota)) {
                $venta->codigo_nota = 'AT-V' . str_pad($venta->id, 3, '0', STR_PAD_LEFT);
                $venta->save();
            }

            if (preg_match('/AT-V(\d+)/', (string) $venta->codigo_nota, $matches)) {
                GeneradorCodigos::sincronizarSecuencia('ventas', (int) $matches[1]);
            }
        });
    }

    /* =========================
     |  RELACIONES DE PRODUCTO
     ========================= */

    // Producto vendido
    public function celular()
    {
        return $this->belongsTo(Celular::class);
    }

    public function computadora()
    {
        return $this->belongsTo(Computadora::class);
    }

    public function productoGeneral()
    {
        return $this->belongsTo(ProductoGeneral::class);
    }

    public function productoApple()
    {
        return $this->belongsTo(ProductoApple::class, 'producto_apple_id');
    }

    /* =========================
     |  PERMUTA (PRODUCTO ENTREGADO)
     ========================= */

    public function entregadoCelular()
    {
        return $this->belongsTo(Celular::class, 'entregado_celular_id');
    }

    public function entregadoComputadora()
    {
        return $this->belongsTo(Computadora::class, 'entregado_computadora_id');
    }

    public function entregadoProductoGeneral()
    {
        return $this->belongsTo(ProductoGeneral::class, 'entregado_producto_general_id');
    }

    public function entregadoProductoApple()
    {
        return $this->belongsTo(ProductoApple::class, 'entregado_producto_apple_id');
    }

    /**
     * Devuelve dinámicamente el producto entregado según el tipo de permuta
     */
    public function productoEntregado()
    {
        return match ($this->tipo_permuta) {
            'celular' => $this->entregadoCelular,
            'computadora' => $this->entregadoComputadora,
            'producto_general' => $this->entregadoProductoGeneral,
            'producto_apple' => $this->entregadoProductoApple,
            default => null,
        };
    }

    /** Todos los equipos recibidos en permuta (desde que se aceptan varios por venta). */
    public function permutas()
    {
        return $this->hasMany(VentaPermuta::class)->orderBy('id');
    }

    /**
     * Los equipos recibidos, cada uno con su tipo y lo que se le reconoció al cliente: [tipo, equipo, valor].
     * Las ventas anteriores a venta_permutas tienen uno solo, en sus columnas entregado_*.
     */
    public function equiposEntregados(): \Illuminate\Support\Collection
    {
        if ($this->permutas->isNotEmpty()) {
            return $this->permutas
                ->map(fn (VentaPermuta $p) => ['tipo' => $p->tipo, 'equipo' => $p->equipo(), 'valor' => (float) $p->valor])
                ->values();
        }

        return collect(['celular' => 'entregadoCelular', 'computadora' => 'entregadoComputadora', 'producto_apple' => 'entregadoProductoApple', 'producto_general' => 'entregadoProductoGeneral'])
            ->filter(fn ($relacion) => $this->{$relacion})
            ->map(fn ($relacion, $tipo) => ['tipo' => $tipo, 'equipo' => $this->{$relacion}, 'valor' => (float) $this->{$relacion}->precio_costo])
            ->values();
    }

    /** Lo que costó todo lo recibido en permuta (para la ganancia de los reportes). */
    public function costoDePermuta(): float
    {
        return (float) $this->equiposEntregados()->sum('valor');
    }

    /* =========================
     |  RELACIONES GENERALES
     ========================= */

    // Usuario vendedor
    public function vendedor()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // Ítems de venta (ventas múltiples)
    public function items()
    {
        return $this->hasMany(VentaItem::class);
    }

    // Servicio técnico asociado (opcional)
    public function servicioTecnico()
    {
        return $this->hasOne(ServicioTecnico::class, 'venta_id');
    }

    public function reserva()
    {
        return $this->belongsTo(Reserva::class);
    }

    /** El equipo vendido que volvió a la tienda para cambiarlo por otro (si pasó). */
    public function reemplazo()
    {
        return $this->hasOne(VentaReemplazo::class);
    }
}
