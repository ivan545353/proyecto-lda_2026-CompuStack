# Mercado Pago en CompuStack: guía 

Cómo se integró el cobro con Mercado Pago (Checkout Pro), paso a paso, para quien quiera hacer lo mismo en su proyecto Laravel. Para probarlo en este sistema (credenciales, tarjetas y cuentas de
prueba), ver la sección **«Probar los pagos con Mercado Pago»** del `README`.



## Paso 1. Cuenta de desarrollador y cuentas de prueba

1. Entrá a <https://www.mercadopago.com.ar/developers> con tu cuenta de Mercado Pago y, en **Tus
   integraciones**, creá una aplicación de tipo **Checkout Pro** (pagos online).
2. Dentro de la aplicación, en **Cuentas de prueba**, creá dos: un **vendedor** y un **comprador**,
   del mismo país (Argentina). Mercado Pago no deja mezclar una parte real con una de prueba.
3. En una ventana de incógnito, entrá con el **vendedor de prueba**, creá ahí una aplicación de
   Checkout Pro y copiá su **Access Token de producción** (`APP_USR-…`). Por ser de una cuenta de
   prueba, sólo cobra en el entorno de pruebas. Es el único dato que necesita el servidor; el
   comprador de prueba es para pagar en el checkout.

## Paso 2. Configuración: el token sólo en `.env`

```dotenv
# .env (no se versiona)
MERCADOPAGO_ACCESS_TOKEN=APP_USR-xxxxxxxx...
```

```php
// config/services.php
'mercadopago' => [
    'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
    'url'          => 'https://api.mercadopago.com',
    'timeout'      => 10,
],
```

`env()` se lee sólo dentro de `config/`; el código usa `config('services.mercadopago.access_token')`.
**Sin token, Mercado Pago no se ofrece** (`App\Pagos\Pasarelas::habilitada()`): ofrecer un medio que
no puede cobrar sería prometer algo imposible.

## Paso 3. Una interfaz de pasarela, sin el SDK

Se usa el cliente `Http` de Laravel en lugar del SDK oficial: son dos llamadas y no justifican una
librería. El proveedor queda detrás de una interfaz con dos operaciones, que **no escriben en la
base** (`app/Pagos/Pasarela.php`):

```php
interface Pasarela
{
    public function iniciar(IntentoPago $intento): Inicio;      // abre el cobro, devuelve la URL
    public function consultar(IntentoPago $intento): Consulta;  // pregunta cómo quedó
}
```

Hay dos implementaciones: `PasarelaMercadoPago` y `PasarelaSimulador` (para los tests). El que guarda
y decide es un servicio (`App\Services\IntentoPagoService`), así la regla de negocio no depende del
proveedor.

## Paso 4. El intento de pago (no es un pago)

Antes de llamar a Mercado Pago se guarda un **intento** en `intentos_pago`:

| Columna                             | Para qué                                                                          |
| ----------------------------------- | --------------------------------------------------------------------------------- |
| `referencia`                        | UUID propio. Viaja como `external_reference` y es lo que se busca después         |
| `importe`                           | El saldo del pedido, **congelado** al iniciar (decimal, nunca `float`)            |
| `vence_at`                          | 20 minutos (`tienda.pagos.intento_minutos`). La preferencia vence a la misma hora |
| `estado`                            | `pendiente`, `aprobado`, `rechazado`, `vencido` o `error`                         |
| `url_pago`, `payment_id`, `detalle` | Lo que devolvió Mercado Pago                                                      |

El **pago** (la fila en `pagos`) se escribe recién cuando Mercado Pago confirma. Un intento rechazado
o vencido no deja ningún pago. Como mucho hay **un intento pendiente por pedido**: si el cliente
aprieta «Pagar» dos veces, recibe el mismo.

## Paso 5. Crear la preferencia

`PasarelaMercadoPago::iniciar()`:

```php
Http::baseUrl(config('services.mercadopago.url'))
    ->withToken(config('services.mercadopago.access_token'))
    ->withHeaders(['X-Idempotency-Key' => $intento->referencia])   // reintentar no duplica
    ->post('/checkout/preferences', [
        'items' => [[
            'title'       => 'Pedido V-00042',
            'quantity'    => 1,
            'currency_id' => 'ARS',
            'unit_price'  => (float) $intento->importe,   // la API pide número
        ]],
        'external_reference'   => $intento->referencia,
        'expires'              => true,                  // sin esto, las fechas no se aplican
        'expiration_date_from' => now()->format('Y-m-d\TH:i:s.vP'),
        'expiration_date_to'   => $intento->vence_at->format('Y-m-d\TH:i:s.vP'),
    ]);
```

De la respuesta se usa `init_point`: es la URL del checkout. Si Mercado Pago no responde o no la
devuelve, el intento queda en `error` y el cliente puede iniciar otro.

**La llamada HTTP va fuera de la transacción**: nunca se espera a un tercero con filas bloqueadas.
Primero se guarda el intento (transacción corta), después se llama, después se guarda la URL.

## Paso 6. Mandar al cliente a pagar

El endpoint `POST /api/v1/pedidos/{id}/pagos` devuelve el intento con `url_pago`. La app Flutter la
abre con `url_launcher` en una pestaña del navegador. El cliente paga ahí con su cuenta (en pruebas,
el comprador de prueba) o con una tarjeta.

## Paso 7. Verificar consultando

Cuando la app vuelve al frente llama a `GET /api/v1/pedidos/{id}/pagos/{intento}`. Si el intento está
pendiente, el servidor consulta **antes** de responder (`PasarelaMercadoPago::consultar()`):

```
GET https://api.mercadopago.com/v1/payments/search
    ?external_reference=<referencia>&sort=date_created&criteria=desc&limit=50
```

Una referencia puede tener **varios pagos** (el comprador reintenta dentro del checkout después de un
rechazo). La traducción:

| Lo que devuelve Mercado Pago                         | Estado del intento                                             |
| ---------------------------------------------------- | -------------------------------------------------------------- |
| Algún pago `approved`                                | `aprobado`                                                     |
| Si no, alguno `pending`, `in_process` o `authorized` | sigue `pendiente`                                              |
| Todos `rejected` o `cancelled`                       | `rechazado`                                                    |
| Sin pagos, otro estado (`refunded`…) o otra moneda   | sigue `pendiente`                                              |
| No contestó o error HTTP                             | sigue `pendiente`, **y no vence**: la plata pudo haber entrado |

Lo que no se puede verificar no se afirma: ante la duda, pendiente.

## Paso 8. Aplicar el resultado y acreditar

`IntentoPagoService::aplicar()`, ya con la respuesta en la mano:

1. Bloquea la venta y el intento (`lockForUpdate`) y **relee**: si otro pedido HTTP ya lo resolvió,
   no hace nada.
2. Si es `aprobado`, **compara el importe cobrado con el del intento** en centavos. Si no coincide,
   lo marca `importe_distinto`: queda aprobado pero no se acredita solo (lo revisa una persona).
3. Si es `pendiente` y el plazo pasó (con respuesta del proveedor), lo marca `vencido`.

Después, **en otra transacción**, `PagoService::acreditarIntento()` escribe la fila en `pagos` y pasa
el pedido a pagado (ahí sale el stock). Si la acreditación falla, la aprobación no se pierde: el
intento queda aprobado sin acreditar y se reintenta.

La idempotencia la garantiza la base: `pagos.intento_pago_id` y `pagos.mp_payment_id` son **únicos**,
así que consultar dos veces nunca cobra dos veces.

## Paso 9. Lo que queda en el aire: una tarea cada minuto

Si el cliente nunca vuelve a la app, nadie consulta. Por eso `php artisan tienda:vencer-reservas`
(programado cada minuto en `routes/console.php`) hace, en este orden:

1. Consulta una última vez los intentos pendientes vencidos.
2. Reintenta acreditar los aprobados que quedaron sin acreditar.
3. Recién después cancela los pedidos vencidos sin pago y devuelve el stock.

El orden importa: un pedido cuyo pago entró no se cancela por haber mirado tarde.

## Paso 10. Probarlo

- **Tests automáticos**, sin red: `Http::fake()` simula a Mercado Pago (`tests/Feature/PasarelaMercadoPagoTest.php`,
  `IntentoPagoServiceTest.php`, `Api/PagoTest.php`). Se fija que la preferencia lleve
  `external_reference` y vencimiento, y cada fila de la tabla del paso 7.
- **A mano**, contra el entorno de pruebas real de Mercado Pago: ver el `README`.

## Trampas que encontramos

| Qué pasó                                                            | Cómo se resolvió                                                                                                                                               |
| ------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| La preferencia no vencía                                            | Hace falta `expires: true` además de las fechas, en ISO 8601 con zona (HL-71)                                                                                  |
| El intento nacía vencido                                            | En MariaDB, un `TIMESTAMP NOT NULL` sin `DEFAULT` se actualiza solo al guardar: `vence_at` se pisaba al escribir la URL. Se le dio `DEFAULT` explícito (HL-73) |
| «Una de las partes con las que intentás hacer el pago es de prueba» | El navegador del teléfono tenía abierta una cuenta **real** de Mercado Pago. Cerrarla y entrar con el comprador de prueba, o usar el emulador (HL-74)          |
| Un aprobado por otro importe                                        | Se compara en centavos y se marca `importe_distinto` en lugar de acreditarlo (HL-72)                                                                           |

## Qué no se hizo, y por qué

- **Webhook (notificaciones IPN)**: necesita una dirección pública; en desarrollo y en la defensa
  haría falta un túnel, que es frágil. La consulta por `external_reference` más la tarea de cada
  minuto cubren lo mismo. En producción, el webhook sería un tercer disparador de `verificar()`, sin
  cambiar nada más.
- **`back_urls` / retorno automático**: el regreso del cliente no confirma nada, así que no aporta.
- **SDK oficial**: dos llamadas HTTP no justifican una dependencia.
