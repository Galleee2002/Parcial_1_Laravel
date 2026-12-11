# Guía de estudio: los controladores

Esta guía explica los controladores de `app/Http/Controllers/`: qué hace cada uno, cómo se conecta con las rutas, los modelos y las vistas, y qué conviene saber para explicarlos en la oral. Incluye también una auditoría con los problemas que encontramos, separando lo que la cátedra acepta de lo que es deuda real.

## 1. Qué es un controlador

Un controlador recibe la petición HTTP, decide qué hacer y devuelve una respuesta. No dibuja HTML ni define la forma de la base: eso lo hacen las vistas y las migraciones.

El recorrido de una petición en RestoCode es siempre el mismo:

```
navegador → routes/web.php → middleware → controlador → modelo (Eloquent) → vista Blade
                                                    ↘ redirect() con feedback
```

- La **ruta** asocia una dirección y un verbo (GET o POST) con un método del controlador.
- El **middleware** corre antes del método. `auth` verifica la sesión y `administrator` verifica el rol.
- El **controlador** valida, lee o escribe con los modelos y elige la respuesta.
- El **modelo** habla con la tabla. Es Eloquent.
- La **vista** recibe los datos y los muestra con `{{ }}`.


## 2. Convenciones comunes

Estas reglas se repiten en todos los controladores. Explicarlas una vez y reconocerlas en cada archivo ahorra tiempo en la oral.

**GET muestra, POST procesa.** Laravel permite PUT y DELETE, pero el parcial los prohíbe. Por eso un formulario de edición tiene dos rutas: `GET .../editar` muestra el formulario y `POST .../editar` guarda. Para borrar, `GET .../eliminar` muestra la confirmación y `POST .../eliminar` borra.

**Validación inline.** Cada método llama a `$request->validate()` con las reglas en el primer argumento y los mensajes en español en el segundo. 

```php
// AuthController::processForm()
$credentials = $request->validate([
    'email' => 'required|email',
    'password' => 'required',
], [
    'email.required' => 'El email es obligatorio.',
    'email.email' => 'El email no tiene un formato válido.',
    'password.required' => 'La contraseña es obligatoria.',
]);
```

**Solo se guarda lo validado.** El valor que devuelve `validate()` es el único que va a `create()` o `update()`. No se usa `$request->all()` ni `$_POST`.

**Feedback en sesión.** Después de una acción, el controlador redirige y deja un mensaje con `->with('feedback.message', ...)`. Si es un error, agrega `->with('feedback.type', 'danger')`. El layout lo muestra una sola vez.

```php
// AdminPostsController::destroy()
return redirect()
    ->route('admin.posts.index')
    ->with('feedback.message', 'La entrada ' . $post->title . ' se eliminó con éxito.');
```

**`findOrFail` para ids.** Si el id no existe, Laravel responde 404 sin que el código lo maneje a mano.

**Rutas con nombre.** Todos los enlaces usan `route('nombre')`. Así, si cambia la dirección, no hay que buscar enlaces escritos a mano.

**PHPDoc en clases y métodos públicos.** El parcial lo evalúa. Los comentarios de cursada del docente no se copian.

## 3. Controladores, de lo simple a lo complejo

### 3.1 `HomeController`

Muestra la portada: los servicios y las tres entradas más recientes del blog.

```php
// HomeController::index()
$services = Service::all();
$posts = Post::orderBy('published_at', 'desc')->limit(3)->get();

return view('home', [
    'services' => $services,
    'posts' => $posts,
]);
```

- Es el único lugar del sitio público que ordena y limita. El resto usa `all()`, `find` o `findOrFail`.
- Los servicios inactivos no se separan acá: la vista filtra con `@if ($service->is_active)`.

**Laravel que enseña:** `orderBy` y `limit` sobre Eloquent; separar el filtro de la vista.

### 3.2 `ServicesController`

Listado y detalle de servicios, sin autenticación.

| Método | Ruta | Hace |
|---|---|---|
| `index()` | `GET /servicios` (`services.index`) | `Service::all()` a la vista |
| `show(int $id)` | `GET /servicios/{id}` (`services.show`) | `Service::findOrFail($id)` a la vista |

```php
// ServicesController::show()
$service = Service::findOrFail($id);

return view('services.show', [
    'service' => $service,
]);
```

La ruta tiene `->whereNumber('id')`: `/servicios/abc` no coincide con la ruta y responde 404.

**Laravel que enseña:** parámetros de ruta tipados (`int $id`), `whereNumber`, `findOrFail`.

### 3.3 `PostsController`

Es el blog público. Tiene la misma forma que `ServicesController`.

| Método | Ruta | Hace |
|---|---|---|
| `index()` | `GET /blog` (`blog.index`) | `Post::all()` a la vista |
| `show(int $id)` | `GET /blog/{id}` (`blog.show`) | `Post::findOrFail($id)` a la vista |

El listado del blog no ordena: `Post::all()` devuelve las entradas en el orden en que están en la tabla. El orden por fecha solo aparece en la home.

**Para la oral:** la diferencia entre `PostsController` (público) y `AdminPostsController` (panel). Mismo modelo, dos controladores, porque el parcial pide un controlador por responsabilidad: el sitio no muestra el ABM y el panel no muestra el sitio.

### 3.4 `AuthController`

Maneja el inicio de sesión del panel, el cierre de sesión y el registro de usuarios comunes.

| Método | Ruta | Nombre | Hace |
|---|---|---|---|
| `showForm()` | `GET /admin/login` | `auth.login.form` | Muestra el login |
| `processForm(Request)` | `POST /admin/login` | `auth.login.process` | Valida, `Auth::attempt`, regenera la sesión |
| `processLogout(Request)` | `POST /admin/logout` | `auth.logout.process` | `Auth::logout()`, invalida la sesión, regenera el token |
| `showRegisterForm()` | `GET /registro` | `auth.register.form` | Muestra el registro |
| `processRegister(Request)` | `POST /registro` | `auth.register.process` | Valida, crea el usuario, inicia sesión |

El login, correctamente:

```php
// AuthController::processForm()
if (! Auth::attempt($credentials)) {
    return redirect()
        ->route('auth.login.form')
        ->with('feedback.message', 'Las credenciales utilizadas no coinciden con nuestros registros.')
        ->with('feedback.type', 'danger')
        ->withInput();
}

$request->session()->regenerate();
```

Puntos a remarcar:

- Las credenciales incorrectas **no** son un error de validación. Vuelven al login con un mensaje y con `withInput()` para que el email quede escrito.
- `regenerate()` cambia el id de sesión al entrar. Evita la fijación de sesión.
- El logout hace tres cosas: `Auth::logout()`, `invalidate()` (borra los datos de la sesión) y `regenerateToken()` (cambia el token CSRF).

```php
// AuthController::processRegister()
$data['password'] = Hash::make($password);
$data['role'] = 'usuario';

User::create($data);
```

- `role` se pone en el servidor. Nunca viene del formulario, así nadie puede registrarse como administrador mandando un campo extra.
- Después de crear el usuario, el controlador llama a `Auth::attempt` con la contraseña en texto plano que quedó en una variable. Si ese intento fallara, vuelve al registro con error.

**Laravel que enseña:** `Auth::attempt`, `session()->regenerate()`, `invalidate()`, `regenerateToken()`, `Hash::make`, la regla `unique` de Laravel.

**Para la oral:**
- ¿Por qué `regenerate()`? Para que el id de sesión que tenía el visitante antes del login deje de servir.
- ¿Por qué el logout es POST? Porque cambia el estado. Un GET se puede disparar desde un enlace o una imagen ajena (CSRF).
- ¿Cómo se evita que alguien se registre como admin? `role` se asigna en el controlador, no se toma del request.

### 3.5 `ProfileController`

Cada usuario ve y edita su propio nombre, email y contraseña. No recibe ningún `id` en la dirección: trabaja siempre sobre `Auth::user()`.

```php
// ProfileController::update()
$user = Auth::user();

$data = $request->validate([
    'name' => 'required',
    'email' => 'required|email|unique:users,email,'.$user->id,
    'password' => 'required',
], [ /* mensajes en español */ ]);

$data['password'] = Hash::make($data['password']);

$user->update($data);
```

- `unique:users,email,{id}` ignora el email del propio usuario. Sin esa parte, guardar sin cambiar el email daría "Ese email ya está registrado".
- La contraseña es obligatoria en cada guardado. 
- `update()` escribe solo los campos de `$fillable` de `User`. `role` no está en `$data`, así que no cambia.

**Laravel que enseña:** `Auth::user()`, reglas `unique` con excepción, `update()` con `$fillable`.

### 3.6 `AdminUsersController`

Solo para el administrador. Muestra la tabla de usuarios y el detalle con sus contrataciones.

| Método | Ruta | Hace |
|---|---|---|
| `index()` | `GET /admin/usuarios` (`admin.users.index`) | `User::all()` a la vista |
| `show(int $id)` | `GET /admin/usuarios/{id}` (`admin.users.show`) | `User::findOrFail($id)` a la vista |

La vista de detalle recorre `$user->services` y muestra la fecha de cada contratación desde `$service->pivot->created_at`. El controlador no arma esa información: la relación lo hace.

### 3.7 `AdminPostsController`

El ABM completo de entradas del blog. Es el controlador más largo y el que mejor muestra el ciclo CRUD y la subida de archivos.

| Método | Ruta | Hace |
|---|---|---|
| `index()` | `GET /admin/posts` | Tabla con acciones |
| `create()` | `GET /admin/posts/crear` | Formulario vacío |
| `store(Request)` | `POST /admin/posts/crear` | Valida, guarda, redirige |
| `edit(int $id)` | `GET /admin/posts/{id}/editar` | Formulario con datos |
| `update(int $id, Request)` | `POST /admin/posts/{id}/editar` | Valida, actualiza, redirige |
| `delete(int $id)` | `GET /admin/posts/{id}/eliminar` | Pantalla de confirmación |
| `destroy(int $id)` | `POST /admin/posts/{id}/eliminar` | Borra la fila y el archivo |

Todas llevan `->middleware('auth')->middleware('administrator')`, una por una.

**Creación con imagen:**

```php
// AdminPostsController::store()
$data['published_at'] = now()->toDateString();

if ($request->hasFile('image')) {
    $data['image'] = $request->file('image')->store('posts', 'public');
}

$post = Post::create($data);
```

- `published_at` no está en el formulario: lo pone el servidor.
- `store('posts', 'public')` guarda el archivo en `storage/app/public/posts/` y devuelve la ruta relativa. Esa ruta es lo que se guarda en la columna `image`.

**Reemplazo de imagen al editar:**

```php
// AdminPostsController::update()
$post = Post::findOrFail($id);
$oldImage = $post->image;

if ($request->hasFile('image')) {
    $data['image'] = $request->file('image')->store('posts', 'public');
}

$post->update($data);

if (
    $request->hasFile('image') &&
    $oldImage != null &&
    Storage::disk('public')->exists($oldImage)
) {
    Storage::disk('public')->delete($oldImage);
}
```

El orden importa: primero se guarda la nueva imagen y se actualiza la fila; después, solo si todo salió bien, se borra la vieja. Si la vieja no existe en disco, no se rompe.

**Borrado:**

```php
// AdminPostsController::destroy()
$post = Post::findOrFail($id);
$post->delete();

if (
    $post->image != null &&
    Storage::disk('public')->exists($post->image)
) {
    Storage::disk('public')->delete($post->image);
}
```

**Laravel que enseña:** `hasFile`, `file()->store()`, `Storage::disk('public')`, `exists`, `delete`, `now()`, `findOrFail`.

### 3.8 `AdminDashboardController`

Un solo método, `index()`, que calcula dos estadísticas de las suscripciones: el plan con más contrataciones y el mes con mayor facturación.

```php
// AdminDashboardController::index()
$services = Service::withCount('users')
    ->orderBy('users_count', 'desc')
    ->get();

$topService = $services->first();
```

`withCount('users')` agrega una columna `users_count` a cada servicio con la cantidad de filas de la pivot. Después se ordena. Es una consulta.

La facturación se calcula en PHP, recorriendo las contrataciones:

```php
foreach (Service::with('users')->get() as $service) {
    foreach ($service->users as $user) {
        $month = Carbon::parse($user->pivot->created_at)->format('Y-m');

        $billingByMonth[$month] = ($billingByMonth[$month] ?? 0) + $service->price;
    }
}
```

`$service->price` devuelve pesos porque el accessor de `Service` divide entre 100. Por eso la suma del dashboard está en pesos y no en centavos.

**Laravel que enseña:** `withCount`, colecciones, `with` (eager loading), `Carbon`, datos de la pivot con `$user->pivot`.

### 3.9 `SubscriptionsController`

Es el controlador más complejo del proyecto. Maneja la contratación de planes con Mercado Pago, la confirmación al volver del pago y la cancelación. La explicación completa del flujo de pago está en [`PAGO.md`](PAGO.md) y de la pivot en [`SUSCRIPCION.md`](SUSCRIPCION.md). Acá va el resumen de los métodos.

| Método | Ruta | Hace |
|---|---|---|
| `show()` | `GET /suscripcion` | Lista las contrataciones del usuario y los planes activos |
| `process(Request)` | `POST /suscripcion` | Valida el plan, arma la orden en Mercado Pago, guarda el plan en sesión |
| `success(Request)` | `GET /suscripcion/exito` | Confirma el pago y hace `attach()` a la pivot |
| `delete(int $id)` | `GET /suscripcion/cancelar/{id}` | Pantalla de confirmación de **una** contratación |
| `destroy(int $id)` | `POST /suscripcion/cancelar/{id}` | Borra **esa** fila de la pivot |

**Control de rol en cada método.** El administrador pasa el middleware `auth`, pero no puede contratar. Cada método empieza así:

```php
// SubscriptionsController::show()
if ($redirect = $this->redirectIfAdministrator()) {
    return $redirect;
}
```

El método privado `redirectIfAdministrator()` devuelve `null` si el usuario es común, o una redirección si es administrador. Está factorizado para no repetir el mismo bloque cinco veces.

**El monto sale de la base.** El formulario manda solo el `service_id`. El precio, el título y el email se leen del servidor:

```php
// SubscriptionsController::process()
$service = Service::findOrFail($data['service_id']);

if (! $service->is_active) {
    return redirect()
        ->route('subscriptions.show')
        ->with('feedback.message', 'Ese plan no está disponible.')
        ->with('feedback.type', 'danger');
}
```

Aunque la vista no muestre un plan inactivo, alguien puede armar el POST a mano. Por eso la comprobación va en el controlador.

**La sesión guarda el plan elegido:**

```php
session(['subscription.service_id' => $service->id]);
```

**La confirmación crea la fila:**

```php
// SubscriptionsController::success()
$serviceId = session('subscription.service_id');

if (! $serviceId || $request->query() === []) {
    // redirige con error
}

$service = Service::find($serviceId);
// ...
$user = Auth::user();
$user->services()->attach($service->id);
session()->forget('subscription.service_id');
```

`attach()` agrega una fila nueva a la pivot. No borra las anteriores: el mismo usuario puede contratar el mismo plan varias veces. `session()->forget()` evita que recargar la página contrate otra vez.

**Cancelar apunta a una fila, no a un servicio:**

```php
// SubscriptionsController::destroy()
DB::table('users_have_services')
    ->where('id', $id)
    ->where('user_fk', Auth::id())
    ->delete();
```

Usa el `id` de la pivot, no el del servicio. Si usara `detach($serviceId)`, borraría todas las contrataciones de ese plan. El `where('user_fk', Auth::id())` es una segunda barrera: aunque se pase el id de otra persona, no borra nada.

**Laravel que enseña:** `attach`, `wherePivot`, `session()`, `DB::table` para una sola fila, `curl_*` para llamar a una API externa, `exists` en la validación.

**Para la oral:**
- ¿Por qué `attach` y no `sync`? `sync` reemplaza todas las filas; acá queremos sumar una contratación nueva.
- ¿Por qué el plan sale de la sesión y no de la URL? Porque la URL de vuelta la puede escribir cualquiera. Ver hallazgo A-1.
- ¿Por qué hay dos `where` en `destroy`? Para que la cancelación solo afecte filas del usuario logueado.

### 3.10 `MercadoPagoTestController`

Es la prueba de la clase. No forma parte del flujo real de contratación: el flujo real está en `SubscriptionsController`. Se conserva porque la consigna lo pide para demostrar que la integración funciona.

| Método | Ruta | Hace |
|---|---|---|
| `show()` | `GET /mp/test` (`mp.test.show`) | Crea una orden fija con los servicios 1 y 3 |
| `success(Request)` | `GET /mp/test/success` | Muestra la query de la vuelta (con `dd()`) |
| `receiveNotification(Request)` | `POST /mp/test/receive-notification` | Verifica la firma del aviso y la registra en el log |

El aviso es el único método que no pide sesión ni token CSRF, porque Mercado Pago no los manda. Por eso la ruta lleva `->withoutMiddleware(PreventRequestForgery::class)`. Su seguridad no viene de la sesión sino de la firma:

```php
// MercadoPagoTestController::receiveNotification()
$manifest = "id:$dataId;request-id:$requestId;ts:$signatureTS;";
$calculatedHash = hash_hmac('sha256', $manifest, $webhookKey);

if (!hash_equals($calculatedHash, $verificationHash)) {
    throw new \Exception('La validación de la notificación falló.');
}
```

`hash_equals` compara en tiempo constante, lo que evita adivinar la firma midiendo cuánto tarda la comparación.

Esta clase usa `dd()` y `echo`. Eso no se copia al flujo real, como dice [`PAGO.md`](PAGO.md).

**Laravel y PHP que enseña:** `withoutMiddleware`, `hash_hmac`, `hash_equals`, `Log::info`, `config()` con `.env`.

**Para la oral:** ¿por qué el aviso no lleva `auth`? Porque lo llama un servidor externo. Su autenticidad se prueba con la firma, no con la sesión.

