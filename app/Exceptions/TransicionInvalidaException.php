<?php

namespace App\Exceptions;

/**
 * Una transición de estado que no está declarada. Extiende ReglaDeNegocioException, así hereda su
 * único punto de traducción y se puede capturar específicamente. La usan las máquinas de estados de
 * compras y de ventas.
 */
class TransicionInvalidaException extends ReglaDeNegocioException
{
}