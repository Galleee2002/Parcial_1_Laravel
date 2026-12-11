# Guía de estudio: modelos y middleware

Esta guía explica los modelos de `app/Models/` y el middleware de `app/Http/Middleware/`: qué hace cada archivo, cómo se conecta con las rutas, los controladores y la base de datos, y qué conviene saber para explicarlo en la oral. Sigue el mismo formato que [`CONTROLADORES.md`](CONTROLADORES.md), que conviene leer antes.

Las rutas están en [`routes/web.php`](../routes/web.php) y el alias del middleware en [`bootstrap/app.php`](../bootstrap/app.php). Las reglas del parcial están en [`RULES.md`](RULES.md).

## 1. Qué es un modelo y qué es un middleware

Un **modelo** representa una tabla de la base de datos. Cada fila de la tabla es un objeto PHP. Laravel lo llama Eloquent. El modelo lee y escribe datos; no decide qué respuesta se devuelve.

Un **middleware** es código que corre antes del controlador. Puede dejar pasar la petición o cortarla con una redirección. No atiende la petición por sí mismo.

El recorrido de una petición en RestoCode es:

```
navegador → routes/web.php → middleware → controlador → modelo (Eloquent) → base de datos
                                                    ↘ vista Blade
```

## 2. Mapa de los 4 archivos

| Archivo | Tipo | Tabla o rol | Quién lo usa |
|---|---|---|---|
| `Post.php` | Modelo | Tabla `posts` (entradas del blog) | `PostsController`, `AdminPostsController`, `HomeController` |
| `Service.php` | Modelo | Tabla `services` (planes) | `ServicesController`, `HomeController`, `SubscriptionsController`, `AdminDashboardController`, `MercadoPagoTestController` |
| `User.php` | Modelo | Tabla `users`, es el modelo de autenticación | `AuthController`, `ProfileController`, `AdminUsersController`, `SubscriptionsController`, `AdminDashboardController` |
| `EnsureIsAdministrator.php` | Middleware | Alias `administrator` | Rutas `/admin/*` (dashboard, posts y usuarios) |

No hay modelo para la tabla pivot `users_have_services`. Se accede a ella por medio de las relaciones de `User` y `Service`.

## 3. Convenciones comunes

**`$fillable` en cada modelo.** Es la lista de campos que `create()` y `update()` pueden asignar en masa (*mass assignment*). Cualquier campo que no esté en la lista se ignora. Así, un campo extra enviado en un formulario no puede modificar una columna que no corresponde.

**Relaciones con claves explícitas.** Las relaciones muchos a muchos indican la tabla pivot y las claves, porque el nombre no sigue la convención de Laravel (que sería `service_user`, `user_id` y `service_id`). Esto se ve en `User::services()` y `Service::users()`.

**Accesores con `Attribute::make`.** Sirven para transformar un valor al leerlo o al guardarlo. `Service::price()` es el único del proyecto.

**PHPDoc en los métodos públicos.** El parcial lo evalúa.

**Solo se copia la sintaxis activa del docente.** Las convenciones de los modelos vienen de los ejemplos del docente. No se agregan patrones nuevos.

## 4. Modelos, de simple a complejo

### 4.1 `Post`

```php
// Post::$fillable
protected $fillable = [
    'title',
    'summary',
    'content',
    'image',
    'image_description',
    'published_at',
];
```

`Post` no tiene relaciones ni accesores. Laravel toma el nombre de la tabla a partir de la clase: `Post` apunta a `posts`.

Puntos a remarcar:

- `image` e `image_description` llegaron con migraciones posteriores (`2026_11_02_100000` y `2026_11_08_100000`). Por eso aparecen en `$fillable` aunque la tabla original no los tenía.
- `image` está en `$fillable` porque `AdminPostsController::store()` agrega la ruta de la imagen a `$data` y después llama a `Post::create($data)`.
- `published_at` tampoco lo elige el usuario: lo pone el servidor con `now()->toDateString()`. Está en `$fillable` por la misma razón que `image`.
- `Post` no define `casts`. La columna `published_at` es de tipo `date`, pero PHP la recibe como texto con formato `Y-m-d`. Para este proyecto alcanza, porque solo se muestra y se ordena.

**Para la oral:** ¿por qué `published_at` está en `$fillable` si el usuario no lo completa? Porque el controlador lo asigna en el servidor, y `create()` solo acepta campos de `$fillable`.

### 4.2 `Service`

```php
// Service::price()
public function price(): Attribute
{
    return Attribute::make(
        get: fn ($value) => $value / 100,
        set: fn ($value) => $value * 100,
    );
}
```

La base guarda el precio en centavos, en una columna `unsignedInteger`. El modelo devuelve pesos:

| Valor en la base | Lo que ve PHP con `$service->price` |
|---|---|
| `150000` | `1500` |
| `280000` | `2800` |

- **`get`** divide entre 100 al leer. Por eso `AdminDashboardController` y `SubscriptionsController` reciben el precio en pesos.
- **`set`** multiplica por 100 al escribir con `create()` o `update()`.
- Los seeders insertan con `DB::table()`, así que pasan los centavos directamente y no usan el accesor. Ver [`CLAUDE.md`](../CLAUDE.md).

La relación `users()` conecta el plan con los usuarios que lo contrataron:

```php
// Service::users()
return $this->belongsToMany(
    User::class,
    'users_have_services',
    'service_fk',
    'user_fk',
    'id',
    'id',
)->withTimestamps()->withPivot('id');
```

Los parámetros, en orden:

1. `User::class`: el modelo del otro lado de la relación.
2. `'users_have_services'`: la tabla pivot.
3. `'service_fk'`: la columna de la pivot que apunta a este modelo (`Service`).
4. `'user_fk'`: la columna de la pivot que apunta al otro modelo (`User`).
5. `'id'`: la clave local, en `services`.
6. `'id'`: la clave relacionada, en `users`.

`withTimestamps()` completa `created_at` y `updated_at` en la pivot. Así el detalle de un usuario puede mostrar cuándo contrató cada plan. `withPivot('id')` trae el id de la fila de la pivot, que `SubscriptionsController::destroy()` necesita para cancelar una sola contratación.

**Para la oral:**
- ¿Por qué el precio se guarda en centavos? Para evitar decimales: un entero no pierde precisión al sumar.
- ¿Por qué el modelo devuelve pesos? El accesor hace la conversión una sola vez, en el modelo, y no en cada vista o controlador.

### 4.3 `User`

```php
#[Fillable(['name', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
```

`User` extiende `Illuminate\Foundation\Auth\User`, que es el modelo que usa la autenticación de Laravel. `Auth::attempt()` busca el usuario por email y compara la contraseña usando este modelo.

Puntos a remarcar:

- **`#[Fillable]` y `#[Hidden]`** son atributos de PHP, que Laravel 13 usa en lugar de la propiedad `protected $fillable`. Cumplen la misma función. `Hidden` evita que `password` y `remember_token` salgan en `toArray()` o en JSON.
- **`role`** está en `$fillable`. Se asigna en el servidor: `AuthController::processRegister()` escribe `'usuario'` y nunca toma el valor del formulario. Los dos valores del proyecto son `usuario` y `administrador`.
- **`password => 'hashed'`** hace que Laravel cifre la contraseña al asignarla. Por eso `ProfileController` no necesita `Hash::make()` (ver hallazgo A-5 en [`CONTROLADORES.md`](CONTROLADORES.md)).
- **`email_verified_at`** y el trait `Notifiable` vienen de la plantilla por defecto de Laravel. Son parte de la clase, aunque el proyecto no verifica emails.

La relación inversa es `services()`:

```php
// User::services()
return $this->belongsToMany(
    Service::class,
    'users_have_services',
    'user_fk',
    'service_fk',
    'id',
    'id',
)->withTimestamps()->withPivot('id');
```

Es la misma relación que `Service::users()`, con las claves en el orden inverso. Por eso `$user->services` devuelve los planes contratados, y cada plan trae `pivot->created_at`.

**Para la oral:** ¿por qué `User` no se llama `Authenticatable`? En el código la clase base se importa con ese alias: `use Illuminate\Foundation\Auth\User as Authenticatable;`. La clase del proyecto se llama `User`.

### 4.4 La tabla pivot `users_have_services`

No es un modelo. Tiene estas columnas, según su migración:

| Columna | Tipo | Función |
|---|---|---|
| `id` | `bigint` autoincremental | Identifica cada contratación |
| `user_fk` | FK a `users.id` | Usuario que contrató |
| `service_fk` | FK a `services.id` | Plan contratado |
| `created_at`, `updated_at` | timestamps | Fecha de la contratación |

La tabla no tiene índice único sobre `(user_fk, service_fk)`. Por eso un mismo usuario puede tener varias filas del mismo plan. Es la base de `attach()` y de la cancelación por `id`. Ver [`SUSCRIPCION.md`](SUSCRIPCION.md).

## 5. Middleware: `EnsureIsAdministrator`

```php
// EnsureIsAdministrator::handle()
public function handle(Request $request, Closure $next): Response
{
    if (Auth::user()->role === 'administrador') {
        return $next($request);
    }

    return redirect()
        ->route('home')
        ->with('feedback.message', 'No tenés permisos de administrador para acceder al panel.')
        ->with('feedback.type', 'danger');
}
```

### Cómo funciona

- `handle(Request $request, Closure $next)` es la firma que exige Laravel para todo middleware.
- Si el rol del usuario es `administrador`, `$next($request)` deja pasar la petición al controlador.
- Si no lo es, la petición se corta: redirige a `home` con un mensaje de error. El mensaje usa el mismo `feedback` que el resto del proyecto.

### Cómo se registra

En [`bootstrap/app.php`](../bootstrap/app.php):

```php
$middleware->redirectGuestsTo(fn () => route('auth.login.form'));

$middleware->alias([
    'administrator' => EnsureIsAdministrator::class,
]);
```

- El `alias` le da un nombre corto al middleware. Las rutas usan `->middleware('administrator')` en vez de escribir la clase completa.
- `redirectGuestsTo` le indica a `auth` a dónde mandar a un visitante sin sesión: al login.

### Cómo se usa

Todas las rutas del panel llevan los dos middleware, en este orden:

```php
Route::get('/admin/dashboard', [AdminDashboardController::class, 'index'])
    ->name('admin.dashboard')
    ->middleware('auth')
    ->middleware('administrator');
```

El orden importa. `auth` va primero: si no hay sesión, redirige al login y el código no llega a `administrator`. Si `administrator` corriera sin sesión, `Auth::user()` devolvería `null` y la línea `->role` daría un error 500.

**Diferencia entre los dos:**

| Middleware | Pregunta que responde | Si falla |
|---|---|---|
| `auth` (de Laravel) | ¿Hay sesión iniciada? | Redirige al login |
| `administrator` (propio) | ¿El usuario tiene rol de administrador? | Redirige a la home con un error |

**Para la oral:**
- ¿Por qué un usuario común va a `home` y un visitante va al login? Un visitante no tiene sesión y necesita iniciarla. Un usuario logueado sin permiso ya está autenticado: mandarlo al login sería confuso.
- ¿El rol se guarda en la sesión? No. La sesión guarda el id del usuario, y Laravel carga el usuario desde la base en cada petición. Si el rol cambia, el siguiente request ya lo ve.
- ¿Por qué no usar un Gate o una Policy? La consigna pide middleware simple, y con un solo rol alcanza una comparación de texto.

## 6. Auditoría

Revisamos los 4 archivos con el mismo criterio que [`CONTROLADORES.md`](CONTROLADORES.md): si el código hace lo que dice, si respeta las reglas del parcial y si hay un riesgo real.

| # | Sev. | Archivo y línea | Hallazgo | Clasificación | Decisión sugerida |
|---|---|---|---|---|---|
| M-1 | Baja | `Service::price()`, `set` | Si se usa `create()` o `update()` con un precio decimal, `$value * 100` puede dejar decimales. Hoy ningún controlador escribe `Service` con el accesor; los seeders usan `DB::table()`. | Latente. No se ejercita hoy. | Si algún día se escribe el precio desde código, usar `(int) round($value * 100)`. |
| M-2 | Baja | `Service.php` y `User.php` | Los dos modelos usan estilos distintos: `protected $fillable` en `Service` y atributos `#[Fillable]` en `User`. | Diferencia de estilo. Ambos funcionan. | Explicarlo. No hace falta cambiarlo. |
| M-3 | Media | `User::$fillable` con `role` | Si un controlador pasara `$request->all()` a `create()` o `update()`, cualquiera podría enviar `role`. | Riesgo latente. Hoy no ocurre: `AuthController` asigna `role` en el servidor y `ProfileController` no lo incluye. | Sin cambio. Es la defensa que se explica en la oral. Ver [`CONTROLADORES.md`](CONTROLADORES.md), sección 3.4. |
| M-4 | Baja | `Post.php` sin `casts` | `published_at` llega como texto `Y-m-d`, no como objeto de fecha. | Decisión de simplicidad. | Sin cambio. Si hiciera falta formatear la fecha, usar `'published_at' => 'date'` en `casts()`. |
| M-5 | Baja | `EnsureIsAdministrator::handle()` | `Auth::user()->role` no comprueba `null`. Hoy todas las rutas del panel llevan `auth` antes, así que nunca llega un `null`. | Protección por orden de rutas, no por código. | Opcional: `Auth::user()?->role`. Hay que documentar que `auth` va primero. |

**Verificado sin problema:**

- Todas las rutas `/admin/*` llevan `->middleware('auth')->middleware('administrator')`, en ese orden.
- `Service::users()` y `User::services()` son inversas y usan la misma tabla pivot y las mismas claves.
- `users_have_services` tiene claves foráneas a `users` y `services`, así que la base no acepta contrataciones de usuarios o planes inexistentes.
- `password` se cifra con el cast `hashed`. Ningún controlador guarda la contraseña en texto plano.
- `role` se asigna en el servidor. Ver [`CONTROLADORES.md`](CONTROLADORES.md), sección 3.4.

## 7. Glosario

- **Modelo:** clase que representa una tabla. Cada fila es un objeto.
- **Eloquent:** el ORM de Laravel. Traduce los modelos a consultas SQL.
- **`$fillable`:** lista de campos que `create()` y `update()` pueden asignar en masa.
- **Mass assignment:** asignar muchos campos de una vez desde un array.
- **Accesor:** método que transforma un valor al leerlo o al guardarlo. Se define con `Attribute::make`.
- **Cast:** conversión automática de un campo. `hashed` cifra; `datetime` convierte a fecha.
- **`belongsToMany`:** relación de muchos a muchos con una tabla pivot.
- **Tabla pivot:** tabla intermedia de una relación muchos a muchos. Aquí, `users_have_services`.
- **`withPivot`:** trae columnas de la pivot además de las del modelo relacionado.
- **`withTimestamps`:** completa `created_at` y `updated_at` en la pivot.
- **Middleware:** código que corre antes del controlador y puede dejar pasar o cortar la petición.
- **`$next`:** función que continúa la petición hacia el siguiente middleware o el controlador.
- **Alias de middleware:** nombre corto registrado en `bootstrap/app.php`.
- **`redirectGuestsTo`:** indica a `auth` a dónde redirigir a un visitante sin sesión.

## 8. Preguntas de repaso

1. ¿Qué diferencia hay entre un modelo y un controlador?
   *El modelo lee y escribe una tabla. El controlador valida, usa los modelos y elige la respuesta.*

2. ¿Por qué `$fillable` existe?
   *Limita qué campos pueden asignarse en masa. Un campo extra del formulario no modifica una columna que no está en la lista.*

3. ¿Por qué `Service::price()` divide entre 100 al leer?
   *La base guarda centavos, para no usar decimales. El accesor devuelve pesos al resto del código.*

4. ¿Qué hace `withPivot('id')` en `Service::users()`?
   *Trae el id de cada fila de la pivot, que sirve para cancelar una contratación puntual.*

5. ¿Qué significan los dos últimos `'id'` de la relación `belongsToMany`?
   *Son las claves locales: `id` de `services` y `id` de `users`, en ese orden.*

6. ¿Por qué `password` tiene el cast `hashed`?
   *Laravel cifra la contraseña al asignarla. Así no hace falta llamar a `Hash::make()` en cada controlador.*

7. ¿Por qué `role` está en `$fillable` si nunca viene del formulario?
   *Para que `create()` pueda guardarlo cuando el servidor lo asigna. Ningún formulario puede enviarlo: `AuthController` lo asigna en el servidor, y por convención del proyecto no se usa `$request->all()`.*

8. ¿Qué pasa si `administrator` corre antes que `auth`?
   *`Auth::user()` devuelve `null` y la comparación `->role` falla con error 500. Por eso `auth` va primero en todas las rutas.*

9. ¿Qué devuelve `EnsureIsAdministrator` cuando el usuario no es administrador?
   *Una redirección a `home` con un mensaje de error. Corta la petición antes del controlador.*

10. ¿Por qué `redirectGuestsTo` está en `bootstrap/app.php`?
    *Es la configuración global que indica a `auth` a dónde enviar a un visitante sin sesión, en este caso el login.*

## 9. Enlaces

- [`CONTROLADORES.md`](CONTROLADORES.md): guía de los controladores. Conviene leerla antes.
- [`RULES.md`](RULES.md): reglas de código del parcial.
- [`SUSCRIPCION.md`](SUSCRIPCION.md): pivot `users_have_services` y su uso.
- [`PERFIL.md`](PERFIL.md): `ProfileController` y la contraseña.
- [`DASHBOARD.md`](DASHBOARD.md): `AdminDashboardController` y el uso de `Service`.
- [`../routes/web.php`](../routes/web.php): todas las rutas.
- [`../bootstrap/app.php`](../bootstrap/app.php): alias del middleware.
