<?php

namespace App\Http\Controllers;

use App\Mail\ConstanciaDeReemplazo;
use App\Models\Venta;
use App\Models\VentaReemplazo;
use App\Support\Documentos\Contacto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * «Cambio de equipo» en Editar venta: el equipo vendido vuelve a la tienda y se entrega otro en un plazo. Guarda el
 * cambio y, si se pide, le manda al cliente la constancia por correo (con el PDF adjunto).
 */
class VentaReemplazoController extends Controller
{
    public function guardar(Request $request, Venta $venta)
    {
        $this->autorizar($venta);

        $datos = $request->validate([
            'equipo'      => ['required', 'string', 'max:255'],
            'motivo'      => ['required', 'string', 'max:255'],
            'recibido_en' => ['required', 'date'],
            'plazo_dias'  => ['required', 'integer', 'min:1', 'max:365'],
            'notas'       => ['nullable', 'string', 'max:2000'],
            'estado'      => ['required', 'in:' . VentaReemplazo::PENDIENTE . ',' . VentaReemplazo::ENTREGADO],
            'enviar'      => ['boolean'],
            'correo'      => ['nullable', 'email:rfc', 'max:191'],
        ], [
            'equipo.required'      => 'Escribe qué equipo dejó el cliente.',
            'motivo.required'      => 'Escribe el motivo del cambio.',
            'recibido_en.required' => 'Elige el día en que se recibió el equipo.',
            'plazo_dias.*'         => 'El plazo va en días, de 1 a 365.',
            'correo.email'         => 'Revisa el correo.',
        ]);

        $reemplazo = $venta->reemplazo ?? new VentaReemplazo(['venta_id' => $venta->id, 'user_id' => $request->user()->id]);
        $entregado = $datos['estado'] === VentaReemplazo::ENTREGADO;
        $reemplazo->fill([
            'equipo'       => trim($datos['equipo']),
            'motivo'       => trim($datos['motivo']),
            'recibido_en'  => $datos['recibido_en'],
            'plazo_dias'   => $datos['plazo_dias'],
            'notas'        => filled($datos['notas'] ?? null) ? trim($datos['notas']) : null,
            'estado'       => $datos['estado'],
            'entregado_en' => $entregado ? ($reemplazo->entregado_en ?? now()->toDateString()) : null,
        ])->save();

        if (! ($datos['enviar'] ?? false)) {
            return back()->with('success', $entregado ? 'El cambio quedó marcado como entregado.' : 'El cambio de equipo quedó guardado.');
        }

        if ($entregado) {
            return back()->with('error', 'El cambio ya se entregó: la constancia ya no corresponde.');
        }

        $correo = Str::lower(trim((string) ($datos['correo'] ?? ''))) ?: Str::lower(trim((string) $venta->correo_cliente));
        if ($correo === '') {
            return back()->withErrors(['correo' => 'Escribe el correo del cliente.']);
        }

        // Un correo nuevo queda guardado en la venta y en Clientes, igual que con la nota de venta
        if ($correo !== Str::lower(trim((string) $venta->correo_cliente))) {
            $venta->forceFill(['correo_cliente' => $correo])->save();
        }
        Contacto::recordar($venta->nombre_cliente, $venta->telefono_cliente, $correo, $venta->user_id);

        Mail::to($correo)->queue(new ConstanciaDeReemplazo($reemplazo));
        $reemplazo->forceFill(['constancia_enviada_en' => now()])->save();

        return back()->with('success', "Constancia enviada a {$correo}.");
    }

    public function quitar(Venta $venta)
    {
        $this->autorizar($venta);
        $venta->reemplazo?->delete();

        return back()->with('success', 'Se quitó el cambio de equipo de esta venta.');
    }

    /** Igual que en VentaController: el vendedor solo toca las ventas que registró. */
    private function autorizar(Venta $venta): void
    {
        if (auth()->user()->rol === 'vendedor' && (int) $venta->user_id !== (int) auth()->id()) {
            abort(404);
        }
    }
}
