# Guía de estudio: la suscripción

RestoCode vende suscripción a un servicio. Cada usuario común tiene un plan activo por vez. Lo puede contratar, cambiar y cancelar. No hay carrito, pedidos, historial ni tabla de pagos: el plan es una fila en la pivot `users_have_services`.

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

Los argumentos son, en orden: el modelo relacionado, la tabla pivot, la FK de este modelo, la FK del otro, la PK de este y la PK del otro. Es la misma forma que `Movie::genres()` en el proyecto del docente.

La relación está definida de los dos lados. En `Service`, las dos FKs van al revés.

```php
// app/Models/Service.php
public function users()
{
    return $this->belongsToMany(
        User::class,
        'users_have_services',
        'service_fk',
        'user_fk',
        'id',
        'id',
    )->withTimestamps();
}
```

Cómo se cobra está en [`PAGO.md`](PAGO.md). Acá está qué pasa con el plan.

## La tabla

La pivot se crea con su propia migración.

```php
// database/migrations/2026_11_08_120000_create_users_have_services_table.php
Schema::create('users_have_services', function (Blueprint $table) {
    $table->foreignId('user_fk')->constrained(table: 'users', column: 'id');

    $table->unsignedBigInteger('service_fk');
    $table->foreign('service_fk')->references('id')->on('services');

    $table->timestamps();

    $table->primary(['user_fk', 'service_fk']);
});
```

La clave primaria es la combinación de las dos FKs. La misma persona no puede tener dos filas del mismo servicio.

La base sí dejaría que tenga dos servicios distintos. La regla de un solo plan la cumple el controller, que borra el anterior antes de crear el nuevo.

`timestamps()` agrega `created_at` y `updated_at`. `created_at` es el "desde cuándo está suscripto". No hay otra columna de fecha.

## Los datos cargados

La consigna pide que algunos usuarios ya tengan plan desde los seeders. `UserSeeder` carga un administrador (id 1) y dos usuarios comunes (ids 2 y 3). `UserHasServiceSeeder` les da un plan a los dos comunes.

```php
// database/seeders/UserHasServiceSeeder.php
DB::table('users_have_services')->insert([
    [
        'user_fk' => 2,
        'service_fk' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ],
    [
        'user_fk' => 3,
        'service_fk' => 2,
        'created_at' => now(),
        'updated_at' => now(),
    ],
]);
```

`usuario@restocode.com` queda con el Menú QR Básico y `cliente@restocode.com` con la Landing Gastronómica. El administrador no tiene filas.

```php
// database/seeders/DatabaseSeeder.php
$this->call([
    UserSeeder::class,
    ServiceSeeder::class,
    PostSeeder::class,
    UserHasServiceSeeder::class,
]);
```

El orden importa. `UserHasServiceSeeder` va último porque sus FKs apuntan a usuarios y servicios que ya tienen que existir.

## Dónde se abre

La dirección es `/suscripcion`. Cancelar tiene la suya.

```php
// routes/web.php
Route::get('/suscripcion', [SubscriptionsController::class, 'show'])
    ->name('subscriptions.show')
    ->middleware('auth');
Route::post('/suscripcion', [SubscriptionsController::class, 'process'])
    ->name('subscriptions.process')
    ->middleware('auth');
Route::get('/suscripcion/exito', [SubscriptionsController::class, 'success'])
    ->name('subscriptions.success')
    ->middleware('auth');
Route::get('/suscripcion/cancelar', [SubscriptionsController::class, 'delete'])
    ->name('subscriptions.delete')
    ->middleware('auth');
Route::post('/suscripcion/cancelar', [SubscriptionsController::class, 'destroy'])
    ->name('subscriptions.destroy')
    ->middleware('auth');
```

Las cinco llevan `middleware('auth')`. Sin sesión, el sitio te manda a `/admin/login`.

El GET muestra y el POST modifica. La única excepción es `/suscripcion/exito`: es un GET que escribe, porque Mercado Pago te devuelve con un enlace.

El administrador tiene sesión, así que pasa el `auth`. Cada método del controller empieza preguntando por el rol.

```php
// SubscriptionsController::show()
if ($redirect = $this->redirectIfAdministrator()) {
    return $redirect;
}
```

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

Si sos usuario común, el método devuelve `null`, el `if` no entra y la petición sigue. Está en un método privado para no repetir el mismo bloque cinco veces.

En el menú, el enlace "Suscripción" aparece solo para el usuario común.

```blade
{{-- resources/views/components/layouts/main.blade.php --}}
@auth
    @if (auth()->user()->role !== 'administrador')
        <li><a class="hover:text-blue-300" href="{{ route('subscriptions.show') }}">Suscripción</a></li>
    @endif
@endauth
```

El botón "Contratar" del detalle de un servicio también lleva a `/suscripcion`.

## Qué plan tengo

```php
// SubscriptionsController::show()
return view('subscriptions.show', [
    'current' => Auth::user()->services()->first(),
    'services' => Service::where('is_active', true)->get(),
]);
```

`Auth::user()` es la persona que inició sesión. `services()->first()` trae su plan, o `null` si no tiene. No hay ids en la dirección: nadie puede mirar el plan de otra persona cambiando la URL.

La lista de abajo muestra solo los servicios activos.

```blade
{{-- resources/views/subscriptions/show.blade.php --}}
@if ($current)
    <p>{{ $current->title }}</p>
    <p>${{ $current->price }}</p>
    <p>
        Suscripto desde
        <time datetime="{{ $current->pivot->created_at }}">{{ $current->pivot->created_at }}</time>
    </p>
    <a href="{{ route('subscriptions.delete') }}">Cancelar plan</a>
@else
    <p>No tenés un plan activo.</p>
@endif
```

Los ejemplos de Blade de esta guía van sin las clases de Tailwind.

`$current->pivot` es la fila de `users_have_services` que une a esta persona con ese servicio. De ahí sale la fecha. `pivot->created_at` llega completo gracias a `withTimestamps()`.

## Contratar o cambiar

Contratar y cambiar son la misma acción. Cada plan que no es el tuyo tiene un botón "Contratar".

```blade
{{-- resources/views/subscriptions/show.blade.php --}}
@if ($current && (int) $current->id === (int) $service->id)
    <p>Plan actual</p>
@else
    <form action="{{ route('subscriptions.process') }}" method="post">
        @csrf
        <button type="submit" name="service_id" value="{{ $service->id }}">Contratar</button>
    </form>
@endif
```

El POST no escribe la suscripción. Primero valida.

```php
// SubscriptionsController::process()
$data = $request->validate([
    'service_id' => 'required|integer|exists:services,id',
], [
    'service_id.required' => 'Tenés que elegir un plan.',
    'service_id.integer' => 'El plan elegido no es válido.',
    'service_id.exists' => 'El plan elegido no existe.',
]);
```

`exists:services,id` comprueba que ese id esté en la tabla. Después el controller rechaza dos casos más: un plan inactivo y el plan que ya tenés. Aunque la vista no muestre esos botones, alguien puede armar el formulario a mano.

Si todo está bien, crea la orden en Mercado Pago y guarda en la sesión qué plan elegiste.

```php
// SubscriptionsController::process()
session(['subscription.service_id' => $service->id]);
```

Hasta acá tu plan es el de antes. Si no pagás, no cambia. Si Mercado Pago no devuelve un link, volvés a `/suscripcion` con "No se pudo iniciar el pago. Intentá de nuevo.".

## Cuando el plan cambia

Mercado Pago te devuelve a `/suscripcion/exito`. Ahí se escribe la pivot.

```php
// SubscriptionsController::success()
$serviceId = session('subscription.service_id');

if (! $serviceId || $request->query() === []) {
    return redirect()
        ->route('subscriptions.show')
        ->with('feedback.message', 'No se pudo confirmar la suscripción.')
        ->with('feedback.type', 'danger');
}
```

Hacen falta las dos cosas: un plan guardado en la sesión y algún dato en la dirección. El plan sale de la sesión, nunca de la dirección.

Esos datos no prueban que el pago exista. Quien arme una orden y escriba la dirección a mano queda suscripto. Para el final, la clase acepta dar el pago por hecho al volver.

```php
// SubscriptionsController::success()
$user = Auth::user();
$user->services()->detach();
$user->services()->attach($service->id);
session()->forget('subscription.service_id');

return redirect()
    ->route('subscriptions.show')
    ->with('feedback.message', 'Ya estás suscripto al plan '.$service->title.'.');
```

`detach()` sin id borra las filas de ese usuario. `attach()` crea la nueva y le pone `created_at` de ahora. Por eso, al cambiar de plan, la fecha vuelve a empezar.

`session()->forget()` borra el plan guardado, así que recargar la página de éxito no lo contrata otra vez.

## Cancelar

Cancelar tiene dos pasos, como borrar una entrada. El GET pide confirmación.

```php
// SubscriptionsController::delete()
$current = Auth::user()->services()->first();

if (! $current) {
    return redirect()
        ->route('subscriptions.show')
        ->with('feedback.message', 'No tenés un plan para cancelar.')
        ->with('feedback.type', 'danger');
}

return view('subscriptions.delete', [
    'service' => $current,
]);
```

La pantalla muestra el plan, su precio, desde cuándo está y un formulario.

```blade
{{-- resources/views/subscriptions/delete.blade.php --}}
<form action="{{ route('subscriptions.destroy') }}" method="post">
    @csrf
    <button type="submit">Cancelar plan</button>
</form>
<a href="{{ route('subscriptions.show') }}">Volver</a>
```

El POST borra la fila.

```php
// SubscriptionsController::destroy()
$user = Auth::user();
$current = $user->services()->first();

$user->services()->detach();

return redirect()
    ->route('subscriptions.show')
    ->with('feedback.message', 'Cancelaste el plan '.$current->title.'.');
```

Antes del `detach()`, el método repite el control de `delete()`: sin plan, no hay nada que cancelar. `$current` se guarda antes de borrar para poder nombrar el plan en el mensaje.

`detach()` borra la fila de la pivot. El servicio sigue en `services` y no queda historial. Es una sola consulta, así que no necesita transacción. Cancelar no pasa por Mercado Pago y no devuelve plata.

## Qué ve el administrador

El administrador no contrata, pero ve qué contrató cada usuario en `/admin/usuarios/{id}`.

```blade
{{-- resources/views/admin/users/show.blade.php --}}
@forelse ($user->services as $service)
    <article>
        <h3>{{ $service->title }}</h3>
        <p>${{ $service->price }}</p>
    </article>
@empty
    <p>Sin servicios contratados.</p>
@endforelse
```

`$user->services`, sin paréntesis, trae la colección ya cargada. `$user->services()`, con paréntesis, devuelve la relación, y sobre ella se llama a `first()`, `attach()` o `detach()`.

## Cómo probarlo

```powershell
php artisan migrate:fresh --seed
```

Ese comando borra la base y la vuelve a cargar. Después entrá con `usuario@restocode.com` y abrí `/suscripcion`. Tenés que ver el Menú QR Básico con su fecha. Al iniciar sesión, el sitio intenta llevarte al panel y te muestra un aviso de permisos: es el login de siempre, y desde el menú llegás a "Suscripción".

Para contratar otro plan hace falta `MERCADO_PAGO_ACCESS_TOKEN` en el `.env`. Está explicado en [`PAGO.md`](PAGO.md). Cancelar funciona sin el token.
