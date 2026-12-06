# Guía de estudio: el dashboard del admin

El dashboard es la pantalla inicial del panel. Muestra dos estadísticas de las suscripciones (F2): el plan con más suscriptores y el mes con mayor facturación. Es la F4 del final.

No tiene tablas nuevas ni migraciones. Los datos salen de la pivot `users_have_services` y de la tabla `services`.

## Dónde se abre

La dirección es `/admin/dashboard`, con el nombre de ruta `admin.dashboard`.

```php
// routes/web.php
Route::get('/admin/dashboard', [AdminDashboardController::class, 'index'])->name('admin.dashboard')->middleware('auth')->middleware('administrator');
```

Tiene `auth` y `administrator`, como el resto del panel. Sin sesión, `auth` manda a `/admin/login`. Con un usuario común, `administrator` lo manda a `/` con el aviso de que no es administrador.

El login del admin redirige acá. Antes iba a `admin.posts.index`:

```php
// app/Http/Controllers/AuthController.php, processForm()
return redirect()
    ->route('admin.dashboard')
    ->with('feedback.message', 'Sesión iniciada con éxito. ¡Hola de nuevo!');
```

El enlace de la marca del panel, el ítem "Dashboard" del nav lateral y el enlace "Panel" del nav público también apuntan a `admin.dashboard`.

## Por qué Eloquent y no SQL

El docente no usa agregados (`groupBy`, `DATE_FORMAT`) en sus ejemplos. Por eso el cálculo usa solo relaciones y colecciones de Laravel. Así el mismo código corre en MySQL y en SQLite, y cada paso se puede explicar en la oral.

## El controller

`AdminDashboardController@index` hace dos cosas.

**Plan con más suscriptores.** `withCount('users')` agrega a cada servicio el número de filas de la pivot, en la columna `users_count`. Después se ordena de mayor a menor.

```php
$services = Service::withCount('users')
    ->orderBy('users_count', 'desc')
    ->get();

$topService = $services->first();
```

`withCount` es una subconsulta que cuenta las filas de `users_have_services` por cada servicio. Cada servicio sale con `users_count`. Si el primero tiene `users_count` en 0, nadie contrató ningún plan.

**Mes con mayor facturación.** Acá el conteo no alcanza: hace falta sumar precios por mes. Se cargan los servicios con sus usuarios y se recorre cada fila de la pivot.

```php
foreach (Service::with('users')->get() as $service) {
    foreach ($service->users as $user) {
        $month = Carbon::parse($user->pivot->created_at)->format('Y-m');

        $billingByMonth[$month] = ($billingByMonth[$month] ?? 0) + $service->price;
    }
}
```

Puntos clave:

- `$user->pivot` es la fila de la pivot. `withTimestamps()` en la relación (en `Service::users()`) hace que `created_at` esté disponible ahí. Es la fecha de la contratación.
- `Carbon::parse()` se usa porque el `created_at` de la pivot llega como string: el modelo `Pivot` no tiene casts de fecha.
- La clave del arreglo es el mes (`2026-12`). Cada fila suma el precio del servicio al mes de su contratación.
- `$service->price` ya llega en pesos porque el accessor de `Service::price()` divide por 100.

Luego se ordena por mes y se busca el máximo:

```php
krsort($billingByMonth);

$topMonthKey = array_keys($billingByMonth, max($billingByMonth))[0];
```

`krsort` ordena las claves de más reciente a más antiguo. Si dos meses empatan, gana el más reciente. `array_keys` con el valor máximo devuelve los meses que tienen ese total; `[0]` toma el primero.

El controller pasa a la vista `topService`, `services`, `billingByMonth` y `topMonth`.

## La vista

`resources/views/admin/dashboard.blade.php` usa `<x-layouts.admin>`, como el resto del panel.

- Dos `<article>` arriba con las estadísticas principales, cada uno con su `<h2>` y una `<dl>`. Si no hay datos, dicen "Sin contrataciones.".
- Debajo, dos tablas con `scope="col"`: suscriptores por plan y facturación por mes. Son el detalle de lo que sale en las tarjetas.
- Los precios se imprimen con `{{ }}`, como en el resto de las vistas.

La condición del plan top es `$topService && $topService->users_count > 0`. Sin ese chequeo, un plan sin contrataciones aparecería como ganador con 0 suscriptores.

## Cómo probarlo

```powershell
php artisan migrate:fresh --seed
php artisan serve
```

Pruebas:

- Sin sesión, `/admin/dashboard` responde 302 a `/admin/login`.
- Con `usuario@restocode.com` / `restocode`, responde 302 a `/` con el aviso de que no es administrador.
- Con `admin@restocode.com` / `restocode`, el login cae en el dashboard con el mensaje de bienvenida. El plan con más suscriptores y el mes con mayor facturación aparecen en las tarjetas.
- Contratar otro plan desde `/suscripcion` cambia las estadísticas. Cancelar el único plan de todos deja "Sin contrataciones.".
- El ítem "Dashboard" del nav lateral queda marcado con `aria-current`.

## Lo que no hace

- No filtra por rango de fechas ni por año.
- No cuenta cancelaciones: borrar una fila de la pivot saca ese cobro de las estadísticas.
- El conteo y la facturación van por filas de contratación: varias del mismo plan suman.
- No calcula facturación real: es el precio del plan por cantidad de filas, sin tabla de pagos.
- No tiene pruebas automáticas: solo existe `ExampleTest`.
