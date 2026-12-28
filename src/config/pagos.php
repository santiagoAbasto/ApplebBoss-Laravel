<?php

/**
 * Formas de cobro de la tienda.
 *
 * Cada forma se ofrece solo con sus datos cargados en el .env: el checkout nunca muestra
 * una que no se pueda cobrar.
 */
return [
    /*
    | Factura de las compras web (decisión del dueño, 28-12-2026): hasta `incluida_hasta` bolivianos va incluida en el
    | precio; un pedido más grande la lleva solo si el cliente la pide, y se le suma `recargo` por ciento. El 16 es
    | IVA 13 % (Ley 843, art. 15) + IT 3 % (art. 75), lo mismo que CotizacionController: si cambia uno, cambia el otro.
    */
    'factura' => ['incluida_hasta' => 1000, 'recargo' => 16],

    /*
    | QR del Banco Económico (API QR Connect). Ver App\Support\Pagos\CobroQr.
    |
    | Las credenciales son las de la cuenta de la tienda y van solo en el .env del servidor.
    | Sin la URL de producción apunta al ambiente de certificación del banco: así una prueba no cobra de verdad.
    */
    'baneco' => [
        'habilitado'    => env('BANECO_QR_HABILITADO', false),
        'base_url'      => env('BANECO_BASE_URL', 'https://apimktdesa.baneco.com.bo/ApiGateway/'),
        'usuario'       => env('BANECO_USER'),
        'clave'         => env('BANECO_PASSWORD'),
        'llave_aes'     => env('BANECO_AES_KEY'),
        'cuenta'        => env('BANECO_ACCOUNT'), // donde cae el dinero
        // Va en la URL del aviso de pago que se le da al banco. Vacío = el aviso no se atiende.
        'secreto_aviso' => env('BANECO_WEBHOOK_SECRET'),
    ],

    /*
    | Libélula — pasarela boliviana que trae tarjetas, QR Simple y Tigo Money en una sola
    | integración. El `appkey` es el secreto compartido y NUNCA sale del servidor.
    |
    | Importante: el aviso de pago de Libélula llega como un GET sin firma ni secreto
    | (manual v2.145, pág. 15). Por eso jamás se confirma un pedido con solo recibirlo:
    | se le vuelve a preguntar a Libélula con `consultar_pagos`. Ver App\Support\Pagos\Libelula.
    */
    'libelula' => [
        'habilitado' => env('LIBELULA_HABILITADO', false),
        'appkey'     => env('LIBELULA_APPKEY'),
        'base_url'   => env('LIBELULA_BASE_URL', 'https://api.libelula.bo/rest/'),
    ],

    /*
    | Binance Pay — cobro en cripto (USDT).
    |
    | Legal en Bolivia desde la Resolución 082/2024 del BCB, que derogó la prohibición.
    |
    | OJO CON EL TIPO DE CAMBIO: el precio está en Bs y Binance cobra en USDT. La tasa sale del
    | dólar PARALELO (App\Support\Pagos\TipoDeCambio), nunca del oficial: usar el equivocado es
    | perder plata en cada venta. Sin tipo de cambio, el método no se ofrece.
    |
    | MODOS:
    | - Automático: con la llave del portal de comercios (merchant.binance.com), cada pedido tiene su QR con el monto puesto.
    | - Manual: con el Binance ID, el cliente manda los USDT desde su app y sube la captura; el
    |   equipo confirma en el panel. Es el modo que queda cuando la API no responde (desde un
    |   servidor en EE. UU., Binance contesta 451 y no atiende).
    | - Manual con detección: con una llave personal de solo lectura (`lectura_*`), la tienda mira los pagos que
    |   llegaron al Binance ID y confirma sola. Ver App\Support\Pagos\CobroBinance.
    |
    | `proxy` es por dónde salen las consultas a Binance (http://… o socks5h://…): una máquina en un país donde Binance opera.
    */
    'binance' => [
        'habilitado' => env('BINANCE_PAY_HABILITADO', false),
        'api_key'    => env('BINANCE_PAY_API_KEY'),
        'api_secret' => env('BINANCE_PAY_API_SECRET'),
        'base_url'   => env('BINANCE_PAY_BASE_URL', 'https://bpay.binanceapi.com'),
        'moneda'     => env('BINANCE_PAY_MONEDA', 'USDT'),
        // El Binance ID de la cuenta de la tienda (Binance Pay → arriba, junto al nombre). No es
        // secreto: se le muestra al cliente para que envíe los USDT desde su app.
        'pay_id'     => env('BINANCE_PAY_ID'),
        // Lo que dice el QR de cobro de la tienda (app de Binance → Pay → Recibir): un enlace https://app.binance.com/qr/… No es secreto.
        'qr'         => env('BINANCE_PAY_QR'),
        'lectura_key'    => env('BINANCE_LECTURA_KEY'),
        'lectura_secret' => env('BINANCE_LECTURA_SECRET'),
        'proxy'          => env('BINANCE_PROXY'),
        // Respaldo si la fuente del paralelo no responde (cuántos Bs vale 1 USDT)
        'tasa_bob'   => env('BINANCE_PAY_TASA_BOB'),
    ],

    // Datos para pagar por transferencia / QR estático (los carga la tienda)
    'transferencia' => [
        'habilitado' => env('PAGO_TRANSFERENCIA', true),
        'banco'      => env('PAGO_BANCO', 'Banco Nacional de Bolivia'),
        'titular'    => env('PAGO_TITULAR'),
        'cuenta'     => env('PAGO_CUENTA'),
        'documento'  => env('PAGO_DOCUMENTO'),
    ],

    // Pagar al retirar en la tienda
    'efectivo_en_tienda' => [
        'habilitado' => env('PAGO_EFECTIVO_TIENDA', true),
    ],
];
