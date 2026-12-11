# Controladores

Esta guía explica los controladores de `app/Http/Controllers/`: qué hace cada uno, qué rutas lo llaman, qué modelos usa y por qué está escrito de esa manera.

Las relaciones, migraciones, seeders y middleware están en [MODELOS_Y_MIDDLEWARE.md](MODELOS_Y_MIDDLEWARE.md). Las vistas están en [VISTAS.md](VISTAS.md). La correspondencia entre cada punto de la consigna y el código está en [CONSIGNA_Y_CODIGO.md](CONSIGNA_Y_CODIGO.md).

## 1. Qué es un controlador

Un controlador recibe una petición HTTP, decide qué hacer y devuelve una respuesta. No arma HTML ni define la estructura de la base de datos: eso lo hacen las vistas y las migraciones. Separar esas tareas es el principio de responsabilidad única, que la consigna evalúa.

Toda petición pasa por el mismo recorrido:

```
navegador → routes/web.php → middleware → controlador → modelo (Eloquent) → base de datos
                                                    ↘ vista Blade o redirect()
```

- La **ruta** asocia una dirección y un verbo (GET o POST) con un método del controlador.
- El **middleware** corre antes del método. `auth` verifica que haya sesión; `administrator` verifica que el rol sea administrador.
- El **controlador** valida los datos, lee o escribe con los modelos y elige la respuesta.
- El **modelo** representa una tabla y se comunica con ella mediante Eloquent.
- La **vista** recibe los datos y los muestra.

Todos los controladores extienden `App\Http\Controllers\Controller`, la clase base que trae Laravel.

## 2. Convenciones comunes

**GET muestra y POST procesa.** Los formularios se muestran con GET y se envían con POST. Laravel permite los verbos PUT y DELETE, pero el proyecto no los usa. Por eso un ABM tiene dos rutas por acción: `GET /admin/posts/{id}/eliminar` muestra la confirmación y `POST /admin/posts/{id}/eliminar` borra la fila.

Hay una excepción: `GET /suscripcion/exito`. Mercado Pago devuelve al usuario con un enlace GET, así que esa ruta escribe en la base. Se explica en la sección 3.9.

**Validación dentro del método.** Cada método llama a `$request->validate()`. El primer argumento son las reglas y el segundo, los mensajes en español:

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

Si una regla falla, Laravel vuelve atrás con los errores y con los datos escritos. No hace falta un `if` para eso.

La consigna prohíbe la validación del navegador (`required`, `min`, `max` en el HTML). Por eso los formularios llevan `novalidate` y toda la validación ocurre en el servidor.

**Solo se guarda lo validado.** Lo que devuelve `validate()` es lo único que se pasa a `create()` o `update()`. No se usa `$request->all()` ni `$_POST`. Así, un campo extra enviado a mano no llega a la base.

**Feedback después de cada acción.** El controlador redirige y deja un mensaje en la sesión con `->with('feedback.message', ...)`. Si es un error, agrega `->with('feedback.type', 'danger')`. El layout muestra el mensaje una sola vez.

```php
// AdminPostsController::destroy()
return redirect()
    ->route('admin.posts.index')
    ->with('feedback.message', 'La entrada ' . $post->title . ' se eliminó con éxito.');
```

**Búsqueda por id.** `findOrFail($id)` busca la fila. Si no existe, Laravel responde 404 sin que el código tenga que controlarlo.

**Rutas con nombre.** Los enlaces y las redirecciones usan `route('nombre')`. Si cambia una dirección, no hace falta buscar enlaces escritos a mano.

**Documentación.** Cada clase y cada método público tiene PHPDoc.

## 3. Controladores

### 3.1 HomeController

Arma la portada: todos los servicios y las tres entradas más recientes del blog.

```php
// HomeController::index()
$services = Service::all();
$posts = Post::orderBy('published_at', 'desc')->limit(3)->get();

return view('home', [
    'services' => $services,
    'posts' => $posts,
]);
```

Es el único lugar del sitio público que ordena y limita resultados. Los servicios inactivos no se filtran acá: la vista los omite con `@if ($service->is_active)`.

Ruta: `GET /` → `home`.

### 3.2 ServicesController

Muestra el catálogo de servicios y el detalle de cada uno. No requiere sesión.

| Método | Ruta | Nombre | Hace |
|---|---|---|---|
| `index()` | `GET /servicios` | `services.index` | Pasa `Service::all()` a la vista |
| `show(int $id)` | `GET /servicios/{id}` | `services.show` | Busca con `findOrFail` y pasa el servicio |

```php
// ServicesController::show()
$service = Service::findOrFail($id);

return view('services.show', [
    'service' => $service,
]);
```

La ruta tiene `->whereNumber('id')`: `/servicios/abc` no coincide con la ruta y responde 404.

El botón "Contratar" de la página de detalle lleva a `subscriptions.show`. Ese botón no contrata nada: solo abre la pantalla de suscripción, que exige sesión.

### 3.3 PostsController

Es el blog público. Tiene la misma forma que `ServicesController`.

| Método | Ruta | Nombre | Hace |
|---|---|---|---|
| `index()` | `GET /blog` | `blog.index` | Pasa `Post::all()` a la vista |
| `show(int $id)` | `GET /blog/{id}` | `blog.show` | Busca con `findOrFail` y pasa la entrada |

El listado del blog no ordena: devuelve las entradas en el orden de la tabla. El orden por fecha aparece solo en la home.

Hay dos controladores para el mismo modelo `Post`: `PostsController` para el sitio público y `AdminPostsController` para el panel. Así cada uno tiene una sola responsabilidad. El sitio no muestra el ABM y el panel no muestra el sitio.

### 3.4 AdminPostsController

ABM completo de las entradas del blog. Es el controlador que mejor muestra el ciclo CRUD y la subida de archivos.

| Método | Ruta | Nombre | Hace |
|---|---|---|---|
| `index()` | `GET /admin/posts` | `admin.posts.index` | Lista las entradas con sus acciones |
| `create()` | `GET /admin/posts/crear` | `admin.posts.create` | Muestra el formulario vacío |
| `store(Request)` | `POST /admin/posts/crear` | `admin.posts.store` | Valida, guarda la imagen y crea la entrada |
| `edit(int $id)` | `GET /admin/posts/{id}/editar` | `admin.posts.edit` | Muestra el formulario con los datos actuales |
| `update(int $id, Request)` | `POST /admin/posts/{id}/editar` | `admin.posts.update` | Valida, reemplaza la imagen si llega una nueva y actualiza |
| `delete(int $id)` | `GET /admin/posts/{id}/eliminar` | `admin.posts.delete` | Muestra la confirmación |
| `destroy(int $id)` | `POST /admin/posts/{id}/eliminar` | `admin.posts.destroy` | Borra la fila y el archivo de imagen |

Todas las rutas llevan `->middleware('auth')->middleware('administrator')`. Ese control está explicado en [MODELOS_Y_MIDDLEWARE.md](MODELOS_Y_MIDDLEWARE.md).

**Alta.** Las reglas de `store()` y de `update()` son las mismas: el título tiene entre 2 y 100 caracteres, el resumen hasta 255, el contenido es obligatorio y la descripción de la imagen es opcional, hasta 255 caracteres.

```php
// AdminPostsController::store()
$data['published_at'] = now()->toDateString();

if ($request->hasFile('image')) {
    $data['image'] = $request->file('image')->store('posts', 'public');
}

$post = Post::create($data);
```

- `published_at` no está en el formulario. El servidor pone la fecha de hoy.
- `hasFile('image')` comprueba si llegó un archivo. La imagen es opcional.
- `store('posts', 'public')` guarda el archivo en `storage/app/public/posts/` con un nombre generado por Laravel y devuelve la ruta relativa. Esa ruta es lo que se guarda en la columna `image`.

**Edición con reemplazo de imagen.**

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

El orden importa. Primero se guarda la imagen nueva y se actualiza la fila; después se borra la vieja. Así, si algo falla antes, la entrada no queda apuntando a un archivo que ya no existe. Si no llega una imagen nueva, `$data` no tiene la clave `image` y `update()` deja la imagen anterior.

**Baja.** `delete()` solo muestra la pantalla de confirmación. El borrado real está en `destroy()`:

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

Primero se borra la fila y después el archivo, por el mismo criterio que en la edición. El `exists()` evita un error si el archivo ya no está en disco.

**Por qué `Storage::disk('public')`.** El disco por defecto de Laravel 13 es `local`. Si no se indica `'public'`, `exists()` y `delete()` buscan el archivo en otro lugar. En las vistas, la imagen se muestra con `asset('storage/' . $post->image)` y no con `Storage::url()`: `Storage::url()` arma la dirección con `APP_URL`, y en local ese valor no coincide con el puerto de `php artisan serve`.

El enlace `public/storage` lo crea `php artisan storage:link` en la máquina local. No se incluye en la entrega.

### 3.5 AdminUsersController

Lista los usuarios y muestra el detalle de cada uno con los servicios que tiene contratados. Solo lo ve el administrador.

| Método | Ruta | Nombre | Hace |
|---|---|---|---|
| `index()` | `GET /admin/usuarios` | `admin.users.index` | Pasa `User::all()` a la vista |
| `show(int $id)` | `GET /admin/usuarios/{id}` | `admin.users.show` | Busca con `findOrFail` y pasa el usuario |

```php
// AdminUsersController::show()
$user = User::findOrFail($id);

return view('admin.users.show', [
    'user' => $user,
]);
```

El controlador no arma la lista de contrataciones. La vista recorre `$user->services`, y la relación `services()` del modelo `User` trae cada plan junto con la fecha de su contratación.

Este controlador cubre los dos puntos de la consigna sobre usuarios: poder ver la lista y poder entrar al detalle de cada uno.

### 3.6 AdminDashboardController

Un solo método, `index()`, que calcula dos estadísticas de las suscripciones:

1. El plan con más suscriptores.
2. El mes con mayor facturación.

El cálculo usa Eloquent y colecciones de PHP, sin consultas SQL con `GROUP BY` ni `DATE_FORMAT`. Así el mismo código funciona en MySQL y en SQLite, y cada paso se puede explicar.

**Plan con más suscriptores.**

```php
// AdminDashboardController::index()
$services = Service::withCount('users')
    ->orderBy('users_count', 'desc')
    ->get();

$topService = $services->first();
```

`withCount('users')` agrega a cada servicio una columna `users_count` con la cantidad de filas de la pivot de ese servicio. Después se ordena de mayor a menor, y el primero es el plan más contratado.

Si el primero tiene `users_count` en 0, nadie contrató ningún plan. La vista controla esa condición para no mostrar un ganador sin suscriptores.

**Facturación por mes.** Acá no alcanza con contar: hay que sumar precios agrupados por mes.

```php
// AdminDashboardController::index()
foreach (Service::with('users')->get() as $service) {
    foreach ($service->users as $user) {
        $month = Carbon::parse($user->pivot->created_at)->format('Y-m');

        $billingByMonth[$month] = $billingByMonth[$month] + $service->price;
    }
}
```

- `with('users')` carga los servicios y sus contrataciones en dos consultas, en lugar de una consulta por servicio. Eso se llama *eager loading*.
- `$user->pivot` es la fila de la tabla pivot de esa contratación. Su `created_at` es la fecha en que se contrató.
- `Carbon::parse()` convierte esa fecha en un objeto y `format('Y-m')` la reduce a año y mes, por ejemplo `2026-12`. Esa clave agrupa las contrataciones del mismo mes.
- `$service->price` ya está en pesos, porque el accessor de `Service` divide entre 100.

Después, el código busca el mes con mayor total:

```php
// AdminDashboardController::index()
krsort($billingByMonth);

foreach ($billingByMonth as $month => $total) {
    if ($topMonth === null || $total > $topTotal) {
        $topMonth = $month;
        $topTotal = $total;
    }
}
```

`krsort` ordena las claves de más reciente a más antigua. Como la comparación usa `>` y no `>=`, si dos meses empatan gana el primero del recorrido, es decir, el más reciente. El resultado se guarda como `['month' => ..., 'total' => ...]`, o queda en `null` si no hay contrataciones.

El método pasa a la vista `topService`, `services`, `billingByMonth` y `topMonth`. Cómo se muestran está en [VISTAS.md](VISTAS.md).

Ruta: `GET /admin/dashboard` → `admin.dashboard`, con `auth` y `administrator`. Después de iniciar sesión, el login redirige acá.

### 3.7 AuthController

Maneja el registro de usuarios comunes, el inicio de sesión del panel y el cierre de sesión.

La consigna prohíbe usar la interfaz de autenticación de Laravel y sus controladores. Por eso el proyecto no usa `AuthenticatesUsers` ni los controladores de Breeze o Jetstream: este controlador está escrito desde cero. Sí usa las herramientas de bajo nivel del framework (`Auth::attempt`, `Auth::logout`, `Hash::make`).

| Método | Ruta | Nombre | Hace |
|---|---|---|---|
| `showForm()` | `GET /admin/login` | `auth.login.form` | Muestra el formulario de login |
| `processForm(Request)` | `POST /admin/login` | `auth.login.process` | Valida, intenta iniciar sesión y redirige al panel |
| `processLogout(Request)` | `POST /admin/logout` | `auth.logout.process` | Cierra la sesión |
| `showRegisterForm()` | `GET /registro` | `auth.register.form` | Muestra el formulario de registro |
| `processRegister(Request)` | `POST /registro` | `auth.register.process` | Valida, crea el usuario y lo deja con sesión iniciada |

**Login.**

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

- `Auth::attempt` busca el usuario por email, compara la contraseña con el hash guardado y, si coinciden, inicia la sesión.
- Las credenciales incorrectas no son un error de validación. El formato del email sí se valida antes, pero "no existe el usuario" y "contraseña incorrecta" se informan con el mismo mensaje. Así no se revela qué dato falló.
- `withInput()` vuelve a cargar el email en el formulario.
- `session()->regenerate()` cambia el id de la sesión al iniciarla. Así, el id que tenía el visitante antes del login deja de servir. Esto evita la fijación de sesión.

**Logout.**

```php
// AuthController::processLogout()
Auth::logout();

$request->session()->invalidate();
$request->session()->regenerateToken();
```

- `Auth::logout()` quita el usuario de la sesión.
- `invalidate()` borra todos los datos guardados en la sesión.
- `regenerateToken()` cambia el token CSRF, así un formulario viejo deja de funcionar.
- El logout es POST porque cambia el estado del sistema. Un GET podría dispararse desde un enlace o una imagen de otro sitio.

**Registro.**

```php
// AuthController::processRegister()
$data = $request->validate([
    'name' => 'required',
    'email' => 'required|email|unique:users,email',
    'password' => ['required', 'min:8', 'regex:/[^A-Za-z0-9\s]/'],
], [ /* mensajes en español */ ]);

$password = $data['password'];
$data['password'] = Hash::make($password);
$data['role'] = 'usuario';

User::create($data);
```

- La contraseña debe tener al menos 8 caracteres y al menos un carácter especial. La regla `regex` busca algún carácter que no sea letra, número ni espacio.
- `unique:users,email` impide dos cuentas con el mismo email.
- `Hash::make()` guarda la contraseña cifrada. La versión en texto plano queda solo en la variable `$password`, para el login posterior.
- `role` lo asigna el servidor con el valor `'usuario'`. Nunca viene del formulario, así nadie puede registrarse como administrador agregando un campo a mano.

Después de crear el usuario, el método llama a `Auth::attempt` con el email y la contraseña. Si el intento falla, vuelve al registro con un error. Si funciona, regenera la sesión y lleva a la home con un mensaje de bienvenida.

Puntos para la oral:
- ¿Por qué `regenerate()`? Para evitar la fijación de sesión.
- ¿Por qué el logout es POST? Porque cambia el estado de la sesión.
- ¿Cómo se evita que alguien se registre como administrador? El rol lo asigna el controlador, no el formulario.

### 3.8 ProfileController

Cada usuario ve y edita su propio nombre, email y contraseña. La ruta no lleva `id`: el controlador trabaja siempre sobre `Auth::user()`. Así nadie puede editar la cuenta de otra persona cambiando la dirección.

| Método | Ruta | Nombre | Hace |
|---|---|---|---|
| `show()` | `GET /perfil` | `profile.show` | Muestra el formulario con los datos del usuario |
| `update(Request)` | `POST /perfil` | `profile.update` | Valida y guarda los cambios |

Ambas rutas llevan `middleware('auth')`. Entran tanto el usuario común como el administrador.

```php
// ProfileController::show()
return view('profile.show', ['user' => Auth::user()]);
```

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

return redirect()
    ->route('profile.show')
    ->with('feedback.message', 'Perfil actualizado con éxito.');
```

- `unique:users,email,{id}` significa "único en la tabla `users`, salvo la fila con este id". Sin esa parte, guardar el mismo email que ya se tenía daría error.
- `$request->validate()` devuelve solo los campos de las reglas. Si el formulario mandara `role` o `id`, no llegarían a `$data`. Por eso nadie puede subirse a administrador desde el perfil.
- La contraseña se hashea con `Hash::make()`, igual que en el registro.
- `update()` escribe solo los campos de `$fillable` del modelo `User`.

**Decisiones del proyecto.** La contraseña es obligatoria en cada guardado: para cambiar solo el nombre también hay que volver a escribir la contraseña. Es una decisión del proyecto, no una regla de Laravel. El email nuevo no se verifica por mail: la tabla tiene `email_verified_at`, pero el proyecto no lo usa.

### 3.9 SubscriptionsController

Es el controlador más complejo. Maneja la lista de contrataciones, el pago con Mercado Pago, la confirmación al volver del pago y la cancelación.

| Método | Ruta | Nombre | Hace |
|---|---|---|---|
| `show()` | `GET /suscripcion` | `subscriptions.show` | Lista las contrataciones del usuario y los planes activos |
| `process(Request)` | `POST /suscripcion` | `subscriptions.process` | Valida el plan, crea la orden en Mercado Pago y guarda el plan en sesión |
| `success(Request)` | `GET /suscripcion/exito` | `subscriptions.success` | Vuelta del pago: crea la contratación con `attach()` |
| `delete(int $id)` | `GET /suscripcion/cancelar/{id}` | `subscriptions.delete` | Pide confirmación para cancelar una contratación |
| `destroy(int $id)` | `POST /suscripcion/cancelar/{id}` | `subscriptions.destroy` | Borra esa contratación de la pivot |

Las cinco rutas llevan `middleware('auth')`. Sin sesión, el visitante va a `/admin/login`.

**Control de rol.** El administrador pasa `auth`, pero no contrata planes. Cada método empieza con la misma comprobación:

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

Si el usuario es común, el método devuelve `null`, el `if` no entra y la petición sigue. Si es administrador, devuelve una redirección. La comprobación está en un método privado para no repetir el mismo bloque en cinco métodos.

**Lista.** `show()` pasa dos colecciones a la vista:

```php
// SubscriptionsController::show()
return view('subscriptions.show', [
    'contracts' => Auth::user()->services,
    'services' => Service::where('is_active', true)->get(),
]);
```

`Auth::user()->services` son las contrataciones del usuario logueado. Como no hay ids de usuario en la dirección, nadie puede ver las de otra persona cambiando la URL.

**Contratar: `process()`.** El formulario solo manda el `service_id`. El precio, el título y el email se leen del servidor.

```php
// SubscriptionsController::process()
$data = $request->validate([
    'service_id' => 'required|integer|exists:services,id',
], [ /* mensajes en español */ ]);

$service = Service::findOrFail($data['service_id']);

if (! $service->is_active) {
    return redirect()
        ->route('subscriptions.show')
        ->with('feedback.message', 'Ese plan no está disponible.')
        ->with('feedback.type', 'danger');
}
```

- `exists:services,id` comprueba que el id exista en la tabla.
- El control de `is_active` está en el controlador, no solo en la vista. Aunque la vista no muestre un plan inactivo, alguien puede armar el POST a mano.

Después se arma la orden con datos del servidor:

```php
// SubscriptionsController::process()
$price = (string) $service->price;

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

- El monto sale de la base: `$service->price` ya está en pesos gracias al accessor. El formulario no manda precio.
- La cantidad es siempre 1.
- `external_reference` es una referencia interna con la forma `user_{id}_service_{id}`. Mercado Pago no la devuelve al volver al sitio.
- `success_url` es la página a la que vuelve Mercado Pago si el pago sale bien.

El pedido se envía con cURL:

```php
// SubscriptionsController::process()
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
```

- El token viaja en el header `Authorization: Bearer`. El código lo lee con `config('mercadopago.access-token')`, que toma el valor `MERCADO_PAGO_ACCESS_TOKEN` del `.env`. El token nunca se escribe en el código.
- `X-Idempotency-Key` es un identificador único por pedido. Si la red repite la petición, Mercado Pago no crea dos órdenes.
- `CURLOPT_TIMEOUT => 20` corta la llamada si tarda más de 20 segundos.
- `CURLOPT_SSL_VERIFYPEER => false` desactiva la verificación del certificado SSL. Se usa porque en la computadora de desarrollo la verificación falla. **No es una práctica segura**: en producción debe quedar en `true`. Conviene decirlo tal cual en la oral.

Si la respuesta no trae `checkout_url`, el método vuelve con un error y no guarda nada:

```php
if (! $checkoutUrl) {
    return redirect()
        ->route('subscriptions.show')
        ->with('feedback.message', 'No se pudo iniciar el pago. Intentá de nuevo.')
        ->with('feedback.type', 'danger');
}
```

Si todo sale bien, el plan se guarda en la sesión y se muestra la pantalla de pago:

```php
session(['subscription.service_id' => $service->id]);

return view('subscriptions.pay', [
    'service' => $service,
    'checkout_url' => $checkoutUrl,
]);
```

Hasta este punto la base de datos no cambia. Si el usuario no paga, sus contrataciones siguen igual.

**Vuelta del pago: `success()`.** Mercado Pago devuelve al usuario a `/suscripcion/exito` con datos en la dirección.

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

if (! $service) {
    session()->forget('subscription.service_id');

    return redirect()
        ->route('subscriptions.show')
        ->with('feedback.message', 'No se pudo confirmar la suscripción.')
        ->with('feedback.type', 'danger');
}

$user = Auth::user();
$user->services()->attach($service->id);
session()->forget('subscription.service_id');

return redirect()
    ->route('subscriptions.show')
    ->with('feedback.message', 'Contrataste el plan '.$service->title.'.');
```

- El plan sale de la sesión, nunca de la dirección, porque la dirección la puede escribir cualquiera.
- `$request->query() === []` exige que haya algún dato en la dirección. Es una comprobación débil: quien arme la URL a mano con cualquier dato puede contratar el plan que haya quedado en la sesión. El proyecto no implementa el aviso (webhook) de Mercado Pago que confirmaría el pago de forma independiente; por eso la confirmación depende de la vuelta del navegador. Hay que decirlo con honestidad en la oral.
- `attach()` agrega una fila nueva a la pivot. No borra las anteriores: el mismo usuario puede contratar el mismo plan varias veces, y cada contratación queda con su propia fecha.
- `session()->forget()` borra el plan guardado. Así, recargar la página de éxito no crea una contratación repetida.

**Cancelar: `delete()` y `destroy()`.** Cancelar tiene dos pasos, igual que borrar una entrada del blog. El GET muestra la confirmación de **una** contratación, identificada por el `id` de la pivot:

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

`wherePivot('id', $id)` busca una contratación concreta del usuario logueado. Si no es suya o no existe, no hay nada que mostrar.

El POST la borra:

```php
// SubscriptionsController::destroy()
$service = Auth::user()->services()->wherePivot('id', $id)->first();

if (! $service) {
    return redirect()
        ->route('subscriptions.show')
        ->with('feedback.message', 'No tenés esa contratación para cancelar.')
        ->with('feedback.type', 'danger');
}

DB::table('users_have_services')
    ->where('id', $id)
    ->where('user_fk', Auth::id())
    ->delete();

return redirect()
    ->route('subscriptions.show')
    ->with('feedback.message', 'Cancelaste el plan '.$service->title.'.');
```

- Se borra por el `id` de la pivot, no por el `id` del servicio. Si se usara `detach($serviceId)`, se borrarían **todas** las contrataciones de ese plan.
- La segunda condición `where('user_fk', Auth::id())` es una barrera extra: aunque se pase el id de otra persona, no se borra nada.
- `$service` se guarda antes del delete para poder nombrar el plan en el mensaje.
- Cancelar no pasa por Mercado Pago y no devuelve dinero. El servicio sigue existiendo en la tabla `services`.
- Se usa `DB::table` porque es una sola operación de borrado sobre la pivot.

**Cambiar de plan.** La consigna pide poder "cancelar, cambiar, etc.". En este proyecto, cambiar de plan es contratar otro: se crea una contratación nueva con `attach()`, y la anterior se cancela por separado con su propio `id`.


