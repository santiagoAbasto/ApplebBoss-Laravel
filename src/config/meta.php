<?php

/*
 * Medición de Meta (píxel + API de conversiones) y catálogo.
 *
 * Sin valores por defecto a propósito: vacío = apagado. El ID del píxel también se puede pegar en
 * Tienda online → Tráfico (gana el del panel); el token de la CAPI vive SOLO en el .env, nunca en la base ni en el repo.
 * El dataset 394383963440692 («internacional») tiene dueño sin confirmar: no se configura hasta que el dueño lo confirme.
 */
return [
    'pixel_id'        => env('META_PIXEL_ID'),
    'capi_token'      => env('META_CAPI_TOKEN'),
    // Código de «Probar eventos» del Administrador de eventos: solo mientras se verifica, después se borra
    'test_event_code' => env('META_TEST_EVENT_CODE'),
    'graph_version'   => env('META_GRAPH_VERSION', 'v23.0'),
];
