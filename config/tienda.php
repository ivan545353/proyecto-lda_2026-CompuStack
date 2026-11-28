<?php

/*
|--------------------------------------------------------------------------
| Parámetros de la tienda (API v1)
|--------------------------------------------------------------------------
|
| Son parámetros del negocio, no constantes del programa: el dueño puede moverlos
| sin tocar código. Sólo `pagos.simulador` sale de `.env`, porque es lo único que
| cambia entre entornos: en la demostración está encendido y en producción no.
|
| Los valores marcados «a revisar» son de partida: el local los confirma.
|
*/
return [

    // Sección «novedades»: productos creados dentro de la ventana, los más recientes primero.
    'novedades' => [
        'dias' => 30,   // a revisar
        'tope' => 10,   // a revisar
    ],

    // Niveles de disponibilidad. Nunca se publica el número de unidades.
    'disponibilidad' => [
        // Con esta cantidad disponible o menos (y más de cero): «Últimas unidades».
        'ultimas_unidades' => 3,   // a revisar
    ],

    // Paginado de todo listado. Más que `tope` es 422.
    'paginado' => [
        'por_pagina' => 20,
        'tope'       => 50,
    ],

    // Plazos de las reservas de stock.
    'reservas' => [
        'checkout_minutos' => 20,   // reserva al entrar al checkout
        'contado_horas'    => 48,   // pedido de contado: tiene que llegar al mostrador
        'pasarela_minutos' => 20,   // pedido que espera el pago de la pasarela
    ],

    'pagos' => [
        // Habilita el medio «Simulador — no es cobro real».
        'simulador'       => env('TIENDA_SIMULADOR', false),
        // Vigencia de un intento de pago: igual que `reservas.pasarela_minutos`, un solo plazo. Si el
        // intento termina después que la reserva, la reserva se estira hasta él.
        'intento_minutos' => 20,
    ],

    // Vigencia del enlace firmado del comprobante: lo que tarda el navegador en abrirlo, no más.
    // Vencido, se pide otro desde el detalle del pedido.
    'comprobante_minutos' => 5,

    // La transferencia bancaria. El alias y el titular no son secretos: los ve el comprador.
    'transferencia' => [
        'alias'                     => 'COMPUSTACK.TIENDA',   // a revisar: el del local
        'titular'                   => 'CompuStack S.R.L.',   // a revisar: el del local
        'horas_para_comprobante'    => 48,   // la reserva, hasta que llega el comprobante
        'dias_habiles_confirmacion' => 3,    // la reserva, una vez cargado: «72 horas hábiles»
    ],

    // Con qué entregas vale cada medio de pago: el efectivo se paga en el mostrador, así que
    // sólo con retiro. Lo leen el checkout (`modos_entrega` de cada medio) y la confirmación.
    // Si el envío está apagado, sale de todas las listas (TextosTienda::modosEntregaDelMedio).
    'entregas_por_medio' => [
        'contado'       => ['retiro'],
        'transferencia' => ['retiro', 'envio'],
        'pasarela'      => ['retiro', 'envio'],
    ],

    'envio' => [
        // Si la tienda ofrece envío además del retiro. En `false`, sólo retiro y costo cero. Lo leen
        // el checkout y la confirmación.
        'habilitado' => true,
        // Costo fijo de envío: se suma al total del pedido.
        'costo' => '8000.00',
    ],

    'carrito' => [
        // Por renglón: alcanza para una compra de hogar o pyme y frena el carrito
        // que acapara stock. Pasarse en la solicitud es 422; sumando sobre el renglón, 409.
        'cantidad_maxima' => 10,
    ],

    // La descripción breve se deriva de la completa: las primeras palabras, y nunca más de
    // `caracteres`. 25 palabras en español ocupan unos 140 a 200 caracteres, así que el tope no toca
    // un texto normal; sólo corta el que no tiene espacios.
    'descripcion_breve' => [
        'palabras'   => 25,    // a revisar
        'caracteres' => 250,
    ],

];
