<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Topes de descuento
    |--------------------------------------------------------------------------
    |
    | El tope depende del permiso `venta.autorizar_descuento`: sin él rige el
    | general, con él el autorizado. Los dos son porcentajes sobre el subtotal.
    |
    | Vive en configuración y no en el código porque es un parámetro del negocio:
    | el dueño puede querer moverlo sin que nadie recompile nada. No sale de `.env`
    | porque no cambia entre entornos, y un valor en un `.env` que nadie define se
    | vuelve invisible.
    |
    | El 100 % no se alcanza por ningún camino: el tope autorizado es el techo y
    | el servicio lo valida además del Form Request.
    |
    */
    'descuento' => [
        'tope_general'    => 10,
        'tope_autorizado' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Validez del presupuesto impreso
    |--------------------------------------------------------------------------
    |
    | Días que el presupuesto declara como válidos. Vive acá por el mismo motivo que
    | el tope: es un parámetro del negocio, no una constante del programa.
    |
    */

    'presupuesto' => [
        'validez_dias' => 15,
    ],

    
    /*
    |--------------------------------------------------------------------------
    | Billetes del cobro
    |--------------------------------------------------------------------------
    |
    | Los botones que suman lo que el cliente entregó, para mostrar el vuelto en
    | la pantalla de cobro. El vuelto se muestra y no se registra. Viven acá y no
    | en la vista por el mismo motivo que los topes: cuando cambie el billete que
    | más circula, se cambia un dato y no una pantalla.
    |
    */

    'cobro' => [
        'billetes' => [2000, 10000, 20000],
    ],
];