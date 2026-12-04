# Guía de estudio: el pago de la suscripción

RestoCode cobra un plan por vez, en el sandbox de Mercado Pago. No hay carrito ni cobro recurrente. No hay tabla de pagos: el plan queda en la pivot `users_have_services`.

```php
// app/Models/User.php
public function services()
{
    return $this->belongsToMany(
        Service::class,
        'users_have_services',
        'user_fk',
        'service_fk',
        'id',
        'id',
    )->withTimestamps();
}
```

`withTimestamps()` hace que `attach()` complete `created_at`. Esa fecha es el "desde cuándo está suscripto".

La prueba de la clase sigue en `/mp/test` y no guarda nada. El cobro que contrata es `/suscripcion`.

## Dónde se abre

La dirección es `/suscripcion`.

```php
// routes/web.php
Route::get('/suscripcion', [SubscriptionsController::class, 'show'])
    ->name('subscriptions.show')
    ->middleware('auth');
Route::post('/suscripcion', [SubscriptionsController::class, 'process'])
    ->name('subscriptions.process')
    ->middleware('auth');
```

Tenés que haber iniciado sesión como usuario común. Si entrás sin sesión, el sitio te manda a `/admin/login`. Si entrás como administrador, volvés al inicio: el administrador no contrata planes.

```php
// SubscriptionsController::redirectIfAdministrator()
if (Auth::user()->role !== 'administrador') {
    return null;
}

return redirect()
    ->route('home')
    ->with('feedback.message', 'El administrador no contrata planes.')
    ->with('feedback.type', 'danger');
```

En esa pantalla ves el plan actual, desde cuándo está (`created_at` de la fila) y los planes activos. Cada uno tiene un botón "Contratar". El plan que ya tenés no se vuelve a cobrar.

```php
// SubscriptionsController::show()
return view('subscriptions.show', [
    'current' => Auth::user()->services()->first(),
    'services' => Service::where('is_active', true)->get(),
]);
```

```blade
{{-- resources/views/subscriptions/show.blade.php --}}
<p>
    Suscripto desde
    <time datetime="{{ $current->pivot->created_at }}">{{ $current->pivot->created_at }}</time>
</p>

@if ($current && (int) $current->id === (int) $service->id)
    <p>Plan actual</p>
@else
    <form action="{{ route('subscriptions.process') }}" method="post">
        @csrf
        <button type="submit" name="service_id" value="{{ $service->id }}">Contratar</button>
    </form>
@endif
```

El formulario solo manda `service_id`. No manda el precio.

## Qué se cobra

Un solo servicio: el que elegiste. El precio sale de la base, en pesos. El formulario solo manda el id. La cantidad es siempre 1.

En la base el precio está en centavos. Al leerlo, el modelo lo pasa a pesos:

```php
// app/Models/Service.php
public function price(): Attribute
{
    return Attribute::make(
        get: fn ($value) => $value / 100,
        set: fn ($value) => $value * 100,
    );
}
```

```php
// SubscriptionsController::process()
$data = $request->validate([
    'service_id' => 'required|integer|exists:services,id',
], [
    'service_id.required' => 'Tenés que elegir un plan.',
    'service_id.integer' => 'El plan elegido no es válido.',
    'service_id.exists' => 'El plan elegido no existe.',
]);

$service = Service::findOrFail($data['service_id']);
$price = (string) $service->price;
```

Si el plan no está activo, o ya es el tuyo, no se arma el cobro.

```php
if (! $service->is_active) {
    return redirect()
        ->route('subscriptions.show')
        ->with('feedback.message', 'Ese plan no está disponible.')
        ->with('feedback.type', 'danger');
}

$current = Auth::user()->services()->first();

if ($current && (int) $current->id === (int) $service->id) {
    return redirect()
        ->route('subscriptions.show')
        ->with('feedback.message', 'Ya tenés el plan '.$service->title.'.')
        ->with('feedback.type', 'danger');
}
```

## Qué le pedimos a Mercado Pago

Al apretar "Contratar", el sitio arma la orden y se la manda a Mercado Pago, igual que la prueba de la clase:

- Es un pago online.
- Va el total, que es el precio de ese plan.
- Va un ítem, con su nombre, su precio y la cantidad.
- Va el email de la persona que inició sesión.
- Va una referencia interna `user_{id}_service_{id}`. Mercado Pago no la devuelve al volver.
- Va la página a la que hay que volver si el pago sale bien: `/suscripcion/exito`.

```php
$payload = [
    'type' => 'online',
    'processing_mode' => 'manual',
    'total_amount' => $price,
    'external_reference' => 'user_'.Auth::id().'_service_'.$service->id,
    'payer' => [
        'email' => Auth::user()->email,
    ],
    'items' => [
        [
            'title' => $service->title,
            'unit_price' => $price,
            'quantity' => 1,
        ],
    ],
    'config' => [
        'online' => [
            'success_url' => route('subscriptions.success'),
            'auto_return' => 'approved',
        ],
    ],
];
```

Mercado Pago contesta con un link de pago. Antes de mostrar el botón, el sitio guarda el id del plan en la sesión. El botón "Pagar con Mercado Pago" te lleva a ese link.

```php
$ch = curl_init('https://api.mercadopago.com/v1/orders');

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: Bearer '.config('mercadopago.access-token'),
        'X-Idempotency-Key: '.bin2hex(random_bytes(16)),
    ],
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_TIMEOUT => 20,
    CURLOPT_SSL_VERIFYPEER => false,
]);

$response = curl_exec($ch);
$data = $response ? json_decode($response, true) : null;
$checkoutUrl = $data['checkout_url'] ?? null;

session(['subscription.service_id' => $service->id]);

return view('subscriptions.pay', [
    'service' => $service,
    'checkout_url' => $checkoutUrl,
]);
```

```blade
{{-- resources/views/subscriptions/pay.blade.php --}}
<form action="#" method="get" id="form-mp">
    <button type="submit">Pagar con Mercado Pago</button>
</form>

<script>
    document.getElementById('form-mp').addEventListener('submit', function (ev) {
        ev.preventDefault();
        location.href = @json($checkout_url);
    });
</script>
```

Para que Mercado Pago acepte el pedido hace falta el token en el `.env`. Si está vacío, o la respuesta no trae link, no hay botón: volvés a `/suscripcion` con un mensaje de error.

```php
if (! $checkoutUrl) {
    return redirect()
        ->route('subscriptions.show')
        ->with('feedback.message', 'No se pudo iniciar el pago. Intentá de nuevo.')
        ->with('feedback.type', 'danger');
}
```

La petición desactiva la verificación de SSL, igual que la prueba de la clase. Sin eso, cURL no llega a Mercado Pago desde esta computadora. Si la llamada tarda más de 20 segundos, se corta y también muestra el error. Esas dos opciones son `CURLOPT_SSL_VERIFYPEER` y `CURLOPT_TIMEOUT` en el bloque de arriba.

## Si el pago sale bien

Mercado Pago te devuelve a `/suscripcion/exito` y agrega datos en la dirección.

```php
// routes/web.php
Route::get('/suscripcion/exito', [SubscriptionsController::class, 'success'])
    ->name('subscriptions.success')
    ->middleware('auth');
```

Esos datos se pueden cambiar a mano. El sitio no los usa para elegir el plan. El plan es el que quedó en la sesión al armar la orden.

Si la sesión tiene un plan y la vuelta trae algún dato, se borra el plan anterior y se crea la fila del nuevo. La fecha vuelve a empezar. Después se olvida la sesión y volvés a `/suscripcion`.

```php
// SubscriptionsController::success()
$serviceId = session('subscription.service_id');

if (! $serviceId || $request->query() === []) {
    return redirect()
        ->route('subscriptions.show')
        ->with('feedback.message', 'No se pudo confirmar la suscripción.')
        ->with('feedback.type', 'danger');
}

$service = Service::find($serviceId);

$user = Auth::user();
$user->services()->detach();
$user->services()->attach($service->id);
session()->forget('subscription.service_id');
```

`$request->query()` son los datos que Mercado Pago agrega a la dirección. El `if` solo mira si hay alguno. El id del plan sale de `session('subscription.service_id')`, guardado en `process()` antes de ir a pagar.

`detach()` borra la fila anterior. `attach()` crea la nueva y, por `withTimestamps()`, le pone `created_at` de ahora. El plan en sí está explicado en [`SUSCRIPCION.md`](SUSCRIPCION.md).

Si abrís `/suscripcion/exito` a mano, sin datos en la dirección, `$request->query()` queda `[]` y no se contrata.

## El aviso

La prueba de la clase sigue en `/mp/test/receive-notification`.

```php
// routes/web.php
Route::post('/mp/test/receive-notification', [MercadoPagoTestController::class, 'receiveNotification'])
    ->withoutMiddleware(PreventRequestForgery::class)
    ->name('mp.test.receiveNotification');
```

Esa dirección no pide que haya alguien logueado. Por eso no lleva `middleware('auth')`. `withoutMiddleware(PreventRequestForgery::class)` saca el token CSRF: Mercado Pago no lo manda y, si no se saca, Laravel responde 419.

Mercado Pago manda una firma. El sitio la vuelve a calcular con la clave secreta. Si no coincide, no acepta el aviso. Si coincide, lo anota en el registro del sitio.

```php
// MercadoPagoTestController::receiveNotification()
$dataId = $request->query('data_id');
$requestId = $request->header('x-request-id');
$signature = $request->header('x-signature');
$webhookKey = config('mercadopago.webhook-key');

$signatureParts = explode(',', $signature);
$signatureTS = substr($signatureParts[0], 3);
$verificationHash = substr($signatureParts[1], 3);

$manifest = "id:$dataId;request-id:$requestId;ts:$signatureTS;";
$calculatedHash = hash_hmac('sha256', $manifest, $webhookKey);

if (! hash_equals($calculatedHash, $verificationHash)) {
    throw new \Exception('La validación de la notificación falló.');
}

Log::info('La verificación de autenticidad es correcta.');
```

La firma llega como `ts=...,v1=...`. `substr(..., 3)` salta el `ts=` y el `v1=`. `hash_hmac` recalcula el hash con la clave del `.env`. `hash_equals` compara sin filtrar, por tiempos, si coinciden.

El aviso no escribe la suscripción. En ese método no hay `attach()` ni `detach()`. Para el final, la clase acepta dar el pago por hecho al volver de `/suscripcion/exito`.

En tu computadora ese aviso no llega solo. Mercado Pago necesita una dirección pública para poder llamarla.

## Cancelar

`/suscripcion/cancelar` pide confirmación y, al confirmar, borra la fila de ese usuario. No pasa por Mercado Pago y no borra el servicio. Si no hay plan, no hay nada que cancelar.

```php
Route::get('/suscripcion/cancelar', [SubscriptionsController::class, 'delete'])
    ->name('subscriptions.delete')
    ->middleware('auth');
Route::post('/suscripcion/cancelar', [SubscriptionsController::class, 'destroy'])
    ->name('subscriptions.destroy')
    ->middleware('auth');
```

```blade
{{-- resources/views/subscriptions/delete.blade.php --}}
<form action="{{ route('subscriptions.destroy') }}" method="post">
    @csrf
    <button type="submit">Cancelar plan</button>
</form>
```

```php
// SubscriptionsController::destroy()
$current = $user->services()->first();

$user->services()->detach();
```

`detach()` sin id saca todas las filas de la pivot de ese usuario. El servicio sigue en la tabla `services`.

## Qué completar

En el `.env` hay dos líneas. El código no las lee directo: pasan por `config/mercadopago.php`.

```php
// config/mercadopago.php
return [
    'access-token' => env('MERCADO_PAGO_ACCESS_TOKEN'),
    'webhook-key' => env('MERCADO_PAGO_WEBHOOK_KEY'),
];
```

```php
config('mercadopago.access-token');
config('mercadopago.webhook-key');
```

- `MERCADO_PAGO_ACCESS_TOKEN`: el token de tu aplicación de Mercado Pago. Viaja en el header `Authorization: Bearer ...` al crear la orden.
- `MERCADO_PAGO_WEBHOOK_KEY`: la clave secreta del aviso. Es el tercer argumento de `hash_hmac`.

Sin la primera, el botón de pago no aparece. La segunda se usa solo cuando llega el aviso.

## La prueba de la clase

`/mp/test` cobra siempre los servicios 1 y 3 y no guarda el pago. Sirve para ver la orden, el botón y el aviso. La contratación real es la de arriba.

```php
// MercadoPagoTestController::show()
$services = Service::whereIn('id', [1, 3])->get();
```

Esa pantalla no llama a `attach()`. La suscripción solo se escribe en `SubscriptionsController::success()`.
