@php
    use App\Support\GarantiaDeVenta;
    use App\Support\TextoEnriquecido;

    $fecha = optional($venta->created_at)->timezone(config('app.timezone'));
    // Igual que la boleta A4: si la nota ya trae sus condiciones de garantía, se respetan y no se imprime plazo
    $garantiaEnNota = (bool) preg_match('/condiciones de garant/iu', strip_tags(TextoEnriquecido::aHtml($venta->notas_adicionales)));
    $relacion = ['celular' => 'celular', 'computadora' => 'computadora', 'producto_apple' => 'productoApple', 'producto_general' => 'productoGeneral'];

    // Un guion cargado a mano en el inventario cuenta como dato vacío
    $dato = fn ($v) => filled($v) && trim((string) $v) !== '-' ? trim((string) $v) : null;
    $unir = fn (...$partes) => implode(' · ', array_filter($partes));
    $con = fn (string $rotulo, $v) => $dato($v) ? "{$rotulo}: " . $dato($v) : null;
    $bat = fn ($b) => $dato($b) ? 'Batería: ' . (is_numeric($dato($b)) ? $dato($b) . ' %' : $dato($b)) : null;

    // Renglones de un equipo (vendido o recibido): nombre con capacidad y color, y sus identificadores
    $renglones = fn (string $tipo, $p) => array_values(array_filter(match ($tipo) {
        'celular' => [$unir($p->modelo, $dato($p->capacidad), $dato($p->color)), $con('IMEI 1', $p->imei_1), $con('IMEI 2', $p->imei_2),
            $con('N.º de serie', $p->numero_serie), $unir($bat($p->bateria), $con('Estado IMEI', $p->estado_imei))],
        'computadora' => [$unir($p->nombre, $dato($p->procesador)), $unir($dato($p->ram), $dato($p->almacenamiento), $dato($p->color)),
            $con('N.º de serie', $p->numero_serie)],
        'producto_apple' => [$unir($p->modelo, $dato($p->capacidad), $dato($p->color)), $con('IMEI 1', $p->imei_1), $con('IMEI 2', $p->imei_2),
            $con('N.º de serie', $p->numero_serie), $bat($p->bateria)],
        default => [$p->nombre, $con('Código', $p->codigo)],
    }));

    $sumaSubtotalItems = $sumaSubtotalItems ?? $venta->items->sum('subtotal');
    $valorPermuta = $valorPermuta ?? ($venta->valor_permuta ?? 0);
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">

    <style>
        /* =====================
   PAGE CONFIG
===================== */
        @page {
            margin: 0;
        }

        /* =====================
   BASE
===================== */
        html,
        body {
            width: 80mm;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9px;
            color: #111;
        }

        /* =====================
   WRAPPER (CENTRADO REAL)
===================== */
        .wrapper {
            width: 72mm;
            margin: 0 auto;
            padding: 22px 8px 10px 8px;
            /* 👈 baja logo + márgenes iguales */
            box-sizing: border-box;
        }

        /* =====================
   UTIL
===================== */
        .center {
            text-align: center;
        }

        .right {
            text-align: right;
        }

        .bold {
            font-weight: bold;
        }

        /* =====================
   HEADER
===================== */
        .logo {
            text-align: center;
            margin-bottom: 6px;
        }

        .logo img {
            width: 95px;
            /* 👈 logo más contenido */
        }

        .brand {
            font-size: 13px;
            font-weight: bold;
            letter-spacing: 0.5px;
            margin-top: 2px;
        }

        .brand-sub {
            font-size: 8px;
            line-height: 1.4;
        }

        /* =====================
   DIVIDER
===================== */
        .divider {
            border-top: 1px dashed #000;
            margin: 8px 0;
        }

        /* =====================
   SECTION TITLES
===================== */
        .section-title {
            font-size: 10px;
            font-weight: bold;
            margin: 6px 0 4px;
            text-transform: uppercase;
        }

        /* =====================
   INFO
===================== */
        .info p {
            margin: 2px 0;
        }

        /* =====================
   ITEMS
===================== */
        .item {
            margin-bottom: 6px;
        }

        .item-name {
            font-weight: bold;
            text-transform: uppercase;
        }

        .item-meta {
            font-size: 8px;
            line-height: 1.3;
            margin-top: 2px;
        }

        .price-line {
            display: flex;
            justify-content: space-between;
            margin-top: 2px;
            font-weight: bold;
        }

        /* =====================
   PERMUTA
===================== */
        .permuta {
            font-size: 8px;
            margin-top: 2px;
            color: #444;
        }


        /* =====================
   TOTAL (APPLE BOSS)
===================== */
        .total-box {
            margin-top: 10px;
            padding-top: 2px;
            /* solo aire, sin línea */
            text-align: right;
        }

        .total-label {
            font-size: 9px;
            font-weight: 600;
            color: #1f3a5f;
            /* azul marino suave */
            letter-spacing: 0.4px;
        }

        .total-amount {
            font-size: 17px;
            font-weight: bold;
            color: #0f2f5c;
            /* azul marino Apple Boss */
            letter-spacing: 0.6px;
        }



        /* =====================
   NOTES
===================== */
        .notes {
            margin-top: 6px;
            font-size: 9px;
        }

        /* =====================
   FOOTER
===================== */
        .footer {
            margin-top: 12px;
            text-align: center;
            font-size: 8px;
            line-height: 1.4;
        }
    </style>
</head>

<body>
@include('pdf.partials.navidad', ['compacto' => true])
    <div class="wrapper">

        <!-- LOGO -->
        <div class="logo">
            <img src="{{ public_path('images/logo.png') }}" alt="Apple Boss">
        </div>

        <!-- BRAND -->
        <div class="center">
            <div class="brand">APPLE BOSS</div>
            <div class="brand-sub">
                Edificio Fidel Anze, Av. Melchor Urquidi<br>
                entre Fidel Anze y América · Cochabamba<br>
                <strong>WhatsApp: +591 75 90 4313</strong>
            </div>
        </div>

        <div class="divider"></div>

        <!-- INFO -->
        <div class="info">
            <p><strong>Fecha:</strong> {{ optional($venta->created_at)->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</p>
            <p><strong>N° Nota:</strong> {{ $venta->codigo_nota }}</p>
            <p><strong>Cliente:</strong> {{ $venta->nombre_cliente }}</p>
            <p><strong>Tel:</strong> {{ $venta->telefono_cliente ?? '—' }}</p>
            <p><strong>Pago:</strong> {{ ucfirst($venta->metodo_pago) }}</p>
            @if($venta->metodo_pago === 'tarjeta')
            <p><strong>Tarjeta:</strong> {{ $venta->inicio_tarjeta ?? '••••' }} **** **** {{ $venta->fin_tarjeta ?? '••••' }}</p>
            @endif
            <p><strong>Vendedor:</strong> {{ $venta->vendedor->name ?? '—' }}</p>
        </div>

        <div class="divider"></div>

        <!-- ITEMS -->
        @foreach($venta->items as $item)
        @php
            $producto = $item->{$relacion[$item->tipo] ?? 'productoGeneral'} ?? null;
            $cobertura = $producto && ! $garantiaEnNota ? GarantiaDeVenta::cobertura($item->tipo, $producto, $fecha) : null;
        @endphp
        <div class="item">
            <div class="name">{{ mb_strtoupper(str_replace('_', ' ', $item->tipo)) }}</div>

            <div class="meta">
                @if($producto)
                {!! implode('<br>', array_map('e', $renglones($item->tipo, $producto))) !!}
                @endif
                @if($cobertura)
                <br><strong>Garantía:</strong> {{ $cobertura['etiqueta'] }} · {{ $cobertura['meses'] }} meses · hasta {{ $cobertura['vence']->format('d/m/Y') }}
                @endif
            </div>

            <div class="price-line">
                <span>Subtotal</span>
                <span>Bs {{ number_format($item->subtotal, 2) }}</span>
            </div>
        </div>
        @endforeach

        {{-- =====================
     PERMUTA DETALLADA
===================== --}}
        @php($recibidos = $venta->equiposEntregados()->filter(fn ($r) => $r['equipo']))
        @if($recibidos->isNotEmpty())
        <div class="divider"></div>

        <div class="info">
            <p><strong>{{ $recibidos->count() > 1 ? 'Productos entregados en permuta' : 'Producto entregado en permuta' }}</strong></p>

            @foreach($recibidos as ['tipo' => $tipo, 'equipo' => $e, 'valor' => $valor])
            <p>
                <strong>{{ $recibidos->count() > 1 ? $loop->iteration . '. ' : '' }}Tipo:</strong>
                {{ ['celular' => 'Celular', 'computadora' => 'Computadora', 'producto_apple' => 'Producto Apple'][$tipo] ?? 'Producto general' }}<br>
                {!! implode('<br>', array_map('e', $renglones($tipo, $e))) !!}
            </p>
            <p>
                <strong>Valor aplicado:</strong>
                - Bs {{ number_format($valor, 2) }}
            </p>
            @endforeach
        </div>
        @endif

        <div class="divider"></div>

        @if($valorPermuta > 0)
        <div class="price-line">
            <span>Subtotal</span>
            <span>Bs {{ number_format($sumaSubtotalItems, 2) }}</span>
        </div>
        <div class="price-line">
            <span>{{ $recibidos->count() > 1 ? 'Permuta (' . $recibidos->count() . ' equipos)' : 'Permuta' }}</span>
            <span>- Bs {{ number_format($valorPermuta, 2) }}</span>
        </div>
        @endif

        @if(($montoReserva ?? $venta->monto_reserva_aplicado ?? 0) > 0)
        <div class="price-line">
            <span>Reserva aplicada</span>
            <span>- Bs {{ number_format(($montoReserva ?? $venta->monto_reserva_aplicado), 2) }}</span>
        </div>
        @endif

        <!-- TOTAL -->
        <div class="total-box">
            <div class="total-label">TOTAL A PAGAR / DIFERENCIA</div>
            <div class="total-amount">Bs {{ number_format($totalAPagar, 2) }}</div>
        </div>

        @if($venta->moneda === 'USD' && (float) $venta->tipo_cambio > 0)
        <div class="price-line">
            <span>Pagado en dólares: $ {{ number_format($totalAPagar / $venta->tipo_cambio, 2) }} (Bs {{ number_format((float) $venta->tipo_cambio, 2) }} por dólar)</span>
        </div>
        @endif

        <!-- NOTES -->
        @if($venta->notas_adicionales)
        <div class="notes">
            <div class="section-title">Notas</div>
            {!! nl2br(e(\App\Support\TextoEnriquecido::aTexto($venta->notas_adicionales))) !!}
        </div>
        @endif

        <div class="divider"></div>

        <!-- FOOTER -->
        <div class="footer">
            Documento interno sin valor fiscal<br>
            Gracias por su preferencia
        </div>

    </div>
</body>

</html>
