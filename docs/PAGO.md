# Guía de estudio: el pago de prueba

Esta página no es una tienda. Es la prueba de la clase, pasada a los servicios de RestoCode. Siempre cobra los mismos dos servicios y no guarda el pago en la base.

El flujo real de compra o contratación todavía no está definido: ver la sección Final de [ROADMAP.md](ROADMAP.md) (F1 y F2).

## Dónde se abre

La dirección es `/mp/test`.

Tenés que haber iniciado sesión. Si entrás sin sesión, el sitio te manda a `/admin/login`.

## Qué se cobra

Siempre los servicios con id 1 y 3. En la pantalla ves el nombre, el precio, la cantidad (siempre 1) y el total. El precio ya está en pesos.

## Qué le pedimos a Mercado Pago

Al abrir la página, el sitio arma el cobro y se lo manda a Mercado Pago:

- Es un pago online.
- Va el total.
- Va cada servicio, con su nombre, su precio y la cantidad.
- Va el email de la persona que inició sesión.
- Va la página a la que hay que volver si el pago sale bien.

Mercado Pago contesta con un link de pago. El botón "Pagar con Mercado Pago" te lleva a ese link.

Para que Mercado Pago acepte el pedido hace falta el token en el `.env`. Si está vacío, rechaza el cobro y la página se corta, porque no hay link de pago.

## Si el pago sale bien

Mercado Pago te devuelve a `/mp/test/success`. La pantalla muestra los datos de esa vuelta.

Esos datos se pueden cambiar a mano. Sirven para ver que volviste. No alcanzan para dar el pago por hecho.

## El aviso que sí importa

La prueba de que el pago es real llega por otro lado, a `/mp/test/receive-notification`.

Esa dirección no pide que haya alguien logueado. Mercado Pago manda una firma. El sitio la vuelve a calcular con la clave secreta. Si no coincide, no acepta el aviso. Si coincide, lo anota en el registro del sitio. No escribe nada en la base.

En tu computadora ese aviso no llega solo. Mercado Pago necesita una dirección pública para poder llamarla.

## Qué completar

En el `.env` hay dos líneas vacías:

- `MERCADO_PAGO_ACCESS_TOKEN`: el token de tu aplicación de Mercado Pago.
- `MERCADO_PAGO_WEBHOOK_KEY`: la clave secreta del aviso.

Sin la primera, el botón de pago no aparece. La segunda se usa solo cuando llega el aviso.
