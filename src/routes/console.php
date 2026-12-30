<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Reseñas del perfil de Google: una vez al día, solo si la cuenta dueña del perfil ya se conectó en el panel
Artisan::command('resenas:google', function () {
    if (! \App\Support\ResenasDeGoogle::conectado()) {
        $this->info('Google no está conectado: no hay nada que traer.');

        return;
    }

    $n = \App\Support\ResenasDeGoogle::importar();
    $this->info("Reseñas de Google: {$n['nuevas']} nuevas, {$n['actualizadas']} actualizadas, {$n['borradas']} borradas.");
})->purpose('Trae las reseñas del perfil de Google de la tienda');

\Illuminate\Support\Facades\Schedule::command('resenas:google')->dailyAt('07:00')->withoutOverlapping();

// Análisis comercial con IA (Claude) — todos los días a las 20:00 (cierre de la tienda)
\Illuminate\Support\Facades\Schedule::command('reporte:inteligente')->dailyAt('20:00')->withoutOverlapping();

// API de integración: el registro de solicitudes se guarda 90 días. Medición de la tienda: 14 meses (política de privacidad)
\Illuminate\Support\Facades\Schedule::command('model:prune', ['--model' => [\App\Models\IntegracionSolicitud::class, \App\Models\EventoWeb::class, \App\Models\Carrito::class]])->dailyAt('03:30');

// Dólar paralelo para cobrar en USDT: se mueve minuto a minuto, así que se lee cada 30 segundos (la fuente lo mide cada 1 a 2)
Artisan::command('tipo-cambio:actualizar', function () {
    $tasa = \App\Support\Pagos\TipoDeCambio::actualizar();
    $tasa ? $this->info("Bs {$tasa} por USDT.") : $this->warn('La fuente no respondió: queda el último valor bueno.');
})->purpose('Lee el dólar paralelo con el que se cobra en USDT');

// Las tareas de cada minuto (o cada 30 s) corren dentro del programador con Artisan::call, no en un proceso nuevo: cada
// proceso arranca Laravel entero y, con 6 por minuto, el programador se llevaba un tercio del procesador del VPS (29-12-2026)
$enProceso = fn (string $tarea) => \Illuminate\Support\Facades\Schedule::call(fn () => Artisan::call($tarea))->name($tarea);
$enProceso('tipo-cambio:actualizar')->everyThirtySeconds()->withoutOverlapping(1);

// Pagos con QR: el cliente puede haber cerrado la página, así que el servidor le pregunta al banco por su cuenta
Artisan::command('pagos:revisar-qr', function () {
    $this->info(\App\Support\Pagos\CobroQr::revisarPendientes() . ' QR cerrados.');
})->purpose('Pregunta al banco por los QR sin pagar: confirma los pagados y anula los de pedidos vencidos o cancelados');

$enProceso('pagos:revisar-qr')->everyMinute()->withoutOverlapping(5);

// Lo mismo con los USDT que llegan al Binance ID de la tienda (necesita la llave de solo lectura; sin ella no hace nada)
Artisan::command('pagos:revisar-binance', function () {
    $this->info(\App\Support\Pagos\CobroBinance::revisarPendientes() . ' pagos aplicados.');
})->purpose('Busca en Binance los pagos de los pedidos en USDT y los confirma');

$enProceso('pagos:revisar-binance')->everyMinute()->withoutOverlapping(5);

// Pruebas de los cobros con las claves reales, sin tocar ningún pedido. Las usan los guiones de scripts-servidor.
Artisan::command('pagos:probar-qr {accion : generar (Bs 1), estado o anular} {qr?}', function () {
    $this->line(match ($this->argument('accion')) {
        'generar' => implode("\n", \App\Support\Pagos\BancoEconomico::generar('AB' . \Illuminate\Support\Str::upper((string) \Illuminate\Support\Str::ulid()), 1, 'Prueba Apple Boss', now()->addDay()->toDateString())),
        'estado'  => (string) \App\Support\Pagos\BancoEconomico::estado((string) $this->argument('qr'))['estado'],
        'anular'  => \App\Support\Pagos\BancoEconomico::anular((string) $this->argument('qr')) ?? 'anulado',
    });
})->purpose('Genera, consulta o anula un QR de prueba de Bs 1');

Artisan::command('pagos:probar-binance', function () {
    $pagos = \App\Support\Pagos\BinancePay::recibidos(now()->subDays(85));
    $this->info(count($pagos) . ' pagos en USDT recibidos en 85 días.');
    foreach (\App\Models\Pedido::where('metodo_pago', 'binance_pay')->where('estado', 'cancelado')->where('pago_monto_usdt', '>', 0)->where('created_at', '>', now()->subDays(85))->get() as $p) {
        $llego = collect($pagos)->contains(fn ($t) => abs((float) $t['amount'] - (float) $p->pago_monto_usdt) < 0.005 && $t['transactionTime'] >= $p->created_at->getTimestampMs());
        $this->line("{$p->codigo} (cancelado, {$p->pago_monto_usdt} USDT): " . ($llego ? 'ENTRÓ un pago por ese monto, revísalo' : 'no entró ese monto'));
    }
})->purpose('Lee los pagos recibidos en Binance y dice si alguno corresponde a un pedido cancelado');

// Pedidos sin pago: al vencer el plazo se cancelan y el equipo vuelve a la tienda. También acota cuánto vale un monto en USDT ya cotizado.
Artisan::command('pedidos:liberar-vencidos', function () {
    $this->info(\App\Support\Checkout\StockDePedidos::liberarVencidos() . ' pedidos vencidos liberados.');
})->purpose('Cancela los pedidos que vencieron sin pago y devuelve los equipos a la tienda');

$enProceso('pedidos:liberar-vencidos')->everyMinute()->withoutOverlapping(5);

// Un solo producto a la vista: de las fichas repetidas (mismo nombre y condición) queda la de menor precio y las demás esperan
Artisan::command('tienda:unificar-repetidos {--revisar : Solo muestra lo que cambiaría}', function () {
    $cambios = \App\Support\TiendaSoloDisponible::unificar(! $this->option('revisar'));
    foreach ($cambios as $c) {
        $this->line(sprintf('  #%d %s → %s', $c['id'], $c['titulo'], $c['publicado'] ? 'a la vista' : ($c['en_espera'] ? 'en espera' : 'oculta')));
    }
    $this->info(count($cambios) . ($this->option('revisar') ? ' fichas cambiarían.' : ' fichas cambiaron.'));
})->purpose('Deja una sola ficha visible por producto: la disponible de menor precio');

\Illuminate\Support\Facades\Schedule::command('tienda:unificar-repetidos')->everyFiveMinutes()->withoutOverlapping(5);

// IndexNow: Bing (y con él ChatGPT y Copilot) se entera de lo nuevo, lo que cambió y lo vendido sin esperar a rastrear
Artisan::command('seo:indexnow {--todo : Avisa el sitemap entero}', function () {
    $n = \App\Support\Seo\IndexNow::avisarCambios((bool) $this->option('todo'));
    $n === null ? $this->warn('No se avisó: dominio de prueba o IndexNow no respondió.') : $this->info("IndexNow: {$n} direcciones avisadas.");
})->purpose('Avisa a Bing por IndexNow qué direcciones del sitemap cambiaron');

\Illuminate\Support\Facades\Schedule::command('seo:indexnow')->everyFifteenMinutes()->withoutOverlapping(10);

// Carritos abandonados: el primer recordatorio una hora después del último cambio, el segundo un día después del primero
Artisan::command('carritos:recordar', function () {
    $enviados = 0;
    foreach (\App\Support\Carritos\Recuperacion::pendientes() as $carrito) {
        $enviados += (int) \App\Support\Carritos\Recuperacion::recordar($carrito);
    }
    $this->info("Recordatorios enviados: {$enviados}");
})->purpose('Manda el recordatorio a los carritos y pedidos que quedaron sin pagar');
\Illuminate\Support\Facades\Schedule::command('carritos:recordar')->everyFifteenMinutes()->withoutOverlapping(10);

// Una semana después de la entrega se pide la reseña, una sola vez por pedido y nunca a quien pidió no recibir correos
Artisan::command('resenas:pedir', function () {
    $pedidos = \App\Models\Pedido::with('items')
        ->where('estado', \App\Models\Pedido::ENTREGADO)
        ->whereNull('resena_pedida_en')
        ->whereDoesntHave('resena')
        ->whereNotNull('email_cliente')
        ->whereBetween('entregado_en', [now()->subDays(14), now()->subDays(7)])
        ->where(fn ($q) => $q->whereNull('user_id')->orWhereHas('usuario', fn ($u) => $u->where('sin_recordatorios', false)))
        ->get();
    foreach ($pedidos as $pedido) {
        \Illuminate\Support\Facades\Mail::send(new \App\Mail\PedirResena($pedido));
        $pedido->update(['resena_pedida_en' => now()]);
    }
    $this->info("Pedidos de reseña enviados: {$pedidos->count()}");
})->purpose('Pide la reseña a quien recibió su pedido hace una semana');
\Illuminate\Support\Facades\Schedule::command('resenas:pedir')->dailyAt('10:00')->withoutOverlapping();

// Unos días después de cada venta se pide la reseña por correo (una vez por venta y por cliente, nunca a quien pidió no
// recibir correos). El WhatsApp es un botón del panel; esto cubre el correo automático.
Artisan::command('resenas:pedir-ventas', function () {
    $yaPedidos = \App\Support\Resenas\Solicitud::correosYaPedidos();
    $ventas = \App\Models\Venta::with('vendedor')
        ->whereNull('pedido_id') // a quien compró en la web ya se la pide «resenas:pedir»
        ->whereNull('resena_pedida_en')
        ->whereNotNull('correo_cliente')
        ->whereBetween('created_at', [now()->subDays(5), now()->subDays(2)])
        ->orderBy('created_at')
        ->get();
    $n = 0;
    foreach ($ventas as $venta) {
        $correo = \Illuminate\Support\Str::lower(trim((string) $venta->correo_cliente));
        if ($correo === '' || isset($yaPedidos[$correo])) {
            continue;
        }
        if (\App\Support\Resenas\Solicitud::pedir($venta, null, 'auto')) {
            $yaPedidos[$correo] = true;
            $n++;
        }
    }
    $this->info("Pedidos de reseña por venta enviados: {$n}");
})->purpose('Pide reseña por correo unos días después de cada venta');
\Illuminate\Support\Facades\Schedule::command('resenas:pedir-ventas')->dailyAt('10:30')->withoutOverlapping();

// Masivo, a mano: pide reseña a los clientes con correo a los que todavía no se les pidió. Una sola vez por correo.
Artisan::command('resenas:pedir-historico {--limite=200}', function () {
    $limite = max(1, (int) $this->option('limite'));
    $yaPedidos = \App\Support\Resenas\Solicitud::correosYaPedidos();
    $ventas = \App\Models\Venta::with('vendedor')
        ->whereNull('pedido_id') // a quien compró en la web ya se la pide «resenas:pedir»
        ->whereNull('resena_pedida_en')
        ->whereNotNull('correo_cliente')
        ->orderByDesc('created_at')
        ->get();
    $n = 0;
    foreach ($ventas as $venta) {
        $correo = \Illuminate\Support\Str::lower(trim((string) $venta->correo_cliente));
        if ($correo === '' || isset($yaPedidos[$correo])) {
            continue;
        }
        if (\App\Support\Resenas\Solicitud::pedir($venta, null, 'historico')) {
            $yaPedidos[$correo] = true;
            if (++$n >= $limite) {
                break;
            }
        }
    }
    $this->info("Pedidos de reseña a clientes anteriores: {$n} (límite {$limite})");
})->purpose('Pide reseña a los clientes con correo a los que aún no se les pidió (una vez por correo)');

// Ventas a crédito: avisos por correo 3 días antes, el día y a los 1, 3 y 7 días de atraso (nunca el mismo dos veces).
// Sin recargos: solo avisa. A las 09:00 de La Paz (zona horaria de la aplicación).
Artisan::command('creditos:recordar', function () {
    $n = \App\Support\Creditos\Recordatorios::enviar();
    $this->info("Recordatorios de crédito encolados: {$n}");
})->purpose('Manda los recordatorios de cuotas de las ventas a crédito');
\Illuminate\Support\Facades\Schedule::command('creditos:recordar')->dailyAt('09:00')->withoutOverlapping();
