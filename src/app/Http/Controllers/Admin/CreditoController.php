<?php

namespace App\Http\Controllers\Admin;

use App\Support\Ventas\PermutasRecibidas;
use App\Http\Controllers\Controller;
use App\Http\Controllers\CreditoPublicoController;
use App\Models\Cliente;
use App\Models\Credito;
use App\Models\CreditoDocumento;
use App\Models\CreditoEvento;
use App\Models\CreditoPago;
use App\Models\CreditoPermuta;
use App\Support\Creditos\Cartera;
use App\Support\Creditos\Plan;
use App\Support\Creditos\Recordatorios;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Ventas a crédito: lista, alta, ficha, documentos, firma, pagos, recordatorios y cierre. */
class CreditoController extends Controller
{
    public const MIMES_DOCUMENTO = 'mimes:jpg,jpeg,png,webp,heic,heif,pdf';

    public function index(Request $request): Response
    {
        $estado = $request->string('estado')->toString();
        $creditos = Credito::with('cuotas')->latest('id')
            ->when($estado && $estado !== 'mora', fn ($q) => $q->where('estado', $estado))
            ->when($estado === 'mora', fn ($q) => $q->where('estado', Credito::VIGENTE))
            ->limit(500)->get()
            ->map(fn (Credito $c) => $this->fila($c))
            ->when($estado === 'mora', fn ($l) => $l->filter(fn ($f) => $f['dias_atraso'] > 0)->values());

        $vigentes = Credito::where('estado', Credito::VIGENTE)->with('cuotas')->get();

        return Inertia::render('Admin/Creditos/Index', [
            'creditos' => $creditos->values(),
            'filtro'   => $estado,
            'estados'  => Credito::ESTADOS,
            'kpis'     => [
                'saldo'    => round($vigentes->sum(fn ($c) => $c->saldo()), 2),
                'cobrado'  => round((float) CreditoPago::whereNull('anulado_en')->whereBetween('pagado_el', [today()->startOfMonth()->toDateString(), today()->endOfMonth()->toDateString()])->sum('monto'), 2),
                'vigentes' => $vigentes->count(),
                'en_mora'  => $vigentes->filter(fn ($c) => $c->diasAtraso() > 0)->count(),
            ],
            'recordatorios' => Recordatorios::deHoy(),
        ]);
    }

    private function fila(Credito $c): array
    {
        $proxima = in_array($c->estado, [Credito::POR_FIRMAR, Credito::VIGENTE], true) ? $c->proximaCuota() : null;

        return [
            'id' => $c->id, 'codigo' => $c->codigo, 'estado' => $c->estado, 'nombre' => $c->nombre, 'telefono' => $c->telefono,
            'equipo' => $c->nombreEquipo(), 'saldo' => $c->saldo(), 'total' => $c->total_a_pagar, 'dias_atraso' => $c->diasAtraso(),
            'proxima' => $proxima ? ['numero' => $proxima->numero, 'vence' => $proxima->vence_el->toDateString(), 'monto' => $proxima->pendiente()] : null,
        ];
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Creditos/Create', [
            'equipos' => Cartera::equiposDisponibles(),
            'formularioPermuta' => PermutasRecibidas::formulario(),
            'config'  => [
                'recargo_mensual' => Plan::recargoMensual(),
                'inicial_minima' => (float) config('creditos.inicial_minima', 0),
                'cuotas_por_defecto' => (int) config('creditos.cuotas_por_defecto', 4),
                'inicial_por_defecto' => (float) config('creditos.inicial_por_defecto', 50),
                'plazo_maximo' => (int) config('creditos.plazo_maximo_meses', 24),
                'ciudad' => config('creditos.ciudad'),
                'tipos_cliente' => Credito::TIPOS_CLIENTE,
                'documentos' => Credito::DOCUMENTOS,
                'requisitos' => Credito::REQUISITOS,
            ],
        ]);
    }

    /** Si el teléfono ya está en clientes o en un crédito anterior, el formulario ofrece sus datos. */
    public function buscarCliente(Request $request): JsonResponse
    {
        $telefono = trim($request->string('telefono')->toString());
        $credito = mb_strlen($telefono) >= 7 ? Credito::where('telefono', $telefono)->latest('id')->first() : null;
        $cliente = mb_strlen($telefono) >= 7 && ! $credito ? Cliente::where('telefono', $telefono)->first() : null;

        return response()->json(['cliente' => match (true) {
            (bool) $credito => $credito->only(['tipo_cliente', 'nombre', 'ci_numero', 'ci_complemento', 'ci_expedido', 'domicilio', 'ciudad', 'correo', 'ocupacion', 'nit', 'referencias'])
                + ['fecha_nacimiento' => $credito->fecha_nacimiento?->toDateString(), 'origen' => "su crédito {$credito->codigo}"],
            (bool) $cliente => ['nombre' => $cliente->nombre, 'correo' => $cliente->correo, 'origen' => 'la lista de clientes'],
            default => null,
        }]);
    }

    public function store(Request $request): RedirectResponse
    {
        $max = (int) config('creditos.plazo_maximo_meses', 24);
        $d = $request->validate([
            'tipo_cliente'   => ['required', Rule::in(array_keys(Credito::TIPOS_CLIENTE))],
            'nombre'         => 'required|string|max:255',
            'ci_numero'      => 'required|string|max:20',
            'ci_complemento' => 'nullable|string|max:5',
            'ci_expedido'    => 'nullable|string|max:5',
            'fecha_nacimiento' => 'nullable|date|before:today',
            'domicilio'      => 'required|string|max:255',
            'ciudad'         => 'required|string|max:60',
            'telefono'       => 'required|string|max:30',
            'correo'         => 'required|email|max:255',
            'ocupacion'      => 'nullable|string|max:255',
            'nit'            => 'nullable|required_if:tipo_cliente,independiente|string|max:20',
            'referencias'    => 'required|array|size:2',
            'referencias.*.nombre'   => 'required|string|max:120',
            'referencias.*.telefono' => 'required|string|max:30',
            'referencias.*.relacion' => 'required|string|max:60',
            'garante'            => 'nullable|array',
            'garante.nombre'     => 'nullable|string|max:255',
            'garante.ci'         => 'nullable|required_with:garante.nombre|string|max:30',
            'garante.telefono'   => 'nullable|required_with:garante.nombre|string|max:30',
            'garante.domicilio'  => 'nullable|required_with:garante.nombre|string|max:255',
            'ciudad_entrega'  => 'nullable|string|max:60',
            'envio_sin_costo' => 'boolean',
            'mdm'             => 'boolean',
            'equipo_tipo'    => ['required', Rule::in(array_keys(Credito::EQUIPOS))],
            'equipo_id'      => 'required|integer',
            'permutas'       => 'nullable|array|list|max:' . PermutasRecibidas::MAXIMO,
            'permutas.*.tipo'  => ['required', Rule::in(array_keys(CreditoPermuta::COLUMNAS))],
            'permutas.*.datos' => 'required|array',
            'plan'           => ['required', Rule::in([Plan::TIENDA, Plan::INICIAL])],
            'modo'           => ['required', Rule::in(Plan::MODOS)],
            'precio_credito' => 'nullable|required_if:modo,precio|numeric|min:1',
            'ganancia_mes'   => 'nullable|required_if:modo,ganancia|numeric|min:0',
            'inicial_modo'   => ['nullable', Rule::in(['pct', 'bs'])],
            'inicial_pct'    => 'nullable|required_if:inicial_modo,pct|numeric|min:0|max:99',
            'cuota_inicial'  => 'nullable|numeric|min:0',
            'numero_cuotas'  => ['required', 'integer', $request->input('plan') === Plan::TIENDA ? 'min:2' : 'min:1', "max:{$max}"],
            'fecha_primera_cuota' => 'nullable|required_if:plan,inicial|date|after:today',
        ], [
            'nit.required_if'  => 'Sin NIT no hay crédito para un independiente: ofrécele contado o permuta.',
            'numero_cuotas.max' => "El crédito es de {$max} cuotas como máximo, después de lo que paga al firmar.",
            'referencias.size' => 'Hacen falta dos referencias personales.',
        ]);

        // Cada equipo que entrega el cliente, con las mismas reglas de su inventario; su valor es el que se le reconoce
        $d['permutas'] = array_map(fn ($p) => $p + ['valor' => round((float) ($p['datos']['precio_costo'] ?? 0), 2)],
            PermutasRecibidas::validar($request->input('permutas') ?? [], fn (int $i, string $campo) => "permutas.$i.$campo",
                // El equipo que llega sin procedencia queda anclado al cliente del crédito, como en la venta
                PermutasRecibidas::procedenciaDe($d['nombre'], $d['telefono'], $d['correo'])));

        $credito = Cartera::crear($d, $request->user()->id);

        return redirect()->route('admin.creditos.show', $credito)->with('success', "Crédito {$credito->codigo} creado. Carga los documentos y pásalo a firmar.");
    }

    public function show(Request $request, Credito $credito): Response
    {
        $credito->load(['cuotas', 'pagos.usuario:id,name', 'eventos.usuario:id,name', 'documentos', 'permutas', 'usuario:id,name']);
        $datos = Cartera::datos($credito);

        return Inertia::render('Admin/Creditos/Show', [
            'credito' => collect($credito->attributesToArray())->except(['firma_cliente', 'firma_garante', 'firma_tienda', 'firma_nonce'])->all() + [
                'estado_label' => Credito::ESTADOS[$credito->estado], 'saldo' => $credito->saldo(), 'pagado' => $credito->pagado(),
                'dias_atraso' => $credito->diasAtraso(), 'resumen' => Cartera::resumenPlan($credito), 'equipo_nombre' => $credito->nombreEquipo(),
                'tipo_cliente_label' => Credito::TIPOS_CLIENTE[$credito->tipo_cliente] ?? $credito->tipo_cliente,
                'primera_al_firmar' => $credito->primeraAlFirmar(), 'creado_por' => $credito->usuario?->name,
                'tiene_firma_tienda' => (bool) $credito->firma_tienda,
            ],
            'cuotas' => $credito->cuotas->map(fn ($q) => $q->only(['id', 'numero', 'capital', 'interes', 'monto', 'pagado', 'saldo_restante']) + [
                'vence_el' => $q->vence_el->toDateString(), 'pagada_el' => $q->pagada_el?->toDateString(),
                'pendiente' => $q->pendiente(), 'dias' => Recordatorios::dias($q),
            ])->values(),
            'pagos' => $credito->pagos->map(fn ($p) => $p->only(['id', 'monto', 'metodo', 'nota', 'liquidacion', 'motivo_anulacion']) + [
                'pagado_el' => $p->pagado_el->toDateString(), 'anulado_en' => $p->anulado_en?->toIso8601String(),
                'metodo_label' => CreditoPago::METODOS[$p->metodo] ?? $p->metodo, 'usuario' => $p->usuario?->name,
            ])->values(),
            'eventos' => $credito->eventos->map(fn ($e) => $e->only(['id', 'tipo', 'texto', 'atendido_en']) + [
                'cuando' => $e->created_at->toIso8601String(), 'usuario' => $e->usuario?->name, 'proximo_contacto' => $e->proximo_contacto?->toDateString(),
            ])->values(),
            'documentos' => collect(Credito::REQUISITOS[$credito->tipo_cliente] ?? [])->map(fn ($tipo) => [
                'tipo' => $tipo, 'label' => Credito::DOCUMENTOS[$tipo], 'varios' => in_array($tipo, Credito::VARIOS, true),
                'archivos' => $credito->documentos->where('tipo', $tipo)->values()->map(fn (CreditoDocumento $d) => $d->only(['id', 'nombre_original', 'mime', 'tamano', 'subido_desde']) + [
                    'url' => route('admin.creditos.documentos.ver', [$credito, $d]), 'cuando' => $d->created_at->toIso8601String(),
                ]),
            ])->values(),
            'faltan' => $credito->faltanDocumentos(),
            'permutas' => $datos['permutas'],
            'liquidacion' => Cartera::liquidacion($credito),
            'riesgo' => Cartera::frenteALaLista($credito), // solo para el personal
            'metodos' => CreditoPago::METODOS,
            'tiposEvento' => ['nota' => 'Nota', 'llamada' => 'Llamada', 'mensaje' => 'Mensaje'],
            'puedeAnularPagos' => $request->user()->isAdmin(),
        ]);
    }

    /* ─── Documentos ─── */

    public function subirDocumento(Request $request, Credito $credito): RedirectResponse
    {
        $d = $request->validate([
            'tipo'    => ['required', Rule::in(Credito::REQUISITOS[$credito->tipo_cliente] ?? [])],
            'archivo' => ['required', 'file', self::MIMES_DOCUMENTO, 'max:' . (int) config('creditos.documento_max_kb', 10240)],
        ]);
        Cartera::guardarDocumento($credito, $d['tipo'], $d['archivo'], $request->user()->id, 'panel');

        return back()->with('success', 'Documento cargado.');
    }

    public function verDocumento(Credito $credito, CreditoDocumento $documento): HttpResponse
    {
        abort_unless($documento->credito_id === $credito->id && Storage::disk(Cartera::DISCO)->exists($documento->ruta), 404);

        return Storage::disk(Cartera::DISCO)->response($documento->ruta, $documento->nombre_original, [
            'Content-Type' => $documento->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    public function borrarDocumento(Request $request, Credito $credito, CreditoDocumento $documento): RedirectResponse
    {
        abort_unless($documento->credito_id === $credito->id, 404);
        Cartera::borrarDocumento($documento, $request->user()->id);

        return back()->with('success', 'Documento borrado.');
    }

    /** URL firmada de 30 minutos para el QR: el celular sube los documentos de este crédito sin iniciar sesión. */
    public function enlaceDocumentos(Request $request, Credito $credito): JsonResponse
    {
        if ($credito->estado !== Credito::POR_FIRMAR) {
            throw ValidationException::withMessages(['documentos' => 'Los documentos se cargan antes de firmar.']);
        }
        $credito->registrar('documento', 'Se abrió el QR para escanear documentos con el celular (' . config('creditos.documentos_minutos', 30) . ' min).', $request->user()->id);

        return response()->json(['url' => Cartera::enlaceDeDocumentos($credito), 'minutos' => (int) config('creditos.documentos_minutos', 30)]);
    }

    /* ─── Firma ─── */

    /** Enlace de un solo uso: en la tablet (2 h) o para el celular del cliente (48 h, con la firma de la tienda hecha antes). */
    public function enlaceFirma(Request $request, Credito $credito): JsonResponse
    {
        $d = $request->validate(['remoto' => 'boolean', 'firma_tienda' => 'nullable|required_if:remoto,true|string|max:800000', 'revise_riesgo' => 'boolean']);
        $remoto = (bool) ($d['remoto'] ?? false);
        $png = $remoto ? CreditoPublicoController::png($d['firma_tienda'] ?? '', 'firma_tienda') : null;

        $url = Cartera::enlaceDeFirma($credito, $request->user()->name, $remoto, $png, (bool) ($d['revise_riesgo'] ?? false), $request->user()->id);

        return response()->json(['url' => $url, 'horas' => (int) config($remoto ? 'creditos.firma_horas_remota' : 'creditos.firma_horas')]);
    }

    /* ─── Pagos ─── */

    public function pagar(Request $request, Credito $credito): RedirectResponse
    {
        $d = $request->validate([
            'monto'     => 'required|numeric|min:0.01',
            'metodo'    => ['required', Rule::in(array_keys(CreditoPago::METODOS))],
            'pagado_el' => 'required|date|before_or_equal:today',
            'nota'      => 'nullable|string|max:255',
        ]);
        Cartera::pagar($credito, (float) $d['monto'], $d['metodo'], $d['pagado_el'], $d['nota'] ?? null, $request->user()->id);

        return back()->with('success', $credito->refresh()->estado === Credito::PAGADO ? '¡Crédito pagado! Se envió la constancia al cliente.' : 'Pago registrado y recibo enviado al cliente.');
    }

    public function liquidar(Request $request, Credito $credito): RedirectResponse
    {
        $d = $request->validate(['metodo' => ['required', Rule::in(array_keys(CreditoPago::METODOS))], 'nota' => 'nullable|string|max:255']);
        Cartera::pagar($credito, null, $d['metodo'], today()->toDateString(), $d['nota'] ?? null, $request->user()->id, true);

        return back()->with('success', 'Crédito liquidado sin penalidad. Se envió la constancia al cliente.');
    }

    public function anularPago(Request $request, Credito $credito, CreditoPago $pago): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403, 'Solo un administrador anula pagos.');
        abort_unless($pago->credito_id === $credito->id, 404);
        $d = $request->validate(['motivo' => 'required|string|min:5|max:255']);
        Cartera::anularPago($pago, $d['motivo'], $request->user()->id);

        return back()->with('success', 'Pago anulado. Quedó en la bitácora.');
    }

    /* ─── Bitácora y recordatorios ─── */

    public function evento(Request $request, Credito $credito): RedirectResponse
    {
        $d = $request->validate([
            'tipo'  => ['required', Rule::in(CreditoEvento::MANUALES)],
            'texto' => 'required|string|max:2000',
            'proximo_contacto' => 'nullable|date|after_or_equal:today',
        ]);
        $credito->registrar($d['tipo'], $d['texto'], $request->user()->id, ['proximo_contacto' => $d['proximo_contacto'] ?? null]);

        return back()->with('success', 'Anotado en la bitácora.');
    }

    /** «Hecho» de un recordatorio de hoy: de una cuota (no vuelve a salir hoy) o de un próximo contacto. */
    public function hecho(Request $request, Credito $credito): RedirectResponse
    {
        $d = $request->validate(['cuota' => 'nullable|integer', 'evento' => 'nullable|integer', 'accion' => 'nullable|string|max:20']);

        if (! empty($d['evento'])) {
            $evento = $credito->eventos()->whereKey($d['evento'])->firstOrFail();
            $evento->forceFill(['atendido_en' => now()])->save();
            $credito->registrar('nota', "Contacto acordado atendido: {$evento->texto}", $request->user()->id);
        } elseif (! empty($d['cuota'])) {
            $clave = "hecho:{$d['cuota']}:" . today()->toDateString();
            if (! $credito->eventos()->where('clave', $clave)->exists()) {
                $credito->registrar('nota', 'Recordatorio de hoy atendido (' . ($d['accion'] ?? 'recordar') . ") por la cuota {$d['cuota']}.", $request->user()->id, ['clave' => $clave]);
            }
        }

        return back()->with('success', 'Listo, quedó anotado.');
    }

    public function traspasarImei(Request $request, Credito $credito): RedirectResponse
    {
        Cartera::traspasarImei($credito, $request->user()->id);

        return back()->with('success', 'Registro de los IMEI traspasado al cliente.');
    }

    /** Fechas de registro: firmas reconocidas ante notario e IMEI registrados a nombre de la tienda en la operadora. */
    public function registros(Request $request, Credito $credito): RedirectResponse
    {
        $d = $request->validate([
            'notario_el' => 'nullable|date|before_or_equal:today',
            'notario_nota' => 'nullable|string|max:255',
            'imei_registrado_el' => 'nullable|date|before_or_equal:today',
        ]);
        $antes = ['notario_el' => $credito->notario_el?->toDateString(), 'imei_registrado_el' => $credito->imei_registrado_el?->toDateString()];
        $credito->update($d);

        $cambios = [];
        if (($d['notario_el'] ?? null) !== $antes['notario_el']) {
            $cambios[] = 'firmas reconocidas ante notario el ' . ($d['notario_el'] ?? '—') . (filled($d['notario_nota'] ?? null) ? " ({$d['notario_nota']})" : '');
        }
        if (($d['imei_registrado_el'] ?? null) !== $antes['imei_registrado_el']) {
            $cambios[] = 'IMEI registrados a nombre de la tienda en la operadora el ' . ($d['imei_registrado_el'] ?? '—');
        }
        if ($cambios) {
            $credito->registrar('registro', ucfirst(implode('; ', $cambios)) . '.', $request->user()->id);
        }

        return back()->with('success', 'Datos guardados.');
    }

    /* ─── PDF y correo ─── */

    public function contrato(Credito $credito): HttpResponse
    {
        if ($credito->contrato_pdf && Storage::disk(Cartera::DISCO)->exists($credito->contrato_pdf)) {
            return Storage::disk(Cartera::DISCO)->response($credito->contrato_pdf, "contrato-{$credito->codigo}.pdf", ['Content-Type' => 'application/pdf'], 'inline');
        }

        return Cartera::contratoPdf($credito)->stream("contrato-{$credito->codigo}-borrador.pdf");
    }

    public function papel(Credito $credito): HttpResponse
    {
        return Cartera::papelPdf($credito)->stream("contrato-y-pagares-{$credito->codigo}.pdf");
    }

    public function pagare(Credito $credito): HttpResponse
    {
        return Cartera::pagarePdf($credito)->stream("pagares-{$credito->codigo}.pdf");
    }

    public function constancia(Credito $credito): HttpResponse
    {
        abort_unless($credito->estado === Credito::PAGADO, 404);

        return Cartera::constanciaPdf($credito)->stream("constancia-{$credito->codigo}.pdf");
    }

    public function reenviarContrato(Request $request, Credito $credito): RedirectResponse
    {
        if (! $credito->contrato_pdf) {
            return back()->with('error', 'El contrato todavía no está firmado.');
        }

        return Cartera::enviarContrato($credito, $request->user()->id)
            ? back()->with('success', "Contrato reenviado a {$credito->correo}.")
            : back()->with('error', 'No se pudo enviar el correo. Revisa la configuración del correo.');
    }

    /* ─── Cierre ─── */

    /** Incumplimiento grave: se resuelve el contrato y, si el equipo volvió, regresa al inventario. Manual y con motivo. */
    public function resolver(Request $request, Credito $credito): RedirectResponse
    {
        $d = $request->validate(['motivo' => 'required|string|min:10|max:2000', 'devolver' => 'boolean']);
        if ($credito->estado !== Credito::VIGENTE) {
            return back()->with('error', 'Solo se resuelve un crédito vigente.');
        }

        DB::transaction(function () use ($credito, $d, $request) {
            $credito->forceFill(['estado' => Credito::RESUELTO, 'cerrado_en' => now(), 'motivo_cierre' => $d['motivo']])->save();
            $texto = "Contrato resuelto. Motivo: {$d['motivo']}";
            $equipo = ($d['devolver'] ?? false) ? $credito->equipoInventario() : null;
            if ($equipo && $equipo->estado === 'vendido') {
                $equipo->estado = 'disponible';
                $equipo->save();
                $texto .= ' El equipo volvió al inventario como disponible.';
            }
            $credito->registrar('resolucion', $texto, $request->user()->id);
        });

        return back()->with('success', 'Contrato resuelto y anotado en la bitácora.');
    }

    public function anular(Request $request, Credito $credito): RedirectResponse
    {
        $d = $request->validate(['motivo' => 'required|string|min:5|max:2000']);
        if ($credito->estado !== Credito::POR_FIRMAR) {
            return back()->with('error', 'Solo se anula un crédito sin firmar.');
        }
        $credito->forceFill(['estado' => Credito::ANULADO, 'firma_nonce' => null, 'cerrado_en' => now(), 'motivo_cierre' => $d['motivo']])->save();
        $credito->registrar('anulacion', "Crédito anulado antes de firmar. Motivo: {$d['motivo']}", $request->user()->id);

        return back()->with('success', 'Crédito anulado. El equipo sigue disponible.');
    }
}
