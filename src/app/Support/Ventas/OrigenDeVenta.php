<?php

namespace App\Support\Ventas;

use App\Models\Pedido;
use App\Models\Venta;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * De dónde salió una nota de venta (PROTOCOLO-WHATSAPP.md): origen, plataforma, campaña, conjunto, anuncio, canal
 * de cierre, ciudad, envío y comisión del cobro, y el pedido web que la originó. El vendedor es quien la carga.
 *
 * Un pedido web se enlaza a una sola nota (ventas.pedido_id es único): así el panel de Meta cuenta ese ingreso
 * una vez, en la nota, y no otra vez en el pedido.
 */
class OrigenDeVenta
{
    public const ORIGENES = ['meta' => 'Anuncio de Meta', 'organico' => 'Orgánico (redes sin pagar)', 'recomendado' => 'Recomendado', 'local' => 'Pasó por el local', 'web' => 'Tienda web'];

    public const PLATAFORMAS = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'whatsapp' => 'WhatsApp', 'messenger' => 'Messenger', 'audience_network' => 'Audience Network', 'web' => 'Web'];

    public const CANALES = ['whatsapp' => 'WhatsApp', 'web' => 'Tienda web', 'local' => 'En el local', 'telefono' => 'Teléfono'];

    public const CAMPOS = ['origen', 'plataforma', 'campania', 'conjunto', 'anuncio', 'canal_cierre', 'ciudad', 'costo_envio', 'comision_cobro', 'pedido_codigo'];

    public static function reglas(): array
    {
        return [
            'origen'         => ['nullable', Rule::in(array_keys(self::ORIGENES))],
            'plataforma'     => ['nullable', Rule::in(array_keys(self::PLATAFORMAS))],
            'campania'       => ['nullable', 'string', 'max:150'],
            'conjunto'       => ['nullable', 'string', 'max:150'],
            'anuncio'        => ['nullable', 'string', 'max:150'],
            'canal_cierre'   => ['nullable', Rule::in(array_keys(self::CANALES))],
            'ciudad'         => ['nullable', 'string', 'max:80'],
            'costo_envio'    => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'comision_cobro' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'pedido_codigo'  => ['nullable', 'string', 'max:30'],
        ];
    }

    /**
     * Valida y deja los campos en la venta (sin guardar). Si el formulario no trae ninguno, no toca nada:
     * una pantalla vieja que no los conoce no borra lo cargado.
     */
    public static function aplicar(Request $request, Venta $venta): void
    {
        if (! $request->hasAny(self::CAMPOS)) {
            return;
        }

        $datos = $request->validate(self::reglas());

        $pedidoId = null;
        $codigo = trim((string) ($datos['pedido_codigo'] ?? ''));
        if ($codigo !== '') {
            $pedido = Pedido::where('codigo', $codigo)->first();
            if (! $pedido || ! $pedido->pagoConfirmado()) {
                throw ValidationException::withMessages(['pedido_codigo' => 'No hay un pedido web pagado con ese código.']);
            }
            $otra = Venta::where('pedido_id', $pedido->id)->when($venta->exists, fn ($q) => $q->whereKeyNot($venta->id))->value('codigo_nota');
            if ($otra) {
                throw ValidationException::withMessages(['pedido_codigo' => "Ese pedido ya está enlazado a la nota {$otra}."]);
            }
            $pedidoId = $pedido->id;
            // Un pedido web que llegó por un anuncio: si la nota no dice otra cosa, hereda el origen (si no, el
            // tablero no lo contaría ni como pedido, porque ya tiene nota, ni como nota de Meta)
            if ($pedido->vinoDeMeta()) {
                $datos['origen'] ??= 'meta';
                $datos['canal_cierre'] ??= 'web';
                $datos['anuncio'] ??= $pedido->utm_content;
            }
        }

        $texto = fn ($v) => filled($v) ? trim((string) $v) : null;

        $venta->forceFill([
            'origen'         => $datos['origen'] ?? null,
            'plataforma'     => $datos['plataforma'] ?? null,
            'campania'       => $texto($datos['campania'] ?? null),
            'conjunto'       => $texto($datos['conjunto'] ?? null),
            'anuncio'        => $texto($datos['anuncio'] ?? null),
            'canal_cierre'   => $datos['canal_cierre'] ?? null,
            'ciudad'         => $texto($datos['ciudad'] ?? null),
            'costo_envio'    => $datos['costo_envio'] ?? null,
            'comision_cobro' => $datos['comision_cobro'] ?? null,
            'pedido_id'      => $pedidoId,
        ]);
    }

    /** Las opciones para los selectores del formulario. */
    public static function opciones(): array
    {
        $lista = fn (array $a) => collect($a)->map(fn ($l, $v) => ['valor' => $v, 'etiqueta' => $l])->values()->all();

        return ['origenes' => $lista(self::ORIGENES), 'plataformas' => $lista(self::PLATAFORMAS), 'canales' => $lista(self::CANALES)];
    }
}
