<?php

namespace App\Support\Meta;

use App\Models\ConfiguracionTienda;
use App\Models\MetaInsight;
use App\Models\MetaRegistro;
use App\Models\Pedido;
use App\Models\Venta;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Marketing → Meta Ads (DASHBOARD-COMERCIAL.md). Dos fuentes que no se mezclan:
 *
 *  - Meta (atribuido): lo que dice su informe importado. Sirve para comparar anuncios entre sí.
 *  - Apple Boss (conciliado): ventas reales. Una venta = una nota del panel con origen «meta» (o con la línea
 *    «META | …» del protocolo en las notas), más los pedidos web pagados que llegaron por Meta y todavía no tienen
 *    nota. Un pedido enlazado a su nota se cuenta solo en la nota.
 *
 * Utilidad después de publicidad = ganancia neta de las notas − comisiones del cobro − envíos − gasto en Meta.
 * La ganancia neta de una nota NO descuenta comisiones ni envíos (VentaController): por eso se restan acá.
 * Nada se estima: lo que falta (un pedido sin nota, un costo sin cargar) se muestra como aviso, no se inventa.
 */
class TableroMeta
{
    public function __construct(public CarbonImmutable $desde, public CarbonImmutable $hasta) {}

    /** El período pedido o, si no, el de la campaña cargado en el panel, o los últimos 30 días. */
    public static function periodo(?string $desde, ?string $hasta): self
    {
        $f = fn (?string $v) => $v && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? CarbonImmutable::parse($v) : null;
        $d = $f($desde) ?? $f(ConfiguracionTienda::get('meta_campana_desde')) ?? CarbonImmutable::today()->subDays(29);
        $h = $f($hasta) ?? $f(ConfiguracionTienda::get('meta_campana_hasta')) ?? CarbonImmutable::today();

        return $h->lt($d) ? new self($h, $d) : new self($d, $h);
    }

    public static function ajustes(): array
    {
        $p = ConfiguracionTienda::get('meta_presupuesto_bs');

        return [
            'presupuesto' => is_numeric($p) ? (float) $p : null,
            'desde'       => ConfiguracionTienda::get('meta_campana_desde'),
            'hasta'       => ConfiguracionTienda::get('meta_campana_hasta'),
        ];
    }

    public function datos(): array
    {
        $insights = MetaInsight::whereBetween('fecha', [$this->desde->toDateString(), $this->hasta->toDateString()])->get();
        $ventas = $this->ventas();
        $registro = MetaRegistro::whereBetween('fecha', [$this->desde->toDateString(), $this->hasta->toDateString()])->get();

        $gasto = round((float) $insights->sum('gasto'), 2);
        $notas = $ventas->where('tipo', 'nota');
        $facturado = round($ventas->sum('facturado'), 2);
        $cuantas = $ventas->count();
        $ganancia = round($notas->sum('ganancia'), 2);
        $comisiones = round($notas->sum('comision'), 2);
        $envios = round($notas->sum('envio'), 2);
        $ajustes = self::ajustes();

        return [
            'meta' => [
                'gasto'          => $gasto,
                'impresiones'    => (int) $insights->sum('impresiones'),
                'clics'          => (int) $insights->sum('clics'),
                'conversaciones' => (int) $insights->sum('conversaciones'),
                'compras'        => (int) $insights->sum('compras'),
                'valor_compras'  => round((float) $insights->sum('valor_compras'), 2),
                'ultimo_dia'     => MetaInsight::max('fecha'),
            ],
            'conciliado' => [
                'ventas'            => $cuantas,
                'notas'             => $notas->count(),
                'facturado'         => $facturado,
                'ganancia_neta'     => $ganancia,
                'comisiones'        => $comisiones,
                'envios'            => $envios,
                'capital_recuperado' => round($notas->sum('capital'), 2),
                'costo_por_venta'   => $cuantas > 0 && $gasto > 0 ? round($gasto / $cuantas, 2) : null,
                'roas'              => $gasto > 0 ? round($facturado / $gasto, 2) : null,
                'utilidad'          => round($ganancia - $comisiones - $envios - $gasto, 2),
            ],
            'presupuesto' => [
                'total'     => $ajustes['presupuesto'],
                'gastado'   => $gastadoCampana = $this->gastoDeLaCampana($ajustes),
                'restante'  => $ajustes['presupuesto'] !== null ? round($ajustes['presupuesto'] - $gastadoCampana, 2) : null,
            ],
            'avisos' => [
                'pedidos_sin_nota'   => $ventas->where('tipo', 'pedido')->count(),
                'facturado_sin_nota' => round($ventas->where('tipo', 'pedido')->sum('facturado'), 2),
                'registro_sin_nota'  => $this->registroSinNota($registro),
            ],
            'por_dia'        => $this->porDia($insights, $ventas),
            'por_anuncio'    => $this->porAnuncio($insights, $ventas),
            'por_plataforma' => $insights->groupBy(fn ($i) => $i->plataforma ?: 'sin desglose')
                ->map(fn ($g, $p) => ['plataforma' => $p, 'gasto' => round((float) $g->sum('gasto'), 2), 'conversaciones' => (int) $g->sum('conversaciones'), 'compras' => (int) $g->sum('compras')])
                ->sortByDesc('gasto')->values()->all(),
            'por_canal'      => $this->agrupar($ventas, 'canal'),
            'por_ciudad'     => $this->agrupar($ventas, 'ciudad'),
            'por_vendedor'   => $this->agrupar($ventas, 'vendedor'),
            'registro'       => [
                'filas'      => $registro->count(),
                'por_estado' => $registro->countBy(fn ($r) => $r->estado ?: 'sin estado')->sortDesc()->all(),
                'perdidas'   => $registro->where('estado', 'perdido')->countBy(fn ($r) => $r->motivo_perdida ?: 'sin motivo')->sortDesc()->all(),
            ],
            'ventas' => $ventas->sortByDesc('fecha')->values()->take(200)->all(),
        ];
    }

    /** Las ventas que cuentan: notas de Meta y pedidos web de Meta pagados sin nota, normalizadas. */
    public function ventas(): Collection
    {
        $inicio = $this->desde->startOfDay();
        $fin = $this->hasta->endOfDay();

        $notas = Venta::query()
            ->with('vendedor:id,name')
            ->whereBetween('fecha', [$inicio, $fin])
            ->where(fn ($q) => $q->where('origen', 'meta')->orWhere('notas_adicionales', 'like', '%META |%'))
            ->get()
            ->map(function (Venta $v) {
                $linea = self::lineaProtocolo((string) $v->notas_adicionales);
                if ($v->origen !== null && $v->origen !== 'meta') {
                    return null; // se marcó otro origen a mano: gana el campo sobre la nota
                }

                return [
                    'tipo'      => 'nota',
                    'codigo'    => $v->codigo_nota,
                    'fecha'     => substr((string) $v->fecha, 0, 10),
                    'facturado' => round((float) $v->precio_venta - (float) $v->descuento, 2),
                    'ganancia'  => round((float) $v->ganancia_neta, 2),
                    'capital'   => round((float) $v->precio_invertido, 2),
                    'comision'  => (float) ($v->comision_cobro ?? $linea['comision'] ?? 0),
                    'envio'     => (float) ($v->costo_envio ?? $linea['envio'] ?? 0),
                    'anuncio'   => $v->anuncio ?: ($linea['anuncio'] ?? null),
                    'canal'     => $v->canal_cierre ?: ($linea['canal'] ?? null),
                    'ciudad'    => $v->ciudad ?: ($linea['ciudad'] ?? null),
                    'vendedor'  => $v->vendedor?->name,
                ];
            })
            ->filter();

        $pedidos = Pedido::query()
            ->whereIn('estado', Pedido::CON_PAGO_CONFIRMADO)
            ->whereBetween('pago_confirmado_en', [$inicio, $fin])
            ->whereDoesntHave('venta')
            ->get()
            ->filter(fn (Pedido $p) => $p->vinoDeMeta())
            ->map(fn (Pedido $p) => [
                'tipo'      => 'pedido',
                'codigo'    => $p->codigo,
                'fecha'     => $p->pago_confirmado_en?->toDateString(),
                'facturado' => round((float) $p->subtotal, 2),
                'ganancia'  => null, // sin nota no hay costo registrado: no se estima
                'capital'   => null,
                'comision'  => null,
                'envio'     => null,
                'anuncio'   => $p->utm_content,
                'canal'     => 'web',
                'ciudad'    => $p->envio_ciudad,
                'vendedor'  => null,
            ]);

        return $notas->values()->concat($pedidos->values());
    }

    /**
     * La línea del protocolo en las notas: «META | WA | <anuncio> | <ciudad> | envío Bs <monto> | comisión Bs <monto>».
     * Es lo que se carga en el local mientras no estén los campos de origen.
     */
    public static function lineaProtocolo(string $notas): array
    {
        $texto = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $notas)), ENT_QUOTES | ENT_HTML5);
        foreach (preg_split('/\R/u', $texto) as $linea) {
            if (! preg_match('/^\s*META\s*\|/iu', $linea)) {
                continue;
            }
            $partes = array_map('trim', explode('|', $linea));
            $monto = function (string $patron) use ($linea) {
                return preg_match('/' . $patron . '\s*Bs\.?\s*([\d.,]+)/iu', $linea, $m) ? ImportadorMeta::numero($m[1]) : null;
            };
            $canal = mb_strtolower($partes[1] ?? '');
            $sinDato = fn (?string $v) => $v === null || $v === '' || Str::lower($v) === 'sin dato' || preg_match('/^(env[ií]o|comisi[oó]n)\b/iu', $v) ? null : $v;

            return [
                'canal'    => ['wa' => 'whatsapp', 'web' => 'web', 'ig' => 'instagram', 'fb' => 'facebook'][$canal] ?? ($canal ?: null),
                'anuncio'  => $sinDato($partes[2] ?? null),
                'ciudad'   => $sinDato($partes[3] ?? null),
                'envio'    => $monto('env[ií]o'),
                'comision' => $monto('comisi[oó]n'),
            ];
        }

        return [];
    }

    private function gastoDeLaCampana(array $ajustes): float
    {
        $q = MetaInsight::query();
        if ($ajustes['desde']) {
            $q->where('fecha', '>=', $ajustes['desde']);
        }
        if ($ajustes['hasta']) {
            $q->where('fecha', '<=', $ajustes['hasta']);
        }

        return round((float) $q->sum('gasto'), 2);
    }

    /** Filas de la planilla que dicen pagado o entregado pero no tienen una nota del panel que las respalde. */
    private function registroSinNota(Collection $registro): int
    {
        $pagadas = $registro->whereIn('estado', ['pagado', 'entregado']);
        $codigos = $pagadas->pluck('nota_venta')->filter()->unique()->values();
        $existen = $codigos->isEmpty() ? collect() : Venta::whereIn('codigo_nota', $codigos)->pluck('codigo_nota');

        return $pagadas->filter(fn ($r) => blank($r->nota_venta) || ! $existen->contains($r->nota_venta))->count();
    }

    private function porDia(Collection $insights, Collection $ventas): array
    {
        $dias = [];
        for ($d = $this->desde; $d->lte($this->hasta); $d = $d->addDay()) {
            $dias[$d->toDateString()] = ['fecha' => $d->toDateString(), 'gasto' => 0.0, 'impresiones' => 0, 'conversaciones' => 0, 'compras_atribuidas' => 0, 'ventas' => 0, 'facturado' => 0.0];
        }
        foreach ($insights as $i) {
            $k = $i->fecha->toDateString();
            $dias[$k]['gasto'] = round($dias[$k]['gasto'] + (float) $i->gasto, 2);
            $dias[$k]['impresiones'] += $i->impresiones;
            $dias[$k]['conversaciones'] += $i->conversaciones;
            $dias[$k]['compras_atribuidas'] += $i->compras;
        }
        foreach ($ventas as $v) {
            if (isset($dias[$v['fecha']])) {
                $dias[$v['fecha']]['ventas']++;
                $dias[$v['fecha']]['facturado'] = round($dias[$v['fecha']]['facturado'] + $v['facturado'], 2);
            }
        }

        return array_values($dias);
    }

    /** Por anuncio: el gasto de Meta y las ventas conciliadas con ese nombre de anuncio. */
    private function porAnuncio(Collection $insights, Collection $ventas): array
    {
        $clave = fn (?string $n) => $n ? Str::slug($n) : 'sin-dato';
        $filas = [];
        foreach ($insights as $i) {
            $k = $clave($i->anuncio ?? $i->anuncio_id);
            $filas[$k] ??= ['anuncio' => $i->anuncio ?? $i->anuncio_id ?? 'Sin nombre', 'campana' => $i->campana, 'gasto' => 0.0, 'impresiones' => 0, 'clics' => 0, 'conversaciones' => 0, 'compras_atribuidas' => 0, 'ventas' => 0, 'facturado' => 0.0];
            $filas[$k]['gasto'] = round($filas[$k]['gasto'] + (float) $i->gasto, 2);
            $filas[$k]['impresiones'] += $i->impresiones;
            $filas[$k]['clics'] += $i->clics;
            $filas[$k]['conversaciones'] += $i->conversaciones;
            $filas[$k]['compras_atribuidas'] += $i->compras;
        }
        foreach ($ventas as $v) {
            $k = $clave($v['anuncio']);
            $filas[$k] ??= ['anuncio' => $v['anuncio'] ?? 'Sin dato de anuncio', 'campana' => null, 'gasto' => 0.0, 'impresiones' => 0, 'clics' => 0, 'conversaciones' => 0, 'compras_atribuidas' => 0, 'ventas' => 0, 'facturado' => 0.0];
            $filas[$k]['ventas']++;
            $filas[$k]['facturado'] = round($filas[$k]['facturado'] + $v['facturado'], 2);
        }

        return collect($filas)->map(fn ($f) => $f + [
            'costo_por_conversacion' => $f['conversaciones'] > 0 ? round($f['gasto'] / $f['conversaciones'], 2) : null,
            'costo_por_venta'        => $f['ventas'] > 0 && $f['gasto'] > 0 ? round($f['gasto'] / $f['ventas'], 2) : null,
        ])->sortByDesc('gasto')->values()->all();
    }

    private function agrupar(Collection $ventas, string $campo): array
    {
        return $ventas->groupBy(fn ($v) => $v[$campo] ?: 'sin dato')
            ->map(fn ($g, $k) => ['clave' => $k, 'ventas' => $g->count(), 'facturado' => round($g->sum('facturado'), 2), 'ganancia' => round($g->sum('ganancia'), 2)])
            ->sortByDesc('facturado')->values()->all();
    }
}
