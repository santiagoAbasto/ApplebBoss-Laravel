<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una venta a crédito: el cliente, la copia del equipo, el plan, la firma y el cierre.
 * Estados: por_firmar → vigente → pagado; vigente → resuelto (el equipo volvió); por_firmar → anulado.
 * «En mora» no es un estado: es un vigente con una cuota vencida e impaga.
 */
class Credito extends Model
{
    public const POR_FIRMAR = 'por_firmar';
    public const VIGENTE = 'vigente';
    public const PAGADO = 'pagado';
    public const RESUELTO = 'resuelto';
    public const ANULADO = 'anulado';

    public const ESTADOS = [
        self::POR_FIRMAR => 'Por firmar', self::VIGENTE => 'Vigente', self::PAGADO => 'Pagado',
        self::RESUELTO => 'Resuelto', self::ANULADO => 'Anulado',
    ];

    /** Lo que se vende a crédito: equipos de la tienda con número de serie o IMEI */
    public const EQUIPOS = [
        'celular'        => [Celular::class, 'Celular'],
        'computadora'    => [Computadora::class, 'Computadora'],
        'producto_apple' => [ProductoApple::class, 'Producto Apple'],
    ];

    public const TIPOS_CLIENTE = ['contrato' => 'Trabaja con contrato', 'independiente' => 'Independiente'];

    public const DOCUMENTOS = [
        'ci_anverso'       => 'Carnet de identidad (anverso)',
        'ci_reverso'       => 'Carnet de identidad (reverso)',
        'contrato_trabajo' => 'Contrato de trabajo',
        'nit'              => 'NIT',
        'extractos'        => 'Extractos bancarios o facturas de los últimos 3 meses',
        'croquis'          => 'Croquis del domicilio',
        'factura_servicio' => 'Factura de luz, agua o teléfono',
    ];

    /** Lo que se pide para poder firmar, según el tipo de cliente */
    public const REQUISITOS = [
        'contrato'      => ['ci_anverso', 'ci_reverso', 'contrato_trabajo', 'croquis', 'factura_servicio'],
        'independiente' => ['ci_anverso', 'ci_reverso', 'nit', 'extractos', 'croquis', 'factura_servicio'],
    ];

    /** Documentos de los que se suben varios archivos (los demás: uno, y subir otro lo reemplaza) */
    public const VARIOS = ['extractos'];

    protected $guarded = [];

    protected $hidden = ['firma_nonce'];

    protected $casts = [
        'referencias'           => 'array',
        'garante'               => 'array',
        'equipo'                => 'array',
        'envio_sin_costo'       => 'boolean',
        'mdm'                   => 'boolean',
        'fecha_nacimiento'      => 'date',
        'fecha_primera_cuota'   => 'date',
        'notario_el'            => 'date',
        'imei_registrado_el'    => 'date',
        'firmado_en'            => 'datetime',
        'autoriza_buro_en'      => 'datetime',
        'acepta_mdm_en'         => 'datetime',
        'contrato_enviado_en'   => 'datetime',
        'pagado_en'             => 'datetime',
        'constancia_enviada_en' => 'datetime',
        'imei_traspasado_en'    => 'datetime',
        'cerrado_en'            => 'datetime',
        'riesgo_revisado_en'    => 'datetime',
        'riesgo_tasa'           => 'float',
        'numero_cuotas'         => 'integer',
        'precio_contado'        => 'float',
        'precio_credito'        => 'float',
        'valor_permuta'         => 'float',
        'monto_financiado'      => 'float',
        'cuota_inicial'         => 'float',
        'saldo_financiado'      => 'float',
        'tasa_mensual'          => 'float',
        'cuota_mensual'         => 'float',
        'total_intereses'       => 'float',
        'total_a_pagar'         => 'float',
    ];

    public function cuotas(): HasMany
    {
        return $this->hasMany(CreditoCuota::class)->orderBy('numero')->chaperone();
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(CreditoPago::class)->orderByDesc('pagado_el')->orderByDesc('id');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(CreditoEvento::class)->latest('id');
    }

    public function permutas(): HasMany
    {
        return $this->hasMany(CreditoPermuta::class);
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(CreditoDocumento::class)->orderBy('id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function traspasadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imei_traspasado_por');
    }

    /** Documentos obligatorios que todavía no se subieron. Firmar queda bloqueado hasta que esto esté vacío. */
    public function faltanDocumentos(): array
    {
        $subidos = $this->documentos()->pluck('tipo')->unique()->all();

        return array_values(array_diff(self::REQUISITOS[$this->tipo_cliente] ?? [], $subidos));
    }

    /** El equipo en el inventario, tal como está hoy (puede haber cambiado: el contrato usa la copia). */
    public function equipoInventario(): ?Model
    {
        $clase = self::EQUIPOS[$this->equipo_tipo][0] ?? null;

        return $clase ? $clase::find($this->equipo_id) : null;
    }

    public function pagado(): float
    {
        return round((float) $this->cuotas->sum('pagado'), 2);
    }

    /** Lo que falta pagar: cuota inicial e intereses incluidos. */
    public function saldo(): float
    {
        return round((float) $this->cuotas->sum(fn (CreditoCuota $c) => $c->pendiente()), 2);
    }

    public function proximaCuota(): ?CreditoCuota
    {
        return $this->cuotas->first(fn (CreditoCuota $c) => $c->pendiente() > 0);
    }

    /** Días de atraso de la cuota impaga más antigua; 0 si está al día o el crédito no está vigente. */
    public function diasAtraso(): int
    {
        $cuota = $this->estado === self::VIGENTE ? $this->proximaCuota() : null;

        return $cuota && $cuota->vence_el->lt(today()) ? (int) $cuota->vence_el->diffInDays(today()) : 0;
    }

    public function registrar(string $tipo, string $texto, ?int $userId = null, array $extra = []): CreditoEvento
    {
        return $this->eventos()->create(['tipo' => $tipo, 'texto' => $texto, 'user_id' => $userId] + $extra);
    }

    /**
     * Reparte los pagos válidos sobre las cuotas, de la más antigua a la más nueva (se aceptan pagos parciales).
     * Se vuelve a correr completo después de cada pago o anulación: así un pago anulado no deja restos.
     */
    public function recalcular(): void
    {
        $cuotas = $this->cuotas()->get()->each(fn (CreditoCuota $c) => $c->forceFill(['pagado' => 0, 'pagada_el' => null]));
        $pagos = $this->pagos()->whereNull('anulado_en')->reorder()->orderBy('pagado_el')->orderBy('id')->get();

        $i = 0;
        foreach ($pagos as $pago) {
            $resto = round($pago->monto, 2);
            while ($resto > 0 && $i < $cuotas->count()) {
                $cuota = $cuotas[$i];
                $aplica = min($cuota->pendiente(), $resto);
                $cuota->pagado = round($cuota->pagado + $aplica, 2);
                $resto = round($resto - $aplica, 2);
                if ($cuota->pendiente() <= 0) {
                    $cuota->pagada_el = $pago->pagado_el;
                    $i++;
                }
            }
        }

        foreach ($cuotas as $cuota) { // no each(): un false corta la vuelta
            $cuota->isDirty() && $cuota->save();
        }
        $this->setRelation('cuotas', $cuotas);
    }

    /** Nombre corto del equipo para listas: «iPhone 15 Pro 256 GB Natural». */
    public function nombreEquipo(): string
    {
        $e = $this->equipo ?? [];

        return trim(implode(' ', array_filter([$e['nombre'] ?? 'Equipo', $e['capacidad'] ?? null, $e['color'] ?? null])));
    }

    /** ¿La cuota 1 se paga el día de la firma? Siempre en el plan de la tienda; en el otro, si hay cuota inicial. */
    public function primeraAlFirmar(): bool
    {
        return $this->plan === 'tienda' || $this->cuota_inicial > 0;
    }
}
