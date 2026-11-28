<?php

namespace App\Support\Api;

/**
 * Los textos que la API le muestra al cliente: un solo diccionario. La app no traduce ENUM: cada
 * estado viaja con su texto, y el texto sale de acá. No reusa `Venta::ESTADOS`, que es la voz del
 * mostrador. Cada método devuelve el texto de su clave, o la clave tal cual si no la conoce.
 */
final class TextosTienda
{
    /** Las claves son `ventas.estado`. */
    public const PEDIDO = [
        'presupuesto'       => 'Presupuesto',
        'pendiente_pago'    => 'Esperando el pago',
        'pagada'            => 'Pagado',
        'en_preparacion'    => 'Preparando tu pedido',
        'despachada'        => 'En camino',
        'lista_retiro'      => 'Listo para retirar',
        'entregada_parcial' => 'Entregado en parte',
        'entregada'         => 'Entregado',
        'cancelada'         => 'Cancelado',
        'devuelta_parcial'  => 'Devuelto en parte',
        'devuelta'          => 'Devuelto',
    ];

    /**
     * Estado del pago: es derivado, no una columna. `pendiente` tiene tres lecturas según el
     * medio y el último intento, y las dos que no son la general van aparte.
     */
    public const PAGO = [
        'aprobado'    => 'Pagado',
        'pendiente'   => 'Falta pagar',
        'en_revision' => 'Pago recibido, en revisión',
        'rechazado'   => 'Pago rechazado: podés reintentar',
        'sin_cobrar'  => 'No se cobró',
    ];

    public const PAGO_PENDIENTE_CONTADO  = 'Se paga en el local';
    public const PAGO_PENDIENTE_INTENTO  = 'Esperando la confirmación del pago';

    /** Las claves son `Venta::situacionDelPago()`: el texto que corresponde a cada situación. */
    public const SITUACION_PAGO = [
        'pagado'      => self::PAGO['aprobado'],
        'contado'     => self::PAGO_PENDIENTE_CONTADO,
        'falta_comprobante' => 'Falta cargar el comprobante de la transferencia',
        'esperando'   => self::PAGO_PENDIENTE_INTENTO,
        'en_revision' => self::PAGO['en_revision'],
        'rechazado'   => self::PAGO['rechazado'],
        'falta_pagar' => self::PAGO['pendiente'],
        'sin_cobrar'  => self::PAGO['sin_cobrar'],
    ];

    /**
     * Las claves son `intentos_pago.estado`. `vencido` y `error` no afirman un rechazo que no
     * ocurrió: dicen lo que pasó.
     */
    public const INTENTO = [
        'pendiente' => 'Esperando la confirmación',
        'aprobado'  => 'Aprobado',
        'rechazado' => 'Rechazado',
        'vencido'   => 'Venció sin respuesta',
        'error'     => 'No se pudo iniciar',
    ];

    /** Niveles de disponibilidad: nunca se publica el número de unidades. */
    public const DISPONIBILIDAD = [
        'disponible'       => 'Disponible',
        'ultimas_unidades' => 'Últimas unidades',
        'sin_stock'        => 'Sin stock',
    ];

    /**
     * El simulador se dice como lo que es, en todas partes: afirmar un cobro real
     * que no existe sería lo mismo que registrarlo como `mercadopago`.
     */
    public const PASARELA = [
        'mercadopago' => 'Mercado Pago',
        'simulador'   => 'Simulador de pagos — no es un cobro real',
    ];

    /** Las claves son las de `precios`: `contado` y `lista`. */
    public const PRECIO = [
        'contado' => 'Efectivo o transferencia',
        'lista'   => 'Mercado Pago',
    ];

    /**
     * Las claves son `ventas.medio_pago`: cómo paga el pedido. No es el texto del precio: efectivo y
     * transferencia pagan los dos el de contado, pero son dos maneras distintas de pagar.
     */
    public const MEDIO = [
        'contado'       => 'Efectivo en el local',
        'transferencia' => 'Transferencia bancaria',
        'pasarela'      => 'Mercado Pago',
    ];

    /** Por qué un medio no vale con la entrega elegida. Las claves son `ventas.medio_pago`. */
    public const MEDIO_SIN_ESA_ENTREGA = [
        'contado' => 'El pago en efectivo es sólo para retirar en el local.',
    ];

    /** Las claves son `carritos.estado`; `convertido` y `abandonado` no llegan a la app. */
    public const CARRITO = [
        'activo'      => 'En armado',
        'en_checkout' => 'Reservado mientras confirmás',
    ];

    /** Las claves son `ventas.modo_entrega`. */
    public const ENTREGA = [
        'retiro' => 'Retiro en el local',
        'envio'  => 'Envío a domicilio',
    ];

    public static function pedido(string $estado): string
    {
        return self::PEDIDO[$estado] ?? $estado;
    }

    public static function pago(string $estado): string
    {
        return self::PAGO[$estado] ?? $estado;
    }

    public static function disponibilidad(string $nivel): string
    {
        return self::DISPONIBILIDAD[$nivel] ?? $nivel;
    }

    public static function situacionDelPago(string $situacion): string
    {
        return self::SITUACION_PAGO[$situacion] ?? $situacion;
    }

    public static function intento(string $estado): string
    {
        return self::INTENTO[$estado] ?? $estado;
    }

    public static function pasarela(string $pasarela): string
    {
        return self::PASARELA[$pasarela] ?? $pasarela;
    }

    public static function precio(string $tipo): string
    {
        return self::PRECIO[$tipo] ?? $tipo;
    }

    /** Lo que se le dice al comprador al cargar el comprobante: el plazo sale de config. */
    public static function avisoTransferencia(): string
    {
        $horas = 24 * (int) config('tienda.transferencia.dias_habiles_confirmacion');

        return "Recibimos tu comprobante. Dentro de las {$horas} horas hábiles confirmamos el pago y seguimos con tu pedido.";
    }

    public static function medio(string $medio): string
    {
        return self::MEDIO[$medio] ?? $medio;
    }

    public static function carrito(string $estado): string
    {
        return self::CARRITO[$estado] ?? $estado;
    }

    public static function entrega(string $modo): string
    {
        return self::ENTREGA[$modo] ?? $modo;
    }

    /** Los modos de entrega que la tienda ofrece hoy: retiro siempre, envío sólo si está habilitado. */
    public static function modosEntrega(): array
    {
        return config('tienda.envio.habilitado') ? ['retiro', 'envio'] : ['retiro'];
    }

    /** Las entregas con que vale un medio de pago: las de config que la tienda ofrece hoy. */
    public static function modosEntregaDelMedio(string $medio): array
    {
        return array_values(array_intersect(self::modosEntrega(), config("tienda.entregas_por_medio.{$medio}", [])));
    }
}
