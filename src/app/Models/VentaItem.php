<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VentaItem extends Model
{
    protected $table = 'ventas_items';

    protected $fillable = [
        'venta_id',
        'tipo',
        'producto_id',
        'cantidad',
        'precio_venta',
        'precio_invertido',
        'descuento',
        'subtotal',

        // 🔥 SNAPSHOT BI
        'categoria',
        'nombre_producto',
        'modelo',
        'capacidad',
        'color',
        'bateria',
        'procesador',
        'ram',
        'almacenamiento',
    ];

    public function venta()
    {
        return $this->belongsTo(Venta::class);
    }

    public function celular()
    {
        return $this->belongsTo(Celular::class, 'producto_id');
    }

    public function computadora()
    {
        return $this->belongsTo(Computadora::class, 'producto_id');
    }

    public function productoGeneral()
    {
        return $this->belongsTo(ProductoGeneral::class, 'producto_id');
    }

    public function productoApple()
    {
        return $this->belongsTo(ProductoApple::class, 'producto_id');
    }

    public function servicio()
    {
        return $this->belongsTo(ServicioTecnico::class, 'producto_id');
    }

    /** Cómo era el producto al venderlo: la nota lo conserva aunque la unidad cambie o se borre. */
    public static function snapshot(string $tipo, $producto): array
    {
        $snapshot = [
            'categoria' => null,
            'nombre_producto' => null,
            'modelo' => null,
            'capacidad' => null,
            'color' => null,
            'bateria' => null,
            'procesador' => null,
            'ram' => null,
            'almacenamiento' => null,
        ];

        switch ($tipo) {
            case 'celular':
                $snapshot['categoria'] = 'celulares';
                $snapshot['nombre_producto'] = $producto->modelo;
                $snapshot['modelo'] = $producto->modelo;
                $snapshot['capacidad'] = $producto->capacidad;
                $snapshot['color'] = $producto->color;
                $snapshot['bateria'] = $producto->bateria;
                break;

            case 'computadora':
                $snapshot['categoria'] = 'computadoras';
                $snapshot['nombre_producto'] = $producto->nombre;
                $snapshot['modelo'] = $producto->nombre;
                $snapshot['procesador'] = $producto->procesador;
                $snapshot['ram'] = $producto->ram;
                $snapshot['almacenamiento'] = $producto->almacenamiento;
                break;

            case 'producto_general':
                $snapshot['categoria'] = $producto->tipo;
                $snapshot['nombre_producto'] = $producto->nombre;
                break;

            case 'producto_apple':
                $snapshot['categoria'] = 'productos_apple';
                $snapshot['nombre_producto'] = $producto->modelo;
                $snapshot['modelo'] = $producto->modelo;
                $snapshot['capacidad'] = $producto->capacidad;
                $snapshot['color'] = $producto->color;
                $snapshot['bateria'] = $producto->bateria;
                break;
        }

        return $snapshot;
    }
}
