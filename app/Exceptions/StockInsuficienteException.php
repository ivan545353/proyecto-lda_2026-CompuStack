<?php

namespace App\Exceptions;

/** No hay stock disponible suficiente; es una regla de negocio que se puede capturar aparte. */
class StockInsuficienteException extends ReglaDeNegocioException
{
}