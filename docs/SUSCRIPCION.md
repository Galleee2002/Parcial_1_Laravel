# Guía de estudio: la suscripción

RestoCode vende suscripción a un servicio. Cada contratación es una fila en la pivot `users_have_services`. El mismo usuario puede contratar el mismo servicio más de una vez. No hay carrito ni tabla de pagos.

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
    )->withTimestamps()->withPivot('id');
}
```

Los argumentos son, en orden: el modelo relacionado, la tabla pivot, la FK de este modelo, la FK del otro, la PK de este y la PK del otro. Es la misma forma que `Movie::genres()` en el proyecto del docente. `withPivot('id')` hace falta porque la pivot tiene PK propia y cancelar apunta a una fila concreta.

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
    )->withTimestamps()->withPivot('id');
}
```

Cómo se cobra está en [`PAGO.md`](PAGO.md). Acá está qué pasa con las contrataciones.

## La tabla

La pivot se crea con su propia migración.

```php
// database/migrations/2026_11_08_120000_create_users_have_services_table.php
Schema::create('users_have_services', function (Blueprint $table) {
    $table->id();

    $table->foreignId('user_fk')->constrained(table: 'users', column: 'id');

    $table->unsignedBigInteger('service_fk');
    $table->foreign('service_fk')->references('id')->on('services');

    $table->timestamps();
});
```

La clave primaria es `id`, no la combinación de las dos FKs. Así la misma persona puede tener varias filas del mismo servicio. En el docente, `movies_have_genres` usa PK compuesta; acá se aparta a propósito para el historial de contrataciones.

`timestamps()` agrega `created_at` y `updated_at`. `created_at` es la fecha de esa contratación. No hay otra columna de fecha.

## Los datos cargados

La consigna pide que algunos usuarios ya tengan plan desde los seeders. `UserSeeder` carga un administrador (id 1) y dos usuarios comunes (ids 2 y 3). `UserHasServiceSeeder` les da contrataciones a los dos comunes; el usuario 2 tiene dos filas del mismo servicio para mostrar recontratación.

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

`usuario@restocode.com` queda con el Menú QR Básico dos veces y `cliente@restocode.com` con la Landing Gastronómica. El administrador no tiene filas.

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

La dirección es `/suscripcion`. Cancelar lleva el `id` de la fila de la pivot.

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
Route::get('/suscripcion/cancelar/{id}', [SubscriptionsController::class, 'delete'])
    ->name('subscriptions.delete')
    ->whereNumber('id')
    ->middleware('auth');
Route::post('/suscripcion/cancelar/{id}', [SubscriptionsController::class, 'destroy'])
    ->name('subscriptions.destroy')
    ->whereNumber('id')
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

## Qué contrataciones tengo

```php
// SubscriptionsController::show()
return view('subscriptions.show', [
    'contracts' => Auth::user()->services,
    'services' => Service::where('is_active', true)->get(),
]);
```

`Auth::user()` es la persona que inició sesión. `services` trae todas sus contrataciones. No hay ids de usuario en la dirección: nadie puede mirar las de otra persona cambiando la URL.

La lista de abajo muestra solo los servicios activos. Cada uno tiene botón "Contratar", aunque ya lo hayas contratado.

```blade
{{-- resources/views/subscriptions/show.blade.php --}}
@forelse ($contracts as $service)
    <p>{{ $service->title }}</p>
    <p>${{ $service->price }}</p>
    <p>
        Contratado el
        <time datetime="{{ $service->pivot->created_at }}">{{ $service->pivot->created_at }}</time>
    </p>
    <a href="{{ route('subscriptions.delete', $service->pivot->id) }}">Cancelar</a>
@empty
    <p>No tenés contrataciones.</p>
@endforelse
```

Los ejemplos de Blade de esta guía van sin las clases de Tailwind.

`$service->pivot` es la fila de `users_have_services` de esa contratación. De ahí salen la fecha y el `id` para cancelar. `pivot->created_at` llega completo gracias a `withTimestamps()`.

## Contratar

Cada plan activo tiene un botón "Contratar". Contratar otra vez el mismo plan suma otra fila.

```blade
{{-- resources/views/subscriptions/show.blade.php --}}
<form action="{{ route('subscriptions.process') }}" method="post">
    @csrf
    <button type="submit" name="service_id" value="{{ $service->id }}">Contratar</button>
</form>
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

`exists:services,id` comprueba que ese id esté en la tabla. Después el controller rechaza un plan inactivo. Aunque la vista no muestre ese botón, alguien puede armar el formulario a mano.

Si todo está bien, crea la orden en Mercado Pago y guarda en la sesión qué plan elegiste.

```php
// SubscriptionsController::process()
session(['subscription.service_id' => $service->id]);
```

Hasta acá tus contrataciones son las de antes. Si no pagás, no cambia. Si Mercado Pago no devuelve un link, volvés a `/suscripcion` con "No se pudo iniciar el pago. Intentá de nuevo.".

## Cuando se confirma el pago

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
$user->services()->attach($service->id);
session()->forget('subscription.service_id');

return redirect()
    ->route('subscriptions.show')
    ->with('feedback.message', 'Contrataste el plan '.$service->title.'.');
```

Solo `attach()`. No se borra ninguna fila anterior: cada pago suma una contratación con su `created_at`.

`session()->forget()` borra el plan guardado, así que recargar la página de éxito no lo contrata otra vez.

## Cancelar

Cancelar tiene dos pasos, como borrar una entrada. El GET pide confirmación de **una** fila, por el `id` de la pivot.

```php
// SubscriptionsController::delete()
$service = Auth::user()->services()->wherePivot('id', $id)->first();

if (! $service) {
    return redirect()
        ->route('subscriptions.show')
        ->with('feedback.message', 'No tenés esa contratación para cancelar.')
        ->with('feedback.type', 'danger');
}

return view('subscriptions.delete', [
    'service' => $service,
]);
```

La pantalla muestra el plan, su precio, la fecha y un formulario.

```blade
{{-- resources/views/subscriptions/delete.blade.php --}}
<form action="{{ route('subscriptions.destroy', $service->pivot->id) }}" method="post">
    @csrf
    <button type="submit">Cancelar contratación</button>
</form>
<a href="{{ route('subscriptions.show') }}">Volver</a>
```

El POST borra esa fila. No se usa `detach($serviceId)`: borraría todas las contrataciones de ese servicio.

```php
// SubscriptionsController::destroy()
DB::table('users_have_services')
    ->where('id', $id)
    ->where('user_fk', Auth::id())
    ->delete();

return redirect()
    ->route('subscriptions.show')
    ->with('feedback.message', 'Cancelaste el plan '.$service->title.'.');
```

Antes del delete, el método repite el control de `delete()`: sin esa fila del usuario, no hay nada que cancelar. `$service` se guarda antes de borrar para poder nombrar el plan en el mensaje.

Es una sola consulta, así que no necesita transacción. Cancelar no pasa por Mercado Pago y no devuelve plata.

## Qué ve el administrador

El administrador no contrata, pero ve las contrataciones de cada usuario en `/admin/usuarios/{id}`, con fecha.

```blade
{{-- resources/views/admin/users/show.blade.php --}}
@forelse ($user->services as $service)
    <article>
        <h3>{{ $service->title }}</h3>
        <p>${{ $service->price }}</p>
        <p>
            Contratado el
            <time datetime="{{ $service->pivot->created_at }}">{{ $service->pivot->created_at }}</time>
        </p>
    </article>
@empty
    <p>Sin servicios contratados.</p>
@endforelse
```

`$user->services`, sin paréntesis, trae la colección ya cargada. `$user->services()`, con paréntesis, devuelve la relación, y sobre ella se llama a `attach()`, `wherePivot()` u otras.

## Cómo probarlo

```powershell
php artisan migrate:fresh --seed
```

Ese comando borra la base y la vuelve a cargar. Después entrá con `usuario@restocode.com` y abrí `/suscripcion`. Tenés que ver dos contrataciones del Menú QR Básico con su fecha. Al iniciar sesión, el sitio intenta llevarte al panel y te muestra un aviso de permisos: es el login de siempre, y desde el menú llegás a "Suscripción".

Para contratar otro plan hace falta `MERCADO_PAGO_ACCESS_TOKEN` en el `.env`. Está explicado en [`PAGO.md`](PAGO.md). Cancelar funciona sin el token.
