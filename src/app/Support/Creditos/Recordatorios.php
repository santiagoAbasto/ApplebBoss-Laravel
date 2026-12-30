<?php

namespace App\Support\Creditos;

use App\Models\Credito;
use App\Models\CreditoCuota;
use App\Models\CreditoEvento;
use App\Models\SystemNotification;
use App\Support\Documentos\Documento;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Para no olvidar nada: los correos automáticos al cliente (antes, el día y después del vencimiento) y la lista
 * «Recordatorios de hoy» del panel con la acción sugerida para cada cliente.
 */
final class Recordatorios
{
    /** Días respecto al vencimiento: d < 0 faltan días, d = 0 vence hoy, d > 0 días de atraso. */
    public static function dias(CreditoCuota $cuota): int
    {
        return (int) $cuota->vence_el->copy()->startOfDay()->diffInDays(today(), false);
    }

    /**
     * Un aviso por cuota y por tipo, nunca repetido (índice único de la bitácora). Si un día no corrió, manda solo el
     * último aviso que corresponde, no todos los atrasados juntos. Devuelve cuántos correos encoló.
     */
    public static function enviar(): int
    {
        $avisos = collect(config('creditos.recordatorios', [-3, 0, 1, 3, 7]))->sort()->values();
        $enviados = 0;

        foreach (Credito::where('estado', Credito::VIGENTE)->with('cuotas')->get() as $credito) {
            $cuota = $credito->proximaCuota();
            if (! $cuota) {
                continue;
            }
            $d = self::dias($cuota);
            $aviso = $avisos->filter(fn ($x) => $x <= $d)->max();
            if ($aviso === null) {
                continue;
            }

            $clave = "recordatorio:{$cuota->numero}:{$aviso}";
            if (! self::anotar($credito, 'recordatorio', 'Recordatorio por correo: ' . self::situacion($cuota, $d) . '.', $clave)) {
                continue; // ya se mandó
            }

            Cartera::correo($credito, 'recordatorio', [
                'dias' => $d, 'cuota' => self::nombreCuota($cuota), 'vence' => $cuota->vence_el->format('d/m/Y'), 'monto' => $cuota->pendiente(),
                'vencido' => round($credito->cuotas->filter(fn ($c) => $c->vence_el->lte(today()))->sum(fn ($c) => $c->pendiente()), 2),
            ]);
            $enviados++;

            if ($d > 0 && self::anotar($credito, 'mora', 'En mora: ' . self::situacion($cuota, $d) . '.', "mora:{$cuota->numero}")) {
                SystemNotification::create([
                    'type' => 'credito_mora', 'title' => "Crédito {$credito->codigo} en mora",
                    'message' => "{$credito->nombre}: " . self::situacion($cuota, $d) . '.', 'read' => false,
                ]);
            }
        }

        return $enviados;
    }

    /** Deja el evento con su clave; false si ya estaba (el índice único cubre dos corridas a la vez). */
    private static function anotar(Credito $credito, string $tipo, string $texto, string $clave): bool
    {
        if ($credito->eventos()->where('clave', $clave)->exists()) {
            return false;
        }
        try {
            $credito->registrar($tipo, $texto, null, ['clave' => $clave]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    /** Lo que hay que hacer hoy, de lo más urgente a lo menos. */
    public static function deHoy(): array
    {
        $hoy = today()->toDateString();
        $items = [];

        $creditos = Credito::where(fn ($q) => $q->where('estado', Credito::VIGENTE)
            ->orWhere(fn ($p) => $p->where('estado', Credito::PAGADO)->whereNull('imei_traspasado_en')))
            ->with(['cuotas', 'eventos' => fn ($q) => $q->where('clave', 'like', "hecho:%:{$hoy}")])
            ->get();

        foreach ($creditos as $c) {
            if ($c->estado === Credito::PAGADO) {
                $items[] = self::item($c, 'traspasar', 'Pagó todo: traspasa al cliente el registro de los IMEI ante la operadora (DS 353) y marca la tarea como hecha.', 2);
                continue;
            }
            $cuota = $c->proximaCuota();
            if (! $cuota || $c->eventos->contains('clave', "hecho:{$cuota->numero}:{$hoy}")) {
                continue;
            }
            $d = self::dias($cuota);
            if ($d < -3) {
                continue;
            }
            $accion = $d < 0 ? 'recordar' : ($d >= 3 ? 'llamar' : 'cobrar');
            $items[] = self::item($c, $accion, ucfirst(self::situacion($cuota, $d)) . '.', $d >= 3 ? 0 : ($d >= 0 ? 1 : 4), [
                'cuota' => $cuota->numero, 'monto' => $cuota->pendiente(), 'dias' => $d,
                'whatsapp' => self::whatsapp($c, self::mensaje($c, $cuota, $d)),
            ]);
        }

        $pendientes = CreditoEvento::whereNotNull('proximo_contacto')->whereDate('proximo_contacto', '<=', $hoy)->whereNull('atendido_en')
            ->whereHas('credito', fn ($q) => $q->whereIn('estado', [Credito::POR_FIRMAR, Credito::VIGENTE, Credito::PAGADO]))
            ->with('credito')->orderBy('proximo_contacto')->get();
        foreach ($pendientes as $e) {
            $items[] = self::item($e->credito, 'contactar', "Contacto acordado para el {$e->proximo_contacto->format('d/m/Y')}: {$e->texto}", 3, [
                'evento' => $e->id,
                'whatsapp' => self::whatsapp($e->credito, 'Hola ' . self::nombreDePila($e->credito) . ", te saludamos de Apple Boss por tu crédito {$e->credito->codigo}."),
            ]);
        }

        usort($items, fn ($a, $b) => [$a['prioridad'], -($a['dias'] ?? 0)] <=> [$b['prioridad'], -($b['dias'] ?? 0)]);

        return $items;
    }

    private static function item(Credito $c, string $accion, string $detalle, int $prioridad, array $extra = []): array
    {
        return $extra + ['credito' => $c->id, 'codigo' => $c->codigo, 'nombre' => $c->nombre, 'telefono' => $c->telefono,
            'accion' => $accion, 'detalle' => $detalle, 'prioridad' => $prioridad, 'whatsapp' => null];
    }

    public static function nombreCuota(CreditoCuota $cuota): string
    {
        $c = $cuota->credito;

        return $cuota->numero === 1 && $c?->plan === Plan::INICIAL && $c->cuota_inicial > 0 ? 'la cuota inicial' : "la cuota {$cuota->numero}";
    }

    /** «la cuota 2 (Bs 2.152,22) vence en 3 días» */
    public static function situacion(CreditoCuota $cuota, int $d): string
    {
        $q = self::nombreCuota($cuota) . ' (Bs ' . Cartera::bs($cuota->pendiente()) . ')';

        return match (true) {
            $d < 0   => "{$q} vence en " . abs($d) . (abs($d) === 1 ? ' día' : ' días') . " ({$cuota->vence_el->format('d/m/Y')})",
            $d === 0 => "{$q} vence hoy",
            default  => "{$q} tiene {$d} " . ($d === 1 ? 'día' : 'días') . " de atraso (venció el {$cuota->vence_el->format('d/m/Y')})",
        };
    }

    /** El WhatsApp para el cliente: cordial, con el monto, la fecha y cómo pagar. Sin datos bancarios. */
    public static function mensaje(Credito $c, CreditoCuota $cuota, int $d): string
    {
        $monto = 'Bs ' . Cartera::bs($cuota->pendiente());
        $fecha = $cuota->vence_el->format('d/m/Y');
        $q = self::nombreCuota($cuota);
        $hola = 'Hola ' . self::nombreDePila($c) . ', te saludamos de Apple Boss.';
        $como = 'Puedes pagar en la tienda en efectivo, QR, transferencia o tarjeta. Si pagas por QR o transferencia, envíanos el comprobante por este chat y lo registramos.';

        return match (true) {
            $d < 0   => "{$hola} Te recordamos que {$q} de tu crédito {$c->codigo}, por {$monto}, vence el {$fecha}. {$como} ¡Gracias por tu puntualidad!",
            $d === 0 => "{$hola} Hoy {$fecha} vence {$q} de tu crédito {$c->codigo}, por {$monto}. {$como} ¡Gracias!",
            default  => "{$hola} " . ucfirst($q) . " de tu crédito {$c->codigo}, por {$monto}, venció el {$fecha}. ¿Nos ayudas a ponerla al día? {$como} Si ya pagaste, avísanos y lo revisamos. ¡Gracias!",
        };
    }

    public static function whatsapp(Credito $c, string $texto): ?string
    {
        $numero = Documento::numeroWhatsapp($c->telefono);

        return $numero ? "https://wa.me/{$numero}?text=" . rawurlencode($texto) : null;
    }

    public static function nombreDePila(Credito $c): string
    {
        return Str::title(Str::lower(Str::before(trim($c->nombre) . ' ', ' ')));
    }
}
