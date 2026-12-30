<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\CreditoController;
use App\Models\Credito;
use App\Support\Creditos\Cartera;
use App\Support\Creditos\Recordatorios;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las dos páginas sin inicio de sesión de un crédito, ambas con URL firmada y con límite de intentos:
 * - firma: la tablet de la tienda o el celular del cliente (un solo uso);
 * - documentos: el celular escanea los documentos del cliente desde el QR del panel (30 minutos).
 */
class CreditoPublicoController extends Controller
{
    public function firma(Request $request, Credito $credito, string $nonce): Response
    {
        if (! $this->firmable($credito, $nonce)) {
            $recien = $credito->estado === Credito::VIGENTE && $credito->firmado_en?->gt(now()->subMinutes(30));

            return Inertia::render('Creditos/Firmar', ['estado' => $recien ? 'firmado' : 'cerrado', 'codigo' => $credito->codigo, 'correo' => $recien ? $credito->correo : null])
                ->toResponse($request)->setStatusCode($recien ? 200 : 410);
        }

        $html = view('pdf.credito._estilos')->render() . view('pdf.credito._cuerpo', Cartera::datos($credito, true))->render()
            . '<div class="ct-titulo">Cláusulas</div>' . view('pdf.credito._clausulas', Cartera::datos($credito, true))->render();

        return Inertia::render('Creditos/Firmar', [
            'estado'   => 'pendiente',
            'codigo'   => $credito->codigo,
            'contrato' => $html,
            'garante'  => $credito->garante['nombre'] ?? null,
            'mdm'      => $credito->mdm,
            'tienda'   => ['firmante' => $credito->firmante_tienda, 'firmada' => (bool) $credito->firma_tienda],
            'postUrl'  => $request->fullUrl(),
        ])->toResponse($request);
    }

    public function firmar(Request $request, Credito $credito, string $nonce): RedirectResponse|Response
    {
        if (! $this->firmable($credito, $nonce)) {
            abort(410, 'Este enlace de firma ya se usó o venció.');
        }

        $d = $request->validate([
            'nombre'         => 'required|string|max:255',
            'ci'             => 'required|string|max:30',
            'acepta_contrato' => 'accepted',
            'acepta_datos'   => 'accepted',
            'buro'           => 'boolean',
            'mdm'            => 'boolean',
            'firma_cliente'  => 'required|string|max:800000',
            'firma_garante'  => [Rule::requiredIf(filled($credito->garante['nombre'] ?? null)), 'nullable', 'string', 'max:800000'],
            'firma_tienda'   => [Rule::requiredIf(! $credito->firma_tienda), 'nullable', 'string', 'max:800000'],
        ], [
            'acepta_contrato.accepted' => 'Marca que leíste y aceptas el contrato y el cronograma.',
            'acepta_datos.accepted'    => 'Marca que autorizas el uso de tus datos para este crédito.',
            'firma_cliente.required'   => 'Falta la firma del cliente.',
            'firma_garante.required'   => 'Falta la firma del garante.',
            'firma_tienda.required'    => 'Falta la firma de quien atiende por la tienda.',
        ]);

        if (self::normalizar($d['nombre']) !== self::normalizar($credito->nombre)) {
            throw ValidationException::withMessages(['nombre' => 'El nombre no coincide con el del contrato. Escríbelo completo, como figura en el carnet.']);
        }
        $ci = self::normalizar($d['ci'], true);
        if (! in_array($ci, [self::normalizar($credito->ci_numero, true), self::normalizar($credito->ci_numero . $credito->ci_complemento, true)], true)) {
            throw ValidationException::withMessages(['ci' => 'El carnet no coincide con el del contrato.']);
        }

        Cartera::firmar($credito, [
            'cliente' => self::png($d['firma_cliente'], 'firma_cliente'),
            'garante' => filled($d['firma_garante'] ?? null) ? self::png($d['firma_garante'], 'firma_garante') : null,
            'tienda'  => filled($d['firma_tienda'] ?? null) ? self::png($d['firma_tienda'], 'firma_tienda') : null,
        ], (string) $credito->firmante_tienda, (bool) ($d['buro'] ?? false), (bool) ($d['mdm'] ?? false), (string) $request->ip(), (string) $request->userAgent());

        return redirect()->to($request->fullUrl());
    }

    private function firmable(Credito $credito, string $nonce): bool
    {
        return $credito->estado === Credito::POR_FIRMAR && $credito->firma_nonce && hash_equals($credito->firma_nonce, $nonce);
    }

    /** Decodifica una firma «data:image/png;base64,…» y comprueba que de verdad es un PNG razonable. */
    public static function png(string $dataUrl, string $campo): string
    {
        $bytes = base64_decode(Str::after($dataUrl, 'data:image/png;base64,'), true);
        $info = $bytes ? @getimagesizefromstring($bytes) : false;
        if (! str_starts_with($dataUrl, 'data:image/png;base64,') || ! $info || $info[2] !== IMAGETYPE_PNG || $info[0] < 50 || $info[1] < 20 || strlen($bytes) > 600_000) {
            throw ValidationException::withMessages([$campo => 'La firma no se pudo leer. Bórrala y vuelve a firmar.']);
        }

        return $bytes;
    }

    /** Minúsculas, sin tildes, sin espacios repetidos; con $soloAlfanumerico, solo letras y números. */
    private static function normalizar(?string $texto, bool $soloAlfanumerico = false): string
    {
        $t = Str::of(Str::ascii((string) $texto))->lower()->squish()->toString();

        return $soloAlfanumerico ? preg_replace('/[^a-z0-9]/', '', $t) : $t;
    }

    /* ─── Documentos desde el celular ─── */

    public function documentos(Request $request, Credito $credito): Response
    {
        $abierto = $credito->estado === Credito::POR_FIRMAR;
        $credito->load('documentos');

        return Inertia::render('Creditos/Documentos', [
            'abierto'  => $abierto,
            'codigo'   => $credito->codigo,
            'nombre'   => Recordatorios::nombreDePila($credito),
            'expira'   => (int) $request->query('expires'),
            'postUrl'  => $request->fullUrl(),
            'maxKb'    => (int) config('creditos.documento_max_kb', 10240),
            'requisitos' => $abierto ? collect(Credito::REQUISITOS[$credito->tipo_cliente] ?? [])->map(fn ($tipo) => [
                'tipo' => $tipo, 'label' => Credito::DOCUMENTOS[$tipo], 'varios' => in_array($tipo, Credito::VARIOS, true),
                'cantidad' => $credito->documentos->where('tipo', $tipo)->count(),
            ])->values() : [],
        ])->toResponse($request)->setStatusCode($abierto ? 200 : 410);
    }

    public function subirDocumento(Request $request, Credito $credito): RedirectResponse
    {
        abort_unless($credito->estado === Credito::POR_FIRMAR, 410, 'Este crédito ya no recibe documentos.');
        $d = $request->validate([
            'tipo'    => ['required', Rule::in(Credito::REQUISITOS[$credito->tipo_cliente] ?? [])],
            'archivo' => ['required', 'file', CreditoController::MIMES_DOCUMENTO, 'max:' . (int) config('creditos.documento_max_kb', 10240)],
        ]);
        Cartera::guardarDocumento($credito, $d['tipo'], $d['archivo'], null, 'celular');

        return redirect()->to($request->fullUrl())->with('success', 'Listo, el documento llegó a la tienda.');
    }
}
