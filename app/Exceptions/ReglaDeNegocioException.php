<?php

namespace App\Exceptions;

use Exception;

/**
 * Una regla de negocio que el usuario violó y puede corregir: el dato está bien escrito, pero la
 * operación no corresponde (lo mal escrito es del Form Request; lo que se rompió, del log). Se traduce
 * en bootstrap/app.php una sola vez para toda la aplicación, así ningún controlador necesita try/catch.
 */
class ReglaDeNegocioException extends Exception
{
}