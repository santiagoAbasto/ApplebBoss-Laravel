<?php

/*
 | Ventas a crédito. Los límites legales y los datos del vendedor que imprime el contrato.
 | Los datos de la persona (representante, carnet, domicilio) salen del entorno: el repositorio es público.
 */
return [
    // Venta a plazos con precio de lista (como las cadenas grandes): precio a crédito = contado + este % por mes sobre lo
    // que el cliente queda debiendo después de lo que paga al firmar. Se puede cobrar menos que la lista, nunca más.
    // 20 % = Bs 2.000 al mes por cada Bs 10.000 que el cliente queda debiendo (decisión del dueño, 29-12-2026: mitad + 2 cuotas)
    'recargo_mensual'    => (float) (env('CREDITO_RECARGO_MENSUAL') ?: 20),
    // La web publica el precio a crédito de cada equipo de la tienda: la inicial de abajo y el resto en estos meses
    'meses_web'          => 2,
    // Interés moratorio sobre la cuota vencida, por días (Código Civil, arts. 347 y 409: hasta 3 % mensual)
    'mora_mensual'       => 3,
    // Para cuidar el capital: el cliente entrega al firmar al menos este % del contado (en dinero o con su permuta)
    // y termina de pagar en este plazo como máximo
    'inicial_minima'     => 50,
    'plazo_maximo_meses' => 2,

    // Plan de la tienda: cuotas iguales, la 1.ª el día de la firma
    'cuotas_por_defecto'  => 4,
    // En el otro plan (cuota inicial + cuotas), la inicial sugerida es este % del contado menos la permuta
    'inicial_por_defecto' => 50,

    // Días respecto al vencimiento en que se le escribe al cliente: negativo = antes, 0 = el día, positivo = de atraso
    'recordatorios' => [-3, 0, 1, 3, 7],

    // La URL de firma vence a las 2 horas en la tablet y a las 48 si se manda al celular del cliente (otra ciudad)
    'firma_horas'        => 2,
    'firma_horas_remota' => 48,

    // El QR para escanear documentos con el celular vale 30 minutos; cada archivo, hasta 10 MB
    'documentos_minutos' => 30,
    'documento_max_kb'   => 10240,

    'ciudad' => 'Cochabamba',

    'vendedor' => [
        'razon_social'  => env('CREDITO_VENDEDOR_RAZON_SOCIAL') ?: 'Apple Boss', // vacía en el .env: la marca
        'representante' => env('CREDITO_VENDEDOR_REPRESENTANTE', ''),
        'ci'            => env('CREDITO_VENDEDOR_CI', ''),
        'domicilio'     => env('CREDITO_VENDEDOR_DOMICILIO', ''),
    ],
];
