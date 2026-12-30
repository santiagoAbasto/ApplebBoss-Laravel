<?php

namespace App\Support\Creditos;

use App\Support\Ventas\PermutasRecibidas;
use App\Mail\CorreoDeCredito;
use App\Models\Cliente;
use App\Models\Credito;
use App\Models\CreditoDocumento;
use App\Models\CreditoPago;
use App\Models\CreditoPermuta;
use App\Models\ReservaItem;
use App\Services\GeneradorCodigos;
use App\Support\Documentos\Contacto;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Lo que le pasa a un crédito: se crea, se suben los documentos, se firma, se paga (en partes o todo de una vez sin
 * penalidad), se cierra y se traspasa el registro de los IMEI al cliente. Cada paso deja su línea en la bitácora.
 * Los archivos (documentos, firmas, contrato) van al disco privado. El sistema no cobra mora ni gastos solo: la mora es del contrato.
 */
final class Cartera
{
    public const DISCO = 'local'; // storage/app/private

    /* ─── Equipo ─────────────────────────────────────────────────────────── */

    /** Equipos que se pueden vender a crédito hoy: de la tienda (no del proveedor), disponibles, sin reserva ni otro crédito. */
    public static function equiposDisponibles(): array
    {
        $lista = [];
        foreach (Credito::EQUIPOS as $tipo => [$clase]) {
            foreach ($clase::where('estado', 'disponible')->where('es_proveedor', false)->whereNotIn('id', self::ocupados($tipo))->get() as $equipo) {
                $lista[] = self::ficha($tipo, $equipo) + ['id' => $equipo->id, 'precio_venta' => round((float) $equipo->precio_venta, 2)];
            }
        }

        return $lista;
    }

    /** Ids de un tipo de equipo apartados en una reserva activa o en un crédito por firmar. */
    private static function ocupados(string $tipo): array
    {
        return ReservaItem::where('tipo', $tipo)->whereHas('reserva', fn ($q) => $q->where('estado', 'activa'))->pluck('producto_id')
            ->merge(Credito::where('equipo_tipo', $tipo)->where('estado', Credito::POR_FIRMAR)->pluck('equipo_id'))
            ->map(fn ($id) => (int) $id)->all();
    }

    /** Lo que identifica la unidad y va al contrato. El costo nunca. */
    public static function ficha(string $tipo, Model $e): array
    {
        $modelo = $e->modelo ?? $e->nombre;
        $capacidad = $e->capacidad ?? $e->almacenamiento ?? null;

        return [
            'tipo'         => $tipo,
            'tipo_label'   => Credito::EQUIPOS[$tipo][1],
            'nombre'       => $modelo,
            'modelo'       => $modelo,
            'marca'        => $e->marca ?? 'Apple',
            'capacidad'    => $capacidad,
            'procesador'   => $e->procesador ?? null,
            'ram'          => $e->ram ?? null,
            'color'        => $e->color,
            'condicion'    => $e->condicion,
            'sim'          => ['fisico' => 'SIM física', 'esim' => 'eSIM'][$e->sim ?? ''] ?? null,
            'bateria'      => filled($e->bateria) ? (is_numeric($e->bateria) ? $e->bateria . ' %' : $e->bateria) : null,
            'imei_1'       => $e->imei_1 ?? null,
            'imei_2'       => $e->imei_2 ?? null,
            'numero_serie' => $e->numero_serie,
            'garantia_meses' => (int) config('documentos.garantia.meses.' . (str_contains(mb_strtolower((string) $e->condicion), 'semi') ? 'equipo_seminuevo' : 'equipo_nuevo')),
        ];
    }

    /* ─── Crear ──────────────────────────────────────────────────────────── */

    /** @param array $d datos ya validados por el controlador */
    public static function crear(array $d, int $userId): Credito
    {
        $clase = Credito::EQUIPOS[$d['equipo_tipo']][0];

        $credito = GeneradorCodigos::crearCreditoConCodigo(function (string $codigo) use ($d, $clase, $userId) {
            $equipo = $clase::whereKey($d['equipo_id'])->lockForUpdate()->first();
            if (! $equipo || $equipo->estado !== 'disponible' || $equipo->es_proveedor || in_array((int) $equipo->id, self::ocupados($d['equipo_tipo']), true)) {
                throw ValidationException::withMessages(['equipo_id' => 'Ese equipo ya no está disponible para crédito (vendido, reservado, en otro crédito o del proveedor).']);
            }

            [$plan, $precio, $permuta, $monto, $primera] = self::plan($d, round((float) $equipo->precio_venta, 2));

            $credito = Credito::create([
                'codigo' => $codigo, 'estado' => Credito::POR_FIRMAR, 'user_id' => $userId,
                'tipo_cliente' => $d['tipo_cliente'], 'nombre' => $d['nombre'], 'ci_numero' => $d['ci_numero'],
                'ci_complemento' => $d['ci_complemento'] ?? null, 'ci_expedido' => $d['ci_expedido'] ?? null,
                'fecha_nacimiento' => $d['fecha_nacimiento'] ?? null, 'domicilio' => $d['domicilio'], 'ciudad' => $d['ciudad'],
                'telefono' => $d['telefono'], 'correo' => mb_strtolower($d['correo']), 'ocupacion' => $d['ocupacion'] ?? null,
                'nit' => $d['nit'] ?? null, 'referencias' => array_values($d['referencias']),
                'garante' => filled($d['garante']['nombre'] ?? null) ? $d['garante'] : null,
                'ciudad_entrega' => $d['ciudad_entrega'] ?? null, 'envio_sin_costo' => (bool) ($d['envio_sin_costo'] ?? false),
                'mdm' => (bool) ($d['mdm'] ?? false),
                'equipo_tipo' => $d['equipo_tipo'], 'equipo_id' => $equipo->id, 'equipo' => self::ficha($d['equipo_tipo'], $equipo),
                'plan' => $d['plan'], 'precio_contado' => $equipo->precio_venta, 'precio_credito' => $precio, 'valor_permuta' => $permuta,
                'monto_financiado' => $monto, 'cuota_inicial' => $plan['cuota_inicial'], 'saldo_financiado' => $plan['saldo'],
                'tasa_mensual' => $plan['tasa'], 'numero_cuotas' => $d['numero_cuotas'], 'fecha_primera_cuota' => $primera,
                'cuota_mensual' => $plan['cuota'], 'total_intereses' => $plan['intereses'], 'total_a_pagar' => $plan['total'],
            ]);
            $credito->cuotas()->createMany($plan['cronograma']);
            foreach ($d['permutas'] ?? [] as $p) {
                // Del formulario llegan los datos del equipo (entra al inventario en permuta); un equipo ya cargado llega con su id
                $id = isset($p['datos']) ? PermutasRecibidas::registrar([$p])[0]['equipo']->id : $p['id'];
                $credito->permutas()->create(['tipo' => $p['tipo'], CreditoPermuta::COLUMNAS[$p['tipo']] => $id, 'valor' => round((float) $p['valor'], 2)]);
            }

            return $credito;
        });

        $credito->registrar('creado', 'Crédito creado: ' . self::resumenPlan($credito) . ' Total a pagar Bs ' . self::bs($credito->total_a_pagar) . '.', $userId);
        Contacto::recordar($credito->nombre, $credito->telefono, $credito->correo, $userId);
        $credito->forceFill(['cliente_id' => Cliente::where('telefono', $credito->telefono)->value('id')])->save();

        return $credito;
    }

    /**
     * El plan del formulario, según su modo: la lista (por defecto), un precio a crédito o una ganancia por mes. La cuota
     * inicial llega en Bs o en % del contado menos la permuta. El precio a crédito queda entre el contado y la lista
     * publicada (contado + recargo de la lista); la permuta se descuenta. Todo se recalcula aquí: el servidor no confía
     * en las cuentas del navegador.
     *
     * @return array{0: array, 1: float, 2: float, 3: float, 4: string} [plan, precio a crédito, permuta, total en cuotas, primera fecha]
     */
    public static function plan(array $d, float $contado): array
    {
        $permuta = round(array_sum(array_map(fn ($p) => (float) $p['valor'], $d['permutas'] ?? [])), 2);
        $base = round($contado - $permuta, 2);
        if ($base <= 0) {
            throw ValidationException::withMessages(['permutas' => 'La permuta cubre todo el precio: no queda nada que financiar.']);
        }
        $inicial = 0.0;
        if ($d['plan'] === Plan::INICIAL) {
            $inicial = ($d['inicial_modo'] ?? 'bs') === 'pct'
                ? round($base * (float) $d['inicial_pct'] / 100, 2)
                : round((float) ($d['cuota_inicial'] ?? 0), 2);
            if ($inicial >= $base) {
                throw ValidationException::withMessages(['cuota_inicial' => 'La cuota inicial debe ser menor que lo que queda por pagar (Bs ' . self::bs($base) . ').']);
            }
        }
        $n = (int) $d['numero_cuotas'];
        // Para cuidar el capital: al firmar entra al menos la mitad del contado, en dinero o con la permuta
        $minimo = round($contado * (float) config('creditos.inicial_minima', 0) / 100, 2);
        if (($d['plan'] === Plan::INICIAL ? $inicial : $base / $n) + $permuta + 0.01 < $minimo) {
            throw ValidationException::withMessages([$d['plan'] === Plan::INICIAL ? 'cuota_inicial' : 'numero_cuotas' => 'Al firmar el cliente tiene que entregar al menos Bs '
                . self::bs($minimo) . ' (' . config('creditos.inicial_minima') . ' % del contado), sumando la cuota inicial y la permuta.']);
        }
        $modo = $d['modo'] ?? 'lista';
        $campo = ['precio' => 'precio_credito', 'ganancia' => 'ganancia_mes'][$modo] ?? 'modo';

        $recargo = Plan::recargoSegunModo([
            'modo' => $modo, 'plan' => $d['plan'], 'n' => $n, 'contado' => $contado, 'permuta' => $permuta, 'inicial' => $inicial,
            'precio' => $d['precio_credito'] ?? null, 'ganancia' => $d['ganancia_mes'] ?? null,
        ]);
        $lista = Plan::recargoDeLista($d['plan'], $base, $inicial, $n);
        if ($recargo < 0) {
            throw ValidationException::withMessages([$campo => 'El precio a crédito no puede ser menor que el precio al contado (Bs ' . self::bs($contado) . ').']);
        }
        if ($recargo > $lista + 0.01) {
            throw ValidationException::withMessages([$campo => 'La lista manda: con este plan el precio a crédito llega hasta Bs ' . self::bs($contado + $lista)
                . ' (' . Plan::recargoMensual() . ' % por mes sobre lo que queda debiendo). Baja el precio o la ganancia, o elige más cuotas.']);
        }

        $precio = round($contado + $recargo, 2);
        $primera = $d['plan'] === Plan::INICIAL ? Carbon::parse($d['fecha_primera_cuota']) : today();

        return [Plan::calcular($d['plan'], $base, $inicial, $recargo, $n, $primera, today()), $precio, $permuta, round($precio - $permuta, 2), $primera->toDateString()];
    }

    /**
     * Solo para el personal (formulario y ficha), nunca para el cliente, la firma, el PDF ni los correos: el plan frente a
     * la lista publicada. Verde: no la pasa. Rojo: la pasa (se bajó la lista después de crearlo).
     *
     * @return array{lista: float, recargo_lista: float, ganancia: float, tasa: float, tasa_lista: float, nivel: string}
     */
    public static function frenteALaLista(Credito $c): array
    {
        return Plan::frenteALaLista($c->plan, $c->precio_contado, $c->valor_permuta, $c->plan === Plan::INICIAL ? $c->cuota_inicial : 0,
            $c->numero_cuotas, round($c->precio_credito - $c->precio_contado, 2));
    }

    public static function resumenPlan(Credito $c): string
    {
        return $c->plan === Plan::TIENDA
            ? "{$c->numero_cuotas} cuotas iguales de Bs " . self::bs($c->cuota_mensual) . ', la 1.ª al firmar.'
            : ($c->cuota_inicial > 0 ? 'Cuota inicial de Bs ' . self::bs($c->cuota_inicial) . ' al firmar y ' : '')
                . "{$c->numero_cuotas} " . ($c->numero_cuotas === 1 ? 'cuota mensual' : 'cuotas mensuales') . ' de Bs ' . self::bs($c->cuota_mensual) . '.';
    }

    /* ─── Documentos del cliente ─────────────────────────────────────────── */

    public static function enlaceDeDocumentos(Credito $c): string
    {
        return URL::temporarySignedRoute('creditos.documentos', now()->addMinutes((int) config('creditos.documentos_minutos', 30)), ['credito' => $c->id]);
    }

    /** Guarda un documento. Los de un solo archivo se reemplazan; los extractos se acumulan. Solo antes de firmar. */
    public static function guardarDocumento(Credito $c, string $tipo, UploadedFile $archivo, ?int $userId, string $desde): CreditoDocumento
    {
        if ($c->estado !== Credito::POR_FIRMAR) {
            throw ValidationException::withMessages(['archivo' => 'Los documentos se cargan antes de firmar.']);
        }

        if (! in_array($tipo, Credito::VARIOS, true)) {
            $c->documentos()->where('tipo', $tipo)->get()->each(fn ($d) => self::quitarArchivo($d));
        }

        $doc = $c->documentos()->create([
            'tipo' => $tipo, 'ruta' => $archivo->store("creditos/{$c->id}/documentos", self::DISCO),
            'nombre_original' => mb_substr($archivo->getClientOriginalName() ?: $tipo, 0, 255), 'mime' => $archivo->getMimeType() ?? 'application/octet-stream',
            'tamano' => (int) $archivo->getSize(), 'subido_por' => $userId, 'subido_desde' => $desde,
        ]);
        $c->registrar('documento', 'Se cargó «' . Credito::DOCUMENTOS[$tipo] . '» desde ' . ($desde === 'celular' ? 'el celular (QR)' : 'el panel') . '.', $userId);

        return $doc;
    }

    public static function borrarDocumento(CreditoDocumento $doc, int $userId): void
    {
        if ($doc->credito->estado !== Credito::POR_FIRMAR) {
            throw ValidationException::withMessages(['archivo' => 'Después de firmar, los documentos no se borran: son el respaldo del crédito.']);
        }
        self::quitarArchivo($doc);
        $doc->credito->registrar('documento', 'Se borró «' . Credito::DOCUMENTOS[$doc->tipo] . "» ({$doc->nombre_original}).", $userId);
    }

    private static function quitarArchivo(CreditoDocumento $doc): void
    {
        Storage::disk(self::DISCO)->delete($doc->ruta);
        $doc->delete();
    }

    /* ─── Firmar ─────────────────────────────────────────────────────────── */

    /**
     * La URL de firma, de un solo uso. En la tablet (2 h) firma también quien atiende; para el celular del cliente
     * (otra ciudad, 48 h) quien atiende firma antes, en el panel, y la página solo le pide la firma al cliente.
     */
    public static function enlaceDeFirma(Credito $credito, string $firmante, bool $remoto = false, ?string $firmaTienda = null, bool $revisoRiesgo = false, ?int $userId = null): string
    {
        self::exigirParaFirmar($credito);

        // El rojo no bloquea (decide el dueño), pero alguien tiene que marcar que lo revisó
        $riesgo = self::frenteALaLista($credito);
        if ($riesgo['nivel'] === 'rojo' && ! $credito->riesgo_revisado_en) {
            if (! $revisoRiesgo) {
                throw ValidationException::withMessages(['revise_riesgo' => 'El precio a crédito pasa la lista de hoy: marca «Revisé el precio» para generar el enlace de firma.']);
            }
            $credito->forceFill(['riesgo_revisado_en' => now()])->save();
            $credito->registrar('registro', 'Revisó que el precio a crédito pasa la lista de hoy (Bs ' . self::bs($riesgo['lista']) . ') y decidió seguir.', $userId);
        }

        $ruta = null;
        if ($remoto) {
            $ruta = "creditos/{$credito->id}/firma-tienda.png";
            Storage::disk(self::DISCO)->put($ruta, (string) $firmaTienda);
        }

        $nonce = bin2hex(random_bytes(20));
        $credito->update(['firma_nonce' => $nonce, 'firmante_tienda' => $firmante, 'firma_tienda' => $ruta]);
        $horas = (int) config($remoto ? 'creditos.firma_horas_remota' : 'creditos.firma_horas', $remoto ? 48 : 2);
        $credito->registrar('contrato', $remoto ? "Enlace de firma para el celular del cliente ({$horas} h), firmado antes por {$firmante}." : "Enlace de firma en la tablet ({$horas} h).");

        return URL::temporarySignedRoute('creditos.firma', now()->addHours($horas), ['credito' => $credito->id, 'nonce' => $nonce]);
    }

    public static function exigirParaFirmar(Credito $c): void
    {
        if ($c->estado !== Credito::POR_FIRMAR) {
            throw ValidationException::withMessages(['firma' => 'Este contrato ya no se puede firmar.']);
        }
        if ($faltan = $c->faltanDocumentos()) {
            throw ValidationException::withMessages(['firma' => 'Faltan documentos: ' . implode(', ', array_map(fn ($t) => Credito::DOCUMENTOS[$t], $faltan)) . '.']);
        }
    }

    /**
     * Guarda las firmas y los consentimientos, fecha el cronograma desde hoy, genera el contrato y deja el equipo
     * vendido. Lanza ValidationException si ya no se puede.
     *
     * @param array{cliente: string, garante: ?string, tienda: ?string} $firmas PNG ya validados
     */
    public static function firmar(Credito $credito, array $firmas, string $firmante, bool $buro, bool $mdm, string $ip, string $navegador): Credito
    {
        DB::transaction(function () use ($credito, $firmas, $firmante, $buro, $mdm, $ip, $navegador) {
            $credito = Credito::whereKey($credito->id)->lockForUpdate()->firstOrFail();
            self::exigirParaFirmar($credito);

            $clase = Credito::EQUIPOS[$credito->equipo_tipo][0];
            $equipo = $clase::whereKey($credito->equipo_id)->lockForUpdate()->first();
            if (! $equipo || $equipo->estado !== 'disponible') {
                throw ValidationException::withMessages(['firma' => 'El equipo ya no está disponible en el inventario: no se puede firmar. Avisa a la tienda.']);
            }

            $carpeta = "creditos/{$credito->id}";
            $disco = Storage::disk(self::DISCO);
            $rutas = [];
            foreach ($firmas as $quien => $png) {
                if ($png !== null) {
                    $disco->put($rutas[$quien] = "{$carpeta}/firma-{$quien}.png", $png);
                }
            }

            $credito->forceFill([
                'estado' => Credito::VIGENTE, 'firma_nonce' => null, 'firmado_en' => now(), 'firma_ip' => $ip,
                'firma_navegador' => mb_substr($navegador, 0, 255), 'firmante_tienda' => $firmante,
                'firma_cliente' => $rutas['cliente'], 'firma_garante' => $rutas['garante'] ?? null,
                'firma_tienda' => $rutas['tienda'] ?? $credito->firma_tienda,
                'autoriza_buro_en' => $buro ? now() : null, 'acepta_mdm_en' => $mdm && $credito->mdm ? now() : null,
            ])->save();
            $riesgo = self::frenteALaLista($credito);
            $credito->forceFill(['riesgo_tasa' => $riesgo['tasa'], 'riesgo_nivel' => $riesgo['nivel']])->save();
            self::fecharDesdeHoy($credito);

            $pdf = self::contratoPdf($credito->fresh())->output();
            $ruta = "{$carpeta}/contrato-{$credito->codigo}.pdf";
            $disco->put($ruta, $pdf);
            $credito->forceFill(['contrato_pdf' => $ruta, 'contrato_sha256' => hash('sha256', $pdf)])->save();

            $equipo->estado = 'vendido';
            $equipo->save();

            $credito->registrar('firmado', "Firmado electrónicamente desde la IP {$ip}. Atendió: {$firmante}. "
                . 'Buró de información crediticia: ' . ($buro ? 'autorizó' : 'no autorizó') . '.'
                . ($credito->mdm ? ' Administración del equipo (MDM): ' . ($mdm ? 'aceptó' : 'no aceptó') . '.' : '')
                . " SHA-256 del PDF: {$credito->contrato_sha256}.");
        });

        $credito->refresh();
        self::enviarContrato($credito);

        return $credito;
    }

    /** El cronograma corre desde el día de la firma: en el plan de la tienda la cuota 1 vence hoy; en el otro, la inicial. */
    private static function fecharDesdeHoy(Credito $c): void
    {
        if ($c->plan === Plan::TIENDA) {
            foreach ($c->cuotas()->get() as $q) {
                $q->update(['vence_el' => today()->addMonthsNoOverflow($q->numero - 1)->toDateString()]);
            }
            $c->forceFill(['fecha_primera_cuota' => today()->toDateString()])->save();
        } elseif ($c->primeraAlFirmar()) {
            $c->cuotas()->where('numero', 1)->update(['vence_el' => today()->toDateString()]);
        }
    }

    public static function enviarContrato(Credito $credito, ?int $userId = null): bool
    {
        if (! self::correo($credito, 'contrato', [], true)) {
            return false;
        }
        $credito->forceFill(['contrato_enviado_en' => now()])->save();
        $credito->registrar('contrato', "Contrato con el cronograma enviado a {$credito->correo} (copia a " . config('documentos.correo') . ').', $userId);

        return true;
    }

    /* ─── Pagos ──────────────────────────────────────────────────────────── */

    /**
     * Pago anticipado del total, sin penalidad: capital pendiente más el recargo por plazo que corrió hasta hoy (por días
     * desde el último vencimiento). Nunca el recargo de los meses que no corrieron. null si el crédito no está vigente.
     *
     * @return array{monto: float, ahorro: float, cuotas: array<int, array{interes: float, monto: float}>}|null
     */
    public static function liquidacion(Credito $c): ?array
    {
        if ($c->estado !== Credito::VIGENTE) {
            return null;
        }
        $cuotas = $c->cuotas->values();
        $nuevas = [];
        $enCurso = false;

        foreach ($cuotas as $j => $q) {
            if ($q->vence_el->lte(today())) {
                continue; // ya vencida: su recargo corrió completo
            }
            if (! $enCurso) {
                $desde = $j > 0 ? $cuotas[$j - 1]->vence_el : ($c->firmado_en ?? $q->vence_el)->copy()->startOfDay();
                $periodo = max(1, (int) $desde->diffInDays($q->vence_el));
                $dias = min($periodo, max(0, (int) $desde->diffInDays(today())));
                $interes = round($q->interes * $dias / $periodo, 2);
                $enCurso = true;
            } else {
                $interes = 0.0;
            }
            $nuevas[$q->numero] = ['interes' => $interes, 'monto' => round($q->capital + $interes, 2)];
        }

        $total = round($cuotas->sum(fn ($q) => $nuevas[$q->numero]['monto'] ?? $q->monto), 2);

        return [
            'monto'  => round($total - $c->pagado(), 2),
            'ahorro' => round($cuotas->sum('monto') - $total, 2),
            'cuotas' => $nuevas,
        ];
    }

    /** Registra un pago. Con $liquidar, cobra lo que dice liquidacion() y recalcula el recargo de las cuotas que faltan. */
    public static function pagar(Credito $credito, ?float $monto, string $metodo, string $fecha, ?string $nota, int $userId, bool $liquidar = false): CreditoPago
    {
        $pago = DB::transaction(function () use ($credito, $monto, $metodo, $fecha, $nota, $userId, $liquidar) {
            $credito = Credito::whereKey($credito->id)->lockForUpdate()->with('cuotas')->firstOrFail();
            if ($credito->estado !== Credito::VIGENTE) {
                throw ValidationException::withMessages(['monto' => 'Solo se registran pagos de un crédito vigente (firmado y sin cerrar).']);
            }

            $texto = '';
            if ($liquidar) {
                $liq = self::liquidacion($credito);
                foreach ($liq['cuotas'] as $numero => $valores) {
                    $credito->cuotas->firstWhere('numero', $numero)->update($valores);
                }
                $monto = $liq['monto'];
                $fecha = today()->toDateString();
                $texto = 'Liquidó el total por adelantado, sin penalidad: se descontaron Bs ' . self::bs($liq['ahorro']) . ' del recargo de los meses que no corrieron. ';
            }

            $monto = round((float) $monto, 2);
            $saldo = $credito->saldo();
            if ($monto <= 0 || $monto > $saldo) {
                throw ValidationException::withMessages(['monto' => 'El pago no puede pasar del saldo: Bs ' . self::bs($saldo) . '.']);
            }

            $pago = $credito->pagos()->create(['monto' => $monto, 'metodo' => $metodo, 'pagado_el' => $fecha, 'nota' => $nota, 'user_id' => $userId, 'liquidacion' => $liquidar]);
            $credito->recalcular();
            $credito->registrar('pago', $texto . 'Pagó Bs ' . self::bs($monto) . ' (' . (CreditoPago::METODOS[$metodo] ?? $metodo) . '). Saldo: Bs ' . self::bs($credito->saldo()) . '.' . ($nota ? " {$nota}" : ''), $userId);

            if ($credito->saldo() <= 0) {
                $credito->forceFill(['estado' => Credito::PAGADO, 'pagado_en' => now()])->save();
                $credito->registrar('pagado', 'Saldo en cero: el crédito quedó pagado. Falta traspasar al cliente el registro de los IMEI.', $userId);
            }

            return $pago;
        });

        $credito->refresh()->load('cuotas');
        $proxima = $credito->proximaCuota();
        self::correo($credito, 'recibo', [
            'monto' => $pago->monto, 'metodo' => CreditoPago::METODOS[$metodo] ?? $metodo, 'fecha' => $pago->pagado_el->format('d/m/Y'),
            'saldo' => $credito->saldo(), 'liquidacion' => $liquidar,
            'proxima' => $proxima ? ['numero' => $proxima->numero, 'vence' => $proxima->vence_el->format('d/m/Y'), 'monto' => $proxima->pendiente()] : null,
        ]);

        if ($credito->estado === Credito::PAGADO && ! $credito->constancia_enviada_en && self::correo($credito, 'constancia', [], true)) {
            $credito->forceFill(['constancia_enviada_en' => now()])->save();
            $credito->registrar('constancia', "Constancia de cancelación total y de traspaso del registro de los IMEI enviada a {$credito->correo}, sin costo.");
        }

        return $pago;
    }

    public static function anularPago(CreditoPago $pago, string $motivo, int $userId): void
    {
        DB::transaction(function () use ($pago, $motivo, $userId) {
            $credito = Credito::whereKey($pago->credito_id)->lockForUpdate()->firstOrFail();
            if ($pago->anulado_en) {
                throw ValidationException::withMessages(['motivo' => 'Ese pago ya estaba anulado.']);
            }
            $pago->forceFill(['anulado_en' => now(), 'anulado_por' => $userId, 'motivo_anulacion' => $motivo])->save();
            if ($pago->liquidacion) {
                self::restaurarCronograma($credito);
            }
            $credito->recalcular();
            if ($credito->estado === Credito::PAGADO && $credito->saldo() > 0) {
                $credito->forceFill(['estado' => Credito::VIGENTE, 'pagado_en' => null])->save();
            }
            $credito->registrar('pago_anulado', 'Se anuló el pago de Bs ' . self::bs($pago->monto) . " del {$pago->pagado_el->format('d/m/Y')}. Motivo: {$motivo}. Saldo: Bs " . self::bs($credito->saldo()) . '.', $userId);
        });
    }

    /** Vuelve las cuotas al plan firmado (las fechas no cambian). Se usa al anular una liquidación. */
    private static function restaurarCronograma(Credito $c): void
    {
        $plan = Plan::calcular($c->plan, round($c->precio_contado - $c->valor_permuta, 2), $c->cuota_inicial, round($c->precio_credito - $c->precio_contado, 2),
            $c->numero_cuotas, $c->fecha_primera_cuota, $c->fecha_primera_cuota);
        foreach ($plan['cronograma'] as $fila) {
            $c->cuotas()->where('numero', $fila['numero'])->update(['capital' => $fila['capital'], 'interes' => $fila['interes'], 'monto' => $fila['monto']]);
        }
    }

    public static function traspasarImei(Credito $c, int $userId): void
    {
        if ($c->estado !== Credito::PAGADO || $c->imei_traspasado_en) {
            throw ValidationException::withMessages(['imei' => 'Esta tarea corresponde a un crédito pagado y todavía sin traspaso.']);
        }
        $c->forceFill(['imei_traspasado_en' => now(), 'imei_traspasado_por' => $userId])->save();
        $c->registrar('traspaso', 'Se traspasó al cliente el registro de los IMEI y se levantó la reserva de propiedad.', $userId);
    }

    /* ─── Documentos PDF ─────────────────────────────────────────────────── */

    /** Lo que reciben el contrato, sus cláusulas, el pagaré y la constancia (ver el comentario de cada parcial). */
    public static function datos(Credito $c, bool $enPantalla = false): array
    {
        $c->loadMissing(['cuotas', 'permutas']);
        $f = fn ($d) => $d ? Carbon::parse($d)->format('d/m/Y') : null;
        $ci = trim($c->ci_numero . ($c->ci_complemento ? '-' . $c->ci_complemento : '') . ' ' . ($c->ci_expedido ?? ''));
        $png = fn (?string $ruta) => $ruta && Storage::disk(self::DISCO)->exists($ruta) ? 'data:image/png;base64,' . base64_encode(Storage::disk(self::DISCO)->get($ruta)) : null;

        return [
            'credito'  => $c,
            'ciudad'   => config('creditos.ciudad'),
            'vendedor' => config('creditos.vendedor') + ['nit' => config('documentos.nit')],
            'cliente'  => [
                'tipo' => Credito::TIPOS_CLIENTE[$c->tipo_cliente] ?? $c->tipo_cliente, 'nombre' => $c->nombre, 'ci' => $ci,
                'fecha_nacimiento' => $f($c->fecha_nacimiento), 'domicilio' => $c->domicilio, 'ciudad' => $c->ciudad,
                'telefono' => $c->telefono, 'correo' => $c->correo, 'ocupacion' => $c->ocupacion, 'nit' => $c->nit,
                'referencias' => $c->referencias ?? [], 'garante' => $c->garante,
            ],
            'equipo'   => $c->equipo,
            'permutas' => $c->permutas->map(function (CreditoPermuta $p) {
                $e = $p->equipo();
                $ident = $e ? array_filter([filled($e->imei_1 ?? null) ? 'IMEI ' . $e->imei_1 : null, filled($e->numero_serie ?? null) ? 'S/N ' . $e->numero_serie : null]) : [];

                return [
                    'nombre' => $e ? trim(implode(' ', array_filter([$e->modelo ?? $e->nombre ?? null, $e->capacidad ?? $e->almacenamiento ?? null, $e->color ?? null]))) : 'Equipo recibido',
                    'identificacion' => implode(' · ', $ident) ?: null,
                    'valor' => $p->valor,
                ];
            })->all(),
            // Sin el precio al contado ni el recargo: eso es solo para el personal (frenteALaLista). La mora sí es del contrato.
            'plan'     => [
                'tipo' => $c->plan, 'resumen' => self::resumenPlan($c), 'precio' => $c->precio_credito, 'valor_permuta' => $c->valor_permuta,
                'monto_financiado' => $c->monto_financiado, 'cuota_inicial' => $c->cuota_inicial, 'saldo' => $c->saldo_financiado,
                'cuotas' => $c->cuotas->count(), 'cuotas_iguales' => $c->plan === Plan::TIENDA, 'primera_al_firmar' => $c->primeraAlFirmar(),
                'cuota' => $c->cuota_mensual, 'mora' => (float) config('creditos.mora_mensual', 3), 'total' => $c->total_a_pagar,
                'primera_cuota' => $f($c->fecha_primera_cuota), 'mdm' => $c->mdm, 'buro' => (bool) $c->autoriza_buro_en,
                'ciudad_entrega' => $c->ciudad_entrega, 'envio_sin_costo' => $c->envio_sin_costo,
            ],
            'cronograma' => $c->cuotas->map(fn ($q) => [
                'numero' => $q->numero, 'vence' => $f($q->vence_el), 'monto' => $q->monto, 'saldo_restante' => $q->saldo_restante,
            ])->all(),
            'firma' => $c->firmado_en ? [
                'fecha' => $c->firmado_en->format('d/m/Y'), 'hora' => $c->firmado_en->format('H:i:s'), 'ip' => $c->firma_ip,
                'navegador' => $c->firma_navegador, 'cliente' => $png($c->firma_cliente), 'garante' => $png($c->firma_garante),
                'tienda' => $png($c->firma_tienda), 'firmante_tienda' => $c->firmante_tienda, 'huella' => self::huella($c),
                'buro' => $c->autoriza_buro_en?->format('d/m/Y H:i'), 'acepta_mdm' => $c->acepta_mdm_en?->format('d/m/Y H:i'),
            ] : null,
            'bs'         => fn ($n) => 'Bs ' . self::bs($n),
            'enPantalla' => $enPantalla,
        ];
    }

    /**
     * Huella SHA-256 de lo que se firmó (partes, equipo, plan, cronograma, fecha, IP y las firmas). Va impresa en el
     * contrato. El SHA-256 del archivo PDF no puede ir dentro del mismo PDF: se guarda en el crédito y en la bitácora.
     */
    public static function huella(Credito $c): string
    {
        $disco = Storage::disk(self::DISCO);
        $firma = fn (?string $r) => $r && $disco->exists($r) ? hash('sha256', $disco->get($r)) : null;

        return hash('sha256', json_encode([
            $c->codigo, $c->nombre, $c->ci_numero, $c->ci_complemento, $c->equipo, $c->precio_credito, $c->valor_permuta,
            $c->plan, $c->cuota_inicial, $c->tasa_mensual, $c->numero_cuotas,
            $c->cuotas->map->only(['numero', 'capital', 'interes', 'monto'])->all(),
            $c->firmado_en?->toIso8601String(), $c->firma_ip, $firma($c->firma_cliente), $firma($c->firma_garante), $firma($c->firma_tienda),
            $c->autoriza_buro_en?->toIso8601String(), $c->acepta_mdm_en?->toIso8601String(),
        ]));
    }

    public static function contratoPdf(Credito $c): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('pdf.credito.contrato', self::datos($c));
    }

    /** Contrato y pagaré para firmar en papel, con el garante como fiador solidario y espacio para el notario. */
    public static function papelPdf(Credito $c): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('pdf.credito.papel', self::datos($c));
    }

    /** Solo los pagarés, uno por hoja (desde la cuota 2 si la 1.ª se pagó al firmar). */
    public static function pagarePdf(Credito $c): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('pdf.credito.pagare', self::datos($c));
    }

    public static function constanciaPdf(Credito $c): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('pdf.credito.constancia', self::datos($c));
    }

    /* ─── Correo ─────────────────────────────────────────────────────────── */

    /** Encola el correo al cliente (con copia a la tienda si se pide). Si el correo falla, la operación sigue. */
    public static function correo(Credito $credito, string $tipo, array $datos = [], bool $copiaTienda = false): bool
    {
        try {
            $envio = Mail::to($credito->correo);
            if ($copiaTienda && filled(config('documentos.correo'))) {
                $envio->cc(config('documentos.correo'));
            }
            $envio->queue(new CorreoDeCredito($credito, $tipo, $datos));

            return true;
        } catch (\Throwable $e) {
            Log::warning("No se pudo encolar el correo «{$tipo}» del crédito {$credito->codigo}: " . $e->getMessage());

            return false;
        }
    }

    public static function bs($n): string
    {
        return number_format((float) $n, 2, ',', '.');
    }
}
