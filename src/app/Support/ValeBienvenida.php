<?php

namespace App\Support;

use App\Models\ConfiguracionTienda;
use App\Models\Pedido;
use App\Models\User;
use App\Models\Vale;
use App\Support\Pagos\CobroDetectado;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * El vale de bienvenida: Bs 200 (ConfiguracionTienda) menos en un celular, un iPad o una MacBook, una sola vez por persona, con
 * funda y vidrio templado de regalo en esa misma compra.
 *
 *  - Cada cuenta de cliente sin pedidos recibe su propio código (AB-XXXXXX), que se crea solo la primera vez que hace
 *    falta (al entrar a la tienda, a «Mi cuenta» o al checkout). No hay código general que se pueda compartir.
 *  - En la web se aplica solo al pedido de esa cuenta; por WhatsApp, el vendedor escribe el código en la venta.
 *  - «Una vez por persona»: al canjear se guardan en vale_identidades, para siempre y con índice único, el correo y el
 *    teléfono normalizados de la compra Y los de la cuenta. Si alguno ya aparece en otro vale, no se aplica (dos
 *    cuentas de la misma persona, o poner el teléfono de otro en la compra, no cobran dos vales).
 *  - Si el pedido que lo usó se cancela sin pago, el vale vuelve a servir. Si ese pedido revive por un pago tardío
 *    y el vale ya se usó en otro, no revive: queda para revisar (CobroDetectado).
 *  - Nunca se aplica al precio a crédito.
 */
final class ValeBienvenida
{
    public const CLAVES = [
        'vale_bienvenida_activo' => '1',
        'vale_bienvenida_monto'  => '200',
    ];

    public const REGALO = 'funda y vidrio templado';

    // Sin decir qué dato chocó: no debe servir para averiguar si otra persona compró en la tienda
    public const YA_USADO = 'Tu vale de bienvenida no se aplicó a esta compra: es uno por persona. Si crees que es un error, escríbenos por WhatsApp.';

    // Sin 0/O, 1/I/L: se dicta por WhatsApp sin confundirse
    private const LETRAS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public static function activo(): bool
    {
        return (ConfiguracionTienda::get('vale_bienvenida_activo') ?? self::CLAVES['vale_bienvenida_activo']) === '1';
    }

    /** El monto de los vales que se crean desde ahora. Cada vale guarda el suyo: cambiarlo no toca los ya entregados. */
    public static function monto(): float
    {
        return max(0.0, (float) (ConfiguracionTienda::get('vale_bienvenida_monto') ?? self::CLAVES['vale_bienvenida_monto']));
    }

    /**
     * ¿El vale sirve para este producto? Celulares de cualquier marca, iPad y MacBook (nuevos o seminuevos). No iMac, Mac
     * mini ni Mac Studio, ni accesorios («Magic Keyboard para iPad», «Funda para MacBook») ni servicios: va por el
     * comienzo del nombre. Las MacBook llegan como «computadora» (inventario y proveedor); se acepta también producto_apple.
     */
    public static function califica(?string $tipo, ?string $nombre): bool
    {
        $nombre = trim((string) $nombre);

        return $tipo === 'celular'
            || ($tipo === 'producto_apple' && preg_match('/^(apple\s+)?ipad\b/i', $nombre) === 1)
            || (in_array($tipo, ['computadora', 'producto_apple'], true) && preg_match('/^(apple\s+)?macbook\b/i', $nombre) === 1);
    }

    /**
     * En qué línea va el descuento y cuánto: en el equipo que califica más caro, sin pasar de su precio.
     * Cada línea: ['tipo', 'nombre', 'precio']. Null si ninguna califica.
     *
     * @return array{0: int|string, 1: float}|null
     */
    public static function descuentoEn(iterable $lineas, float $monto): ?array
    {
        $elegida = null;
        foreach ($lineas as $i => $l) {
            if (self::califica($l['tipo'] ?? null, $l['nombre'] ?? null) && ($elegida === null || $l['precio'] > $elegida[1])) {
                $elegida = [$i, (float) $l['precio']];
            }
        }

        return $elegida && $monto > 0 ? [$elegida[0], round(min($monto, $elegida[1]), 2)] : null;
    }

    /* ─── Identidad: una vez por persona ─────────────────────────────────── */

    /** Minúsculas, sin «+etiqueta» y, en Gmail, sin puntos: ana.q+promo@gmail.com es la misma persona que anaq@gmail.com. */
    public static function correo(?string $correo): ?string
    {
        $correo = mb_strtolower(trim((string) $correo));
        if (! str_contains($correo, '@')) {
            return null;
        }
        [$usuario, $dominio] = explode('@', $correo, 2);
        $usuario = explode('+', $usuario, 2)[0];
        if (in_array($dominio, ['gmail.com', 'googlemail.com'], true)) {
            [$usuario, $dominio] = [str_replace('.', '', $usuario), 'gmail.com'];
        }

        return $usuario === '' ? null : "{$usuario}@{$dominio}";
    }

    /**
     * Solo dígitos. Un celular boliviano queda siempre como 591 + 8 dígitos: «7001-1223», «070011223», «+591 70011223»
     * y «0059170011223» son el mismo. Otro número (del exterior) queda con sus dígitos; uno que no parece teléfono, null.
     */
    public static function telefono(?string $telefono): ?string
    {
        $t = preg_replace('/\D+/', '', (string) $telefono);
        $t = preg_replace('/^00/', '', $t);
        $local = ltrim(preg_replace('/^591/', '', $t), '0');
        if (preg_match('/^[67]\d{7}$/', $local)) {
            return "591{$local}";
        }

        return strlen($t) >= 7 && strlen($t) <= 15 ? $t : null;
    }

    /** Los correos y teléfonos normalizados, sin repetir ni vacíos. */
    private static function identidades(array $correos, array $telefonos): array
    {
        return array_values(array_unique(array_filter([
            ...array_map([self::class, 'correo'], $correos),
            ...array_map([self::class, 'telefono'], $telefonos),
        ])));
    }

    /** ¿Alguno de estos correos o teléfonos ya canjeó un vale (de cualquier cuenta menos la de `$salvo`)? */
    public static function yaUsado(array $correos, array $telefonos, ?int $salvo = null): bool
    {
        $valores = self::identidades($correos, $telefonos);

        return $valores !== [] && DB::table('vale_identidades')
            ->whereIn('valor', $valores)
            ->when($salvo, fn ($q) => $q->where('vale_id', '!=', $salvo))
            ->exists();
    }

    /* ─── El vale de cada cuenta ─────────────────────────────────────────── */

    /**
     * El vale de la cuenta; si no tiene, es nueva (ningún pedido que no esté cancelado) y tiene teléfono, se lo crea.
     * Null para el resto: sin teléfono no se entrega, así se sabe a quién se le dio (PideTelefono se lo pide).
     */
    public static function deCliente(?User $cliente): ?Vale
    {
        if (! $cliente || $cliente->rol !== 'cliente' || ! self::activo()) {
            return null;
        }

        return Vale::where('user_id', $cliente->id)->first()
            ?? ($cliente->pedidos()->where('estado', '!=', Pedido::CANCELADO)->exists() || ! self::telefono($cliente->telefono)
                ? null : self::crear($cliente));
    }

    private static function crear(User $cliente): ?Vale
    {
        for ($intento = 0; $intento < 5; $intento++) {
            try {
                // En su propia transacción (un savepoint si ya hay una): en PostgreSQL un choque deja inservible la
                // transacción que lo contiene y el reintento fallaría
                return DB::transaction(fn () => tap((new Vale)->forceFill([
                    'user_id' => $cliente->id,
                    'codigo'  => self::nuevoCodigo(),
                    'monto'   => self::monto(),
                ]))->save());
            } catch (UniqueConstraintViolationException) {
                // Dos páginas a la vez para la misma cuenta, o un código repetido (1 en 887 millones): se reintenta
                if ($vale = Vale::where('user_id', $cliente->id)->first()) {
                    return $vale;
                }
            }
        }

        return null;
    }

    private static function nuevoCodigo(): string
    {
        $codigo = '';
        for ($i = 0; $i < 6; $i++) {
            $codigo .= self::LETRAS[random_int(0, strlen(self::LETRAS) - 1)];
        }

        return "AB-{$codigo}";
    }

    /** Se puede usar: nunca se canjeó, o el pedido que lo usó se canceló sin que entrara un pago (el vale vuelve). */
    public static function libre(Vale $vale): bool
    {
        if ($vale->canjeado_en === null) {
            return true;
        }
        if ($vale->canje_tipo !== 'pedido') {
            return false;
        }
        $pedido = Pedido::find($vale->canje_id);

        return $pedido !== null && $pedido->estado === Pedido::CANCELADO && $pedido->pago_confirmado_en === null
            && ! in_array($pedido->cobro_estado, [CobroDetectado::PAGADO, CobroDetectado::REVISAR], true);
    }

    /** El vale de la cuenta, si hoy todavía puede usarlo con los datos de su cuenta (que tiene que tener teléfono). */
    public static function usable(?User $cliente): ?Vale
    {
        $vale = self::deCliente($cliente);

        return $vale && self::telefono($cliente->telefono) && self::libre($vale)
            && ! self::yaUsado([$cliente->email], [$cliente->telefono], $vale->id) ? $vale : null;
    }

    /* ─── Lo que ve el cliente ───────────────────────────────────────────── */

    /**
     * La prop `valeBienvenida` (contrato con la portada): null si está apagado, si es del equipo o si esta cuenta ya no
     * puede usarlo; si no, monto, regalo, si tiene cuenta y su código personal (null sin cuenta). Nunca el código de otro.
     */
    public static function paraLaVista(Request $request): ?array
    {
        try {
            if (! self::activo()) {
                return null;
            }
            // El equipo con sesión en el panel ve la tienda igual que un visitante (pedido del dueño, 01-01-2027)
            $cliente = $request->user('cliente');
            if (! $cliente) {
                return self::datos(self::monto(), false, null);
            }
            $vale = self::usable($cliente);

            return $vale ? self::datos((float) $vale->monto, true, $vale->codigo) : null;
        } catch (\Throwable) {
            return null; // sin tabla (antes de migrar) la tienda se ve como siempre
        }
    }

    private static function datos(float $monto, bool $conCuenta, ?string $codigo): ?array
    {
        return $monto > 0 ? [
            'monto'     => $monto == (int) $monto ? (int) $monto : $monto,
            'codigo'    => $codigo,
            'regalo'    => self::REGALO,
            'conCuenta' => $conCuenta,
        ] : null;
    }

    /** La tarjeta de «Mi cuenta»: el código con su guía, o que ya lo usó. Null si no tiene vale. */
    public static function paraCuenta(User $cliente): ?array
    {
        $vale = self::deCliente($cliente);
        if (! $vale) {
            return null;
        }
        $estado = ! self::libre($vale) ? 'usado' : (self::yaUsado([$cliente->email], [$cliente->telefono], $vale->id) ? 'bloqueado' : 'disponible');

        return [
            'codigo' => $vale->codigo,
            'monto'  => (float) $vale->monto,
            'regalo' => self::REGALO,
            'estado' => $estado,
            'usado_en' => $estado === 'usado' ? $vale->canjeado_en?->toIso8601String() : null,
        ];
    }

    /** Para el checkout: el vale que se aplicará, o el aviso de por qué no. */
    public static function paraCheckout(?User $cliente): ?array
    {
        if (! ($vale = self::deCliente($cliente)) || ! self::libre($vale) || ! self::telefono($cliente->telefono)) {
            return null;
        }
        if (self::yaUsado([$cliente->email], [$cliente->telefono], $vale->id)) {
            return ['aviso' => self::YA_USADO];
        }

        return ['monto' => (float) $vale->monto, 'regalo' => self::REGALO];
    }

    /* ─── Canje ──────────────────────────────────────────────────────────── */

    /**
     * Para un pedido web: el vale de la cuenta, bloqueado, y cuánto descuenta en estas líneas. Null si no corresponde.
     * Se llama dentro de la transacción que crea el pedido.
     *
     * @return array{vale: Vale, linea: int|string, descuento: float}|null
     */
    public static function paraPedido(?User $cliente, array $lineas, ?string $correo, ?string $telefono): ?array
    {
        $vale = self::deCliente($cliente);
        $vale = $vale && self::telefono($cliente->telefono) ? Vale::whereKey($vale->id)->lockForUpdate()->first() : null;
        if (! $vale || ! self::libre($vale)) {
            return null;
        }
        $donde = self::descuentoEn(array_map(fn ($l) => ['tipo' => $l['tipo'], 'nombre' => $l['nombre'], 'precio' => $l['precio']], $lineas), (float) $vale->monto);
        if (! $donde || self::yaUsado([$cliente->email, $correo], [$cliente->telefono, $telefono], $vale->id)) {
            return null;
        }

        return ['vale' => $vale, 'linea' => $donde[0], 'descuento' => $donde[1]];
    }

    /**
     * Para una venta del panel: el vale del código, bloqueado y validado contra el correo y el teléfono del cliente de
     * la venta y los de la cuenta dueña del vale. Null sin código. El vendedor no elige el monto: es el del vale.
     */
    public static function paraVenta(?string $codigo, ?string $correo, ?string $telefono): ?Vale
    {
        // Solo letras y números: «ab 7k3m9q», «AB—7K3M9Q» (guion del autocorrector) y «7K3M9Q» son el mismo código
        $codigo = strtoupper(preg_replace('/[^a-zA-Z0-9]+/', '', (string) $codigo));
        if ($codigo === '') {
            return null;
        }
        $codigo = 'AB-' . (strlen($codigo) === 8 && str_starts_with($codigo, 'AB') ? substr($codigo, 2) : $codigo);
        $falla = fn (string $m) => throw ValidationException::withMessages(['vale_codigo' => $m]);

        if (! self::activo()) {
            $falla('El vale de bienvenida está apagado en Tienda online → Configuración.');
        }
        if (! self::telefono($telefono)) {
            $falla('Anota el teléfono del cliente en la venta: el vale queda registrado a su nombre y teléfono.');
        }
        $vale = Vale::with('usuario:id,email,telefono')->where('codigo', $codigo)->lockForUpdate()->first();
        if (! $vale) {
            $falla('Ese código de vale no existe. Revísalo con el cliente (se ve en «Mi cuenta»).');
        }
        if (! self::libre($vale)) {
            $falla('Ese vale ya se usó el ' . $vale->canjeado_en->timezone('America/La_Paz')->format('d/m/Y') . '.');
        }
        if (self::yaUsado([$correo, $vale->usuario?->email], [$telefono, $vale->usuario?->telefono], $vale->id)) {
            $falla('El correo o el teléfono de este cliente ya usó un vale de bienvenida: es uno por persona.');
        }

        return $vale;
    }

    /**
     * Deja el vale como usado en ese pedido o venta. Dentro de la misma transacción, con el vale ya bloqueado.
     * En el vale quedan el correo y el teléfono de la compra (si faltan, los de la cuenta); en vale_identidades, los de
     * la compra y los de la cuenta. Si alguno ya es de otro vale, no se canjea.
     */
    public static function canjear(Vale $vale, string $tipo, int $id, ?string $correo, ?string $telefono): void
    {
        $cuenta = $vale->usuario()->first(['id', 'email', 'telefono']);
        $correos = [$correo, $cuenta?->email];
        $telefonos = [$telefono, $cuenta?->telefono];
        $yaUsado = fn () => ValidationException::withMessages([$tipo === 'venta' ? 'vale_codigo' : 'carrito' => self::YA_USADO]);

        if (self::yaUsado($correos, $telefonos, $vale->id)) {
            throw $yaUsado();
        }
        try {
            $vale->forceFill([
                'canjeado_en'    => now(),
                'canje_tipo'     => $tipo,
                'canje_id'       => $id,
                'email_canje'    => self::correo($correo) ?? self::correo($cuenta?->email),
                'telefono_canje' => self::telefono($telefono) ?? self::telefono($cuenta?->telefono),
            ])->save();
            $nuevos = array_diff(self::identidades($correos, $telefonos), DB::table('vale_identidades')->where('vale_id', $vale->id)->pluck('valor')->all());
            DB::table('vale_identidades')->insert(array_map(
                fn ($v) => ['vale_id' => $vale->id, 'valor' => $v, 'created_at' => now(), 'updated_at' => now()],
                array_values($nuevos),
            ));
        } catch (UniqueConstraintViolationException) {
            // Otro canje con el mismo correo o teléfono ganó por milisegundos: no se cobra dos veces
            throw $yaUsado();
        }
    }

    /** El código del vale que usó este pedido (para la nota de venta). */
    public static function codigoDelPedido(Pedido $pedido): ?string
    {
        return Vale::where('canje_tipo', 'pedido')->where('canje_id', $pedido->id)->value('codigo');
    }

    /** Un pedido cancelado con vale solo puede revivir si el vale sigue siendo suyo (no se usó en otro pedido). */
    public static function sigueEn(Pedido $pedido): bool
    {
        // Con turno sobre la fila del vale: si en este momento otro pedido lo está canjeando, se espera y se decide con
        // lo que quedó (si ya es del otro, este no revive: serían dos descuentos con un solo vale)
        return (float) $pedido->vale_descuento <= 0
            || Vale::where('canje_tipo', 'pedido')->where('canje_id', $pedido->id)->lockForUpdate()->first(['id']) !== null;
    }
}
