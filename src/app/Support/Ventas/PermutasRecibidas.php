<?php

namespace App\Support\Ventas;

use App\Http\Controllers\CelularController;
use App\Http\Controllers\ComputadoraController;
use App\Http\Controllers\ProductoAppleController;
use App\Http\Controllers\ProductoGeneralController;
use App\Models\Celular;
use App\Models\Computadora;
use App\Models\ProductoApple;
use App\Models\ProductoGeneral;
use App\Support\Celulares\Marcas;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Los equipos que el cliente entrega en permuta (en una venta o en un crédito), cada uno validado con las MISMAS
 * reglas de su inventario y cargado con estado «permuta».
 */
class PermutasRecibidas
{
    /** Tipo de equipo → [controlador de su inventario (sus reglas), modelo]. */
    public const INVENTARIOS = [
        'celular' => [CelularController::class, Celular::class],
        'computadora' => [ComputadoraController::class, Computadora::class],
        'producto_general' => [ProductoGeneralController::class, ProductoGeneral::class],
        'producto_apple' => [ProductoAppleController::class, ProductoApple::class],
    ];

    public const MAXIMO = 10;

    /** Lo que necesitan los formularios del inventario para cargar los equipos que entrega el cliente. */
    public static function formulario(): array
    {
        return [
            'marcas' => Marcas::paraFormulario(),
            'sugerencias' => array_map(fn (array $i) => app($i[0])->sugerenciasDePermuta(), self::INVENTARIOS),
        ];
    }

    /**
     * Valida cada equipo de la lista [{tipo, datos}] y que no se repita un IMEI, una serie ni un código entre ellos.
     * `$clave(i, campo)` arma la clave del error ("permutas.1.imei_1") para mostrarlo en su formulario.
     * `$procedencia`: la que toma el equipo que llega sin ella (en la venta, el cliente que lo deja).
     *
     * @return array<int, array{tipo: string, datos: array, vuelve: ?\Illuminate\Database\Eloquent\Model}>
     */
    public static function validar(array $lista, callable $clave, ?string $procedencia = null): array
    {
        $validadas = [];
        $errores = [];
        $vistos = [];

        foreach ($lista as $i => ['tipo' => $tipo, 'datos' => $datos]) {
            if ($procedencia !== null && blank($datos['procedencia'] ?? null)) {
                $datos['procedencia'] = $procedencia;
            }
            try {
                [$validos, $vuelve] = app(self::INVENTARIOS[$tipo][0])->validarPermuta($datos);
                $validadas[] = ['tipo' => $tipo, 'datos' => $validos, 'vuelve' => $vuelve];
            } catch (ValidationException $e) {
                foreach ($e->errors() as $campo => $mensajes) {
                    $errores[$clave($i, $campo)] = $mensajes;
                }
            }

            $campos = match ($tipo) {
                'producto_general' => ['codigo'],
                'computadora' => ['numero_serie'],
                default => ['imei_1', 'imei_2', 'numero_serie'],
            };
            foreach ($campos as $campo) {
                $valor = $datos[$campo] ?? null;
                if (! is_scalar($valor) || trim((string) $valor) === '') {
                    continue;
                }
                $id = (str_starts_with($campo, 'imei') ? 'imei' : $campo) . ':' . mb_strtoupper(trim((string) $valor));
                if (isset($vistos[$id]) && $vistos[$id] !== $i) {
                    $errores[$clave($i, $campo)][] = 'Ya está en otro equipo de esta misma operación.';
                }
                $vistos[$id] ??= $i;
            }
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $validadas;
    }

    /**
     * «Permuta de Ana Rojas · Cel. 70000000 · ana@correo.com»: de quién es el equipo que deja el cliente.
     * Igual que procedenciaDePermuta (Components/Panel/Ventas/buscador.js), hasta los 100 caracteres de la procedencia.
     */
    public static function procedenciaDe(?string $nombre, ?string $telefono, ?string $correo): string
    {
        $nombre = trim((string) $nombre);
        $telefono = trim((string) $telefono);

        return trim(mb_substr(implode(' · ', array_filter([
            'Permuta' . ($nombre !== '' ? " de {$nombre}" : ''),
            $telefono !== '' ? "Cel. {$telefono}" : null,
            Str::lower(trim((string) $correo)) ?: null,
        ])), 0, 100));
    }

    /** Los equipos recibidos que seguían con la procedencia del cliente (o sin ninguna) toman la de sus datos nuevos. */
    public static function seguirAlCliente(iterable $recibidos, string $antes, string $ahora): void
    {
        if ($antes === $ahora) {
            return;
        }
        foreach ($recibidos as ['equipo' => $equipo]) {
            if ($equipo && in_array(trim((string) $equipo->procedencia), [$antes, ''], true)) {
                $equipo->update(['procedencia' => $ahora]);
            }
        }
    }

    /**
     * Carga en el inventario los equipos ya validados. Un equipo que le vendimos y vuelve reusa su registro.
     * Va dentro de la transacción de la venta o del crédito.
     *
     * @return array<int, array{tipo: string, equipo: \Illuminate\Database\Eloquent\Model}>
     */
    public static function registrar(array $validadas): array
    {
        return array_map(function (array $p) {
            if ($p['vuelve']) {
                $p['vuelve']->update($p['datos']);

                return ['tipo' => $p['tipo'], 'equipo' => $p['vuelve']];
            }

            return ['tipo' => $p['tipo'], 'equipo' => self::INVENTARIOS[$p['tipo']][1]::create($p['datos'])];
        }, $validadas);
    }
}
