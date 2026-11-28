<?php

namespace App\Exceptions;

/** La reserva del checkout venció antes de confirmar; el renderer la traduce a 409. */
class CheckoutVencidoException extends ReglaDeNegocioException
{
    public function __construct()
    {
        parent::__construct('La reserva de tu carrito venció. Volvé a continuar desde el carrito.');
    }
}
