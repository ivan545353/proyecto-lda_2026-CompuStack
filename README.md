# CompuStack - Sistema de Gestión - Tienda Informática

Migración a Laravel 12 del sistema de gestión desarrollado en Laboratorio de
Programación. Proyecto Integrador, **Etapas 1 y 2**: el sistema de gestión (Blade) y
la API de la tienda móvil (Flutter, en su propio repositorio).

Laboratorio de Desarrollo de Aplicaciones · Ingeniería en Sistemas
Universidad Nacional de la Patagonia Austral — Unidad Académica Caleta Olivia

---

## Propósito

Gestión interna de una tienda de informática: catálogo de productos con control
de stock, ventas de mostrador con sus cobros, compras a proveedores con
reposición automática, y administración de usuarios con permisos por rol.

El sistema original era un backend PHP con arquitectura MVC propia y un frontend
Angular separado que lo consumía como API. Esta etapa reemplaza el backend por
Laravel y las pantallas por vistas Blade, amplía el modelo de datos y corrige los
defectos relevados en la auditoría.

## Alcance

**Etapa 1.** Roles y permisos, usuarios, clientes, empleados,
categorías, marcas, productos, proveedores, órdenes de compra, movimientos de
stock, ventas y pagos. Interfaz renderizada desde Laravel con Blade y Bootstrap.

**Etapa 2.** La tienda móvil en Flutter y la API de este backend, sobre los mismos
servicios de la Etapa 1: catálogo, cuenta, carrito con reserva, pedido, pago por
Mercado Pago de prueba y consulta de compras. Los módulos de gestión conservan su
interfaz Blade.

**Fuera de alcance** Facturación con ARCA, módulo de envíos,
vales y banners: la consigna no los pide.

**App móvil de la tienda.** Vive en otro repositorio:
[`ivan545353/compustack-app`](https://github.com/ivan545353/compustack-app) (Flutter, Android,
`ar.compustack.tienda`). Consume la API de este backend; el contrato compartido es `docs/api.md`.


## Arquitectura

```
Ruta ──► Middleware ──► Form Request ──► Controlador ──► Servicio ──► Eloquent
                        (validación)     (traduce HTTP)  (negocio)    (persistencia)
                                              │
                                              └──► Vista Blade
```

Cuatro reglas sostienen el diseño:

1. **La lógica de negocio vive en `app/Services`.** Los controladores traducen
   entre HTTP y el servicio, sin reglas propias. Desde la Etapa 2 los controladores
   de la API (`Api/V1`) llaman a los mismos servicios y devuelven JSON en vez de
   vistas; si la lógica hubiera quedado en el controlador, habría que haberla reescrito.
2. **La validación de entrada vive en Form Requests.** Una capa que puede
   rechazar, no un setter que vacía el valor en silencio.
3. **Los permisos son claves nombradas y se deniegan por defecto.** No hay
   permisos por descarte ni valores por omisión permisivos.
4. **Todo importe es `decimal(12,2)`.** Nunca punto flotante.

## Modelo de datos

Dieciocho tablas en esta etapa:

| Área               | Tablas                                                                              |
| ------------------ | ----------------------------------------------------------------------------------- |
| Identidad y acceso | `users`, `roles`, `permisos`, `rol_permiso`, `empleados`, `clientes`, `direcciones` |
| Catálogo           | `categorias`, `marcas`, `productos`                                                 |
| Stock              | `movimientos_stock`                                                                 |
| Compras            | `proveedores`, `producto_proveedor`, `ordenes_compra`, `orden_compra_lineas`        |
| Ventas             | `ventas`, `venta_lineas`, `pagos`                                                   |

El esquema completo, con la justificación de cada decisión, está en
`docs/modelo-datos.md`, y el diagrama entidad-relación en `docs/der.puml`.

## Requisitos

|          | Versión                                                               |
| -------- | --------------------------------------------------------------------- |
| PHP      | 8.2 o superior, con `pdo_mysql`, `mbstring`, `bcmath`, `intl` y `zip` |
| Composer | 2.x                                                                   |
| Node.js  | 20 o superior                                                         |
| MariaDB  | 10.4 o superior (o MySQL 8)                                           |
| Git      | 2.x                                                                   |

## Instalación

```bash
git clone <url-del-repositorio> compustack
cd compustack

composer install
npm install
npm run build

cp .env.example .env
php artisan key:generate
```

Crear las dos bases de datos:

```sql
CREATE DATABASE lda_2026       CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE lda_2026_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Y levantar el esquema con datos de demostración y enlazar el almacenamiento público:

```bash
php artisan migrate --seed

php artisan storage:link
```

## Configuración

Toda la configuración sensible vive en `.env`, que **no se versiona**.
`.env.example` documenta las claves con sus valores por defecto y sin ningún
valor real.

| Clave                                       | Para qué                                                               |
| ------------------------------------------- | ---------------------------------------------------------------------- |
| `DB_CONNECTION`                             | `mariadb`                                                              |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Conexión a la base                                                     |
| `APP_LOCALE`, `APP_TIMEZONE`                | `es` y `America/Argentina/Buenos_Aires`                                |
| `APP_FAKER_LOCALE`                          | `es_AR`, para los datos ficticios                                      |
| `ADMIN_EMAIL`                               | Cuenta del administrador que crea el seeder                            |
| `ADMIN_PASSWORD`                            | Si queda vacía, el seeder genera una al azar y la imprime una sola vez |
| `SANCTUM_EXPIRATION`                        | Vigencia de la credencial de la API, en minutos. Vacía: 10080 (7 días) |
| `TIENDA_SIMULADOR`                          | Simulador de pagos del backend. **`false`**: los pagos son Mercado Pago de prueba (D-23) |
| `MERCADOPAGO_ACCESS_TOKEN`                  | Token **de prueba** del vendedor de prueba. Vacío: Mercado Pago no se ofrece |

Datos de la empresa que imprime el pedido al proveedor. Están en `.env` y no en una
tabla porque cambian al instalar el sistema, no durante su uso:

    EMPRESA_NOMBRE, EMPRESA_CUIT, EMPRESA_DIRECCION,
    EMPRESA_LOCALIDAD, EMPRESA_TELEFONO, EMPRESA_EMAIL

### Cuentas de demostración

`DatabaseSeeder` sólo siembra los datos ficticios **fuera de producción**. Las
cuentas de demostración comparten la contraseña `demo1234`:

| Correo                         | Rol                     | Entra a la gestión |
| ------------------------------ | ----------------------- | ------------------ |
| `administrativo@sistema.local` | Administrativo          | Sí                 |
| `vendedor@sistema.local`       | Vendedor                | Sí                 |
| `vendedor2@sistema.local`      | Vendedor                | Sí                 |
| `cajero@sistema.local`         | Cajero                  | Sí                 |
| `cliente@sistema.local`        | Cliente (ámbito tienda) | No                 |

La cuenta de cliente es de la tienda: entra por la app (la API), no por la web, que la
rechaza porque no es una cuenta de gestión. Al revés, las cuentas de gestión no entran por
la API. La app también permite registrar cuentas de cliente nuevas.

La cuenta de administrador es aparte y su contraseña nunca se escribe en el
código.

### Probar los pagos con Mercado Pago (entorno de pruebas)

Los pedidos de la tienda se pagan con **Mercado Pago de prueba**: no se mueve dinero real.
Cómo está implementado: `docs/guia-mercado-pago.md`.

Las credenciales de esta sección son de **cuentas de prueba** de Mercado Pago y se publican a
propósito, para que cualquiera pueda probar el sistema: no dan acceso a dinero real. Es la única
excepción a «ningún secreto en el repositorio»; una credencial real nunca se escribe acá.

**1. Configurar el backend.** En `.env`:

    TIENDA_SIMULADOR=false
    MERCADOPAGO_ACCESS_TOKEN=APP_USR-289845096639846-111120-629d74ac87ac4e18199e78b302e3e884-3838665934

Después `php artisan config:clear`. Sin el token, la app no ofrece Mercado Pago. Y la tarea
programada tiene que estar corriendo (`php artisan schedule:work`, ver «Tarea programada»): es
la que resuelve los pagos que quedan en el aire y cancela los pedidos vencidos.

El token es la credencial de producción del **vendedor de prueba**: por ser de una cuenta de
prueba, cobra sólo en el entorno de pruebas.

**2. Cuentas de prueba.** Con la **compradora** se paga en la página de Mercado Pago. La
**vendedora** es la que cobra: entrando con ella se ven los pagos recibidos.

| Cuenta    | Usuario                       | Contraseña   |
| --------- | ----------------------------- | ------------ |
| Comprador | `TESTUSER3282602461397936123` | `ADM8R4ryD2` |
| Vendedor  | `TESTUSER1171539324055463145` | `G9NTNC32KX` |

Si al entrar Mercado Pago pide un código de verificación por correo, se usan los últimos
6 dígitos del número de usuario de la cuenta de prueba.

**3. Tarjetas de prueba.** Cualquiera de estas, con vencimiento `11/30` y DNI `12345678`:

| Tarjeta              | Número                | Código |
| -------------------- | --------------------- | ------ |
| Visa                 | `4509 9535 6623 3704` | `123`  |
| Mastercard           | `5031 7557 3453 0604` | `123`  |
| American Express     | `3711 803032 57522`   | `1234` |
| Visa Débito          | `4002 7686 9439 5619` | `123`  |

**El nombre del titular decide el resultado:**

| Titular | Resultado en Mercado Pago              | Lo que muestra el sistema               |
| ------- | -------------------------------------- | --------------------------------------- |
| `APRO`  | Aprobado                               | Pedido «Pagado»                         |
| `OTHE`  | Rechazado                              | «Pago rechazado: podés reintentar»      |
| `CONT`  | Pendiente de pago                      | «Esperando la confirmación del pago»    |
| `FUND`  | Rechazado por monto insuficiente       | «Pago rechazado: podés reintentar»      |

**4. El recorrido.** Con la cuenta `cliente@sistema.local` (contraseña `demo1234`) en la app:
agregar un producto al carrito → confirmar con «Mercado Pago» → «Pagar con Mercado Pago» →
en la página de Mercado Pago, entrar con el comprador de prueba y pagar con una tarjeta de
arriba → volver a la app. Al volver, la app le pregunta al servidor y el servidor a Mercado
Pago: el resultado aparece sin hacer nada más. Con `OTHE` se puede reintentar sobre el mismo
pedido, y la mercadería sigue reservada. Sin la app, el mismo recorrido está en Postman en
`docs/demostracion/` (iniciar el pago, abrir `url_pago` en el navegador, consultar el intento).

**Antes de probar en un teléfono:** cerrar la sesión de cualquier cuenta **real** de Mercado
Pago en el Chrome del teléfono (o usar el emulador). Si no, el checkout paga con la cuenta real
y Mercado Pago rechaza mezclar una parte real con una de prueba: «Una de las partes con las que
intentás hacer el pago es de prueba».

**Para usar tus propias credenciales:** en <https://www.mercadopago.com.ar/developers>, *Tus
integraciones* → crear una aplicación de Checkout Pro → *Cuentas de prueba*: crear un vendedor
y un comprador (Argentina). Después, en una ventana de incógnito, entrar con el **vendedor de
prueba**, crear ahí una aplicación de Checkout Pro y copiar su Access Token de
*Credenciales de producción* (`APP_USR-…`): ése va en `.env`. Con el comprador se paga.

## Ejecución

```bash
php artisan serve      # http://localhost:8000
npm run dev            # recarga de assets en desarrollo
```

Con la app móvil hacen falta dos cosas más:

```bash
php artisan serve --host=0.0.0.0   # que el teléfono lo alcance por la IP de la red (HL-12)
php artisan schedule:work          # la tarea programada, en otra terminal (HL-10)
```

En la app, *Perfil → Servidor* recibe la dirección: `http://<IP de la máquina>:8000` desde un
teléfono, `http://10.0.2.2:8000` desde el emulador. Las fotos del catálogo necesitan
`php artisan storage:link`.

Para volver a una base limpia con datos ficticios:

```bash
php artisan migrate:fresh --seed
```
La aplicación queda en `http://localhost:8000` y redirige al login. No hay
registro público: las cuentas las crea un administrador.

### Tarea programada

La reposición automática corre todos los días a las 07:00 y deja una orden de
compra en borrador por proveedor con todo lo que esté por debajo del stock
mínimo. En el servidor hace falta **una sola** entrada de cron, la del
planificador de Laravel:

    * * * * * cd /ruta/del/proyecto && php artisan schedule:run >> /dev/null 2>&1

Para verla o ejecutarla a mano:

```bash
php artisan schedule:list                  # qué está programado y cuándo corre
php artisan compras:generar-reposicion     # la misma tarea, ahora
```

El comando genera **borradores**, no pedidos: nadie gasta plata sin que una
persona con `compra.aprobar` autorice el monto.

La tienda suma `tienda:vencer-reservas`, **cada minuto** y sin encimarse: suelta los
checkouts vencidos, pregunta a Mercado Pago por los intentos que siguen en el aire y
cancela los pedidos cuya reserva venció sin pago. Sin el planificador corriendo, la
mercadería reservada no vuelve al disponible y un pedido vencido sigue «Esperando el
pago» (HL-77). En desarrollo y en la demostración, en lugar del cron:

```bash
php artisan schedule:work                  # corre el planificador en primer plano
php artisan tienda:vencer-reservas         # una pasada, ahora
```

## Pruebas

```bash
php artisan test
```


Las pruebas usan **MariaDB**, no sqlite en memoria: verifican tipos de columna y
valores de `ENUM` consultando `information_schema`, y sqlite no tiene `ENUM` ni
distingue `decimal` de `float`. La base de pruebas tiene que ser el mismo motor
que la de producción. Se configura en `phpunit.xml` (`DB_DATABASE=lda_2026_testing`).

## Seguridad

Prácticas aplicadas:

- **Ningún secreto en el repositorio.** `.env` ignorado desde el primer commit,
  `.env.example` sin valores reales, `APP_KEY` generada por instalación. La
  contraseña del administrador se toma del entorno o se genera al azar.
- **Denegación por defecto en los permisos.** Los permisos son acciones
  nombradas (`venta.anular`, `compra.aprobar`). Lo que no está asignado, no se
  puede hacer.
- **El hash de contraseña nunca sale del modelo.** `User::$hidden`.
- **El stock no es asignable en masa.** `Producto::$guarded` deja fuera `stock`,
  `stock_reservado` y `costo_promedio`: sólo los modifica el servicio de stock,
  y siempre dejando movimiento en el kardex.
- **Todo importe en `decimal`.** Un test recorre la base entera y falla si
- **El estado de la cuenta se revalida en cada request**, no sólo al ingresar.
  Deshabilitar a un usuario lo desconecta en su próxima acción.
- **El ámbito se lee de la tabla `roles`, nunca del nombre del rol.** Renombrar un
  rol no cambia lo que puede hacer nadie.
- **El login no revela qué cuentas existen.** Mismo mensaje para correo
  inexistente y contraseña incorrecta, con límite de cinco intentos por minuto.
  aparece una columna en punto flotante.


## Estructura del proyecto

```
app/
├── Console/Commands/       compras:generar-reposicion
├── Exceptions/             ReglaDeNegocio, StockInsuficiente, TransicionInvalida
├── Http/
│   ├── Controllers/        traducen HTTP ↔ servicio, sin lógica; Api/V1: los 11 de la API
│   ├── Middleware/         VerificarUsuarioActivo, VerificarAmbitoGestion; Api/: ForzarJson,
│   │                       SesionOpcional, VerificarCuentaTienda
│   ├── Requests/           Form Requests: validación de entrada y de filtros; Api/: los de la API
│   └── Resources/Api/      la forma JSON de cada recurso (docs/api.md)
├── Models/                 Eloquent, con $table declarado y un scope por filtro
├── Providers/              registro de Gates (deny-by-default)
├── Services/               22 servicios: LA lógica de negocio, la misma para la web y la API
└── Support/                MaquinaEstadosVenta, MaquinaEstadosCompra, Importe,
                            ReglasFiscales, Like, Slug

database/
├── migrations/             23 archivos: las 18 tablas de la Etapa 1 y los cambios
│                           posteriores, en orden de dependencia
├── seeders/                roles y permisos, administrador, datos ficticios
└── factories/

resources/
├── js/
│   ├── app.js              arranque y comportamientos cortos de formulario
│   └── componentes/        líneas repetibles, selects buscables, gestor de
│                           imágenes, recepción, gráficos del panel
├── scss/                   Bootstrap + estilos propios (sin Tailwind)
└── views/                  16 carpetas
    ├── layouts/            app (navbar y pie) y auth (pantalla completa)
    ├── partials/           navbar, footer, alertas, resumen de errores
    ├── components/         opciones de categoría, gestor de imágenes
    ├── auth/ · cuenta/     login, restablecimiento, contraseña propia
    ├── panel/              panel propio y general, con el filtro de período
    ├── categorias/ · marcas/ · productos/            catálogo
    ├── personal/ · clientes/                         personas
    ├── proveedores/ · compras/ · stock/              compras y kardex
    ├── ventas/             listado, ficha, formulario, cobro, devolución y los
    │                       dos PDF: comprobante y listado exportado
    └── roles/              index y formulario de permisos

docs/                       modelo de datos, DER, planes, contrato de la API,
                            guía de Mercado Pago
legacy/                     sistema original congelado (ver legacy/README.md)
tests/
├── Feature/                rutas, permisos, filtros y flujos completos
└── Unit/                   máquinas de estado, formato de importes, reglas fiscales
```

## Trabajo pendiente

Decisiones tomadas a conciencia, con su motivo:

- **Las imágenes nuevas se pierden si el formulario vuelve con un error en
  otro campo.** El navegador no permite volver a completar un campo de
  archivo. Resolverlo requiere subir cada imagen apenas se elige, a un
  almacenamiento temporal, con un endpoint propio y una tarea que limpie lo
  abandonado. El formulario avisa que hay que volver a elegirlas.
- **Los selectores con búsqueda cargan todas las opciones en el HTML**, y el
  formulario de venta además manda el precio y el disponible de cada producto como
  JSON para la vista previa de los importes. Sirve con el catálogo y el padrón de la
  demostración; con miles de productos o clientes hace falta buscar contra el
  servidor. El componente está preparado para recibir ese modo (`data-buscable-url`),
  y es trabajo pendiente.
- **El bloque de campo se repite en los tres formularios**: etiqueta, campo,
  ayuda y error. Corresponde un componente Blade `<x-campo>`. No se hizo en la
  Fase 3 para no mezclar un refactor con módulos nuevos.
- **El filtro por categoría no recorre subcategorías en el listado de
  categorías**, a diferencia del de productos. Es deliberado: uno es
  navegación y el otro es búsqueda.
- **Las pantallas de cobro y devolución no calculan nada en el navegador.** La de cobro
no suma los medios en vivo ni ofrece un «todo en efectivo»; la de devolución no
muestra cuánta plata va a volver antes de enviar. Las dos funcionan sin JavaScript a
propósito, y en el segundo caso hay un motivo de fondo: el monto lo calcula el
servidor con la parte proporcional del descuento, y duplicar una fórmula de dinero en
el cliente es más riesgo que el que la vista previa del formulario de venta ya tiene
asumido. Quedan como trabajo pendiente.

## Documentación

| Documento                       | Contenido                                                   |
| ------------------------------- | ----------------------------------------------------------- |
| `docs/modelo-datos.md`          | Esquema completo y justificación de cada decisión           |
| `docs/der.puml`                 | Diagrama entidad-relación                                   |
| `docs/plan-migracion.md`        | Fases, orden y criterios de terminado                       |
| `legacy/README.md`              | Procedencia y estado del sistema congelado                  |
| `docs/plan-etapa-2.md`          | Plan de la Etapa 2: decisiones, hallazgos, tramos y su estado |
| `docs/api.md`                   | El contrato de la API que comparten el backend y la app      |
| `docs/guia-mercado-pago.md`     | Cómo se integró Mercado Pago, paso a paso, para repetirlo     |

---

Autor: Daniel Iván Reales · Laboratorio de Desarrollo de Aplicaciones, 2026.
