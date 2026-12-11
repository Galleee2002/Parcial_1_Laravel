# Vistas

Esta guía explica las vistas Blade del proyecto: cómo se organizan los layouts, cómo se arman los formularios, cómo se muestran los errores y el feedback, y qué muestra cada pantalla del sitio, del panel, del perfil y de la suscripción.

Los controladores que pasan los datos están en [CONTROLADORES.md](CONTROLADORES.md). La correspondencia con la consigna está en [CONSIGNA_Y_CODIGO.md](CONSIGNA_Y_CODIGO.md).

## 1. Blade

Blade es el motor de plantillas de Laravel. La consigna lo exige para renderizar las vistas. Una vista es un archivo `.blade.php` en `resources/views/`, que combina HTML con directivas.

**Imprimir datos.** Los datos de la base se imprimen con `{{ }}`. Blade escapa el contenido, es decir, convierte los caracteres especiales de HTML para que un texto como `<script>` se muestre como texto y no se ejecute. `{!! !!}` no escapa y no se usa en el proyecto para datos de la base.

**Directivas que se usan:**

| Directiva | Para qué |
|---|---|
| `@foreach` / `@endforeach` | Recorrer una colección |
| `@forelse` / `@empty` / `@endforelse` | Recorrer una colección y mostrar un texto si está vacía |
| `@if` / `@else` / `@unless` | Mostrar algo según una condición |
| `@auth` / `@else` / `@endauth` | Mostrar algo según haya sesión |
| `@error('campo')` / `@enderror` | Mostrar el error de un campo |
| `@csrf` | Incluir el token de seguridad en los formularios POST |
| `@class([...])` | Sumar clases según condiciones |
| `@json(...)` | Convertir un valor a JSON seguro para JavaScript |
| `@isset` | Mostrar algo solo si una variable existe |

**Componentes.** Los layouts se usan como componentes: `<x-layouts.main>` y `<x-layouts.admin>`. El título de cada página va en `<x-slot:title>`, y el contenido se inserta en el `{{ $slot }}` del layout.

## 2. Layouts

Un layout es el esqueleto común de varias páginas: cabecera, navegación, área principal y pie. Hay dos porque el sitio público y el panel tienen estructuras distintas.

### 2.1 Layout público: `components/layouts/main.blade.php`

Lo usan la home, los servicios, el blog, el login, el registro, el perfil y la suscripción.

Su estructura semántica es:

- `<header>` con la marca y la navegación principal dentro de `<nav>`.
- `<main>` con el contenido de la página.
- `<footer>` con la sección de contacto, la navegación del pie y el copyright.

**Navegación según el rol.** El menú cambia según quién esté logueado:

```blade
@auth
    @if (auth()->user()->role !== 'administrador')
        <li><a href="{{ route('subscriptions.show') }}">Suscripción</a></li>
    @endif
    <li><a href="{{ route('profile.show') }}">Perfil</a></li>
@endauth
```

- Sin sesión, aparece el ícono de inicio de sesión.
- Con sesión de usuario común, aparecen "Suscripción", "Perfil" y el menú del usuario con el botón de cerrar sesión.
- Con sesión de administrador, aparecen "Perfil" y un enlace directo al panel. El administrador no ve "Suscripción" porque no contrata planes.

El botón de cerrar sesión es un `<form method="post">` con `@csrf`, no un enlace. Cerrar sesión cambia el estado, así que se hace con POST.

**Feedback.** Antes del contenido, el layout muestra el mensaje guardado en la sesión:

```blade
@if (session()->has('feedback.message'))
    <div @class([
        'mb-6 rounded border px-4 py-3',
        'border-green-200 bg-green-50 text-green-800' => session('feedback.type', 'success') === 'success',
        'border-red-200 bg-red-50 text-red-800' => session('feedback.type', 'success') === 'danger',
    ])>{{ session('feedback.message') }}</div>
@endif
```

El controlador deja el mensaje con `feedback.message` y, si es un error, `feedback.type`. El layout elige el color según el tipo y usa éxito por defecto. Como el mensaje está en la sesión, se muestra una sola vez: al recargar la página ya no aparece.

El pie no se muestra en la pantalla de login (`@unless (request()->routeIs('auth.login.*'))`).

### 2.2 Layout del panel: `components/layouts/admin.blade.php`

Lo usan todas las pantallas de `/admin`.

- Una barra lateral (`<aside>`) con los enlaces a Dashboard, Entradas, Usuarios y "Ver sitio".
- El enlace de la sección actual lleva `aria-current="page"`, para que las tecnologías de apoyo sepan dónde está el usuario.
- El cierre de sesión es un formulario POST con `@csrf`, igual que en el layout público.
- El `<main>` muestra el mismo bloque de feedback.

Los íconos son elementos `<i data-lucide="...">` decorativos. Los que funcionan como enlace sin texto tienen `aria-label`, y los decorativos llevan `aria-hidden="true"`.

## 3. Formularios

Todos los formularios siguen el mismo patrón. Los de login, registro, perfil y ABM de entradas lo usan igual:

```blade
<form action="{{ route('profile.update') }}" method="post" novalidate>
    @csrf

    <input
        type="text"
        id="name"
        name="name"
        value="{{ old('name', $user->name) }}"
        @class([
            'border-transparent' => ! $errors->has('name'),
            'border-red-500 text-red-700' => $errors->has('name'),
        ])
        @error('name') aria-invalid="true" aria-errormessage="error-name" @enderror
    >
    @error('name')
        <p id="error-name">{{ $message }}</p>
    @enderror
</form>
```

Cada parte cumple una función:

- **`method="post"`**: el formulario envía con POST. Los formularios de consulta usan GET; los que cambian datos, POST.
- **`@csrf`**: incluye el token que Laravel exige en todo POST. Sin él, el envío responde con error 419.
- **`novalidate`**: apaga la validación del navegador. La consigna prohíbe la validación de HTML: toda la validación está en el servidor.
- **`old('name', $user->name)`**: si el envío falló, muestra lo que escribió la persona. Si no, muestra el valor guardado. En el registro y el login se usa `old('name')` sin valor por defecto.
- **`@class`**: suma el borde y el texto de error solo si el campo tiene un error.
- **`@error` con `aria-invalid` y `aria-errormessage`**: marca el campo como inválido y lo conecta con su mensaje mediante el `id`. Un lector de pantalla anuncia el error al entrar al campo.
- **El mensaje**: `{{ $message }}` contiene el texto de la regla, en español, que definió el controlador.

**Aviso general.** Arriba del formulario se muestra un aviso cuando hay errores (`@if ($errors->any())`). Así el usuario sabe que hay que revisar los campos aunque no vea el primero de inmediato.

**Contraseñas.** Los campos de contraseña nunca cargan un valor. En el perfil se usa `old()` sin valor por defecto: la contraseña guardada no se muestra ni hasheada ni en claro.

**Subida de imágenes.** El formulario de entradas lleva `enctype="multipart/form-data"`. Sin ese atributo, el navegador no envía el archivo.

## 4. Vistas del sitio público

**Home (`home.blade.php`).** Recibe `services` y `posts` del `HomeController`.

- Recorre los servicios con `@foreach`. Muestra solo los activos con `@if ($service->is_active)`. El filtro está en la vista para que el controlador no tenga que armar listas distintas.
- Recorre las tres entradas más recientes del blog.
- Los enlaces usan `route()`.

**Servicios (`services/index.blade.php` y `services/show.blade.php`).** El listado recorre `Service::all()` y el detalle muestra un servicio. La página de detalle tiene el botón "Contratar", que lleva a la pantalla de suscripción. Ese botón es un enlace GET: no contrata, solo abre la pantalla.

**Blog (`blog/index.blade.php` y `blog/show.blade.php`).** Muestran las entradas en el orden de la tabla y el detalle de una entrada.

**Login (`auth/login.blade.php`).** Tiene un formulario POST a `auth.login.process` con email y contraseña. Si las credenciales no coinciden, vuelve con el email escrito y un mensaje general.

**Registro (`auth/register.blade.php`).** Tiene nombre, email y contraseña. Las reglas de la contraseña (8 caracteres y un carácter especial) las valida el controlador, y el mensaje de error aparece debajo del campo.

## 5. Vistas del panel

**Dashboard (`admin/dashboard.blade.php`).** Recibe `topService`, `services`, `billingByMonth` y `topMonth` del `AdminDashboardController`.

- Dos tarjetas (`<article>`) arriba. Cada una tiene un `<h2>` y una lista de descripción (`<dl>`) con los datos:
  - **Plan con más suscriptores**: nombre del plan y cantidad de suscriptores. La tarjeta se muestra solo si `$topService && $topService->users_count > 0`. Sin ese control, un plan sin contrataciones aparecería como ganador con cero.
  - **Mes con mayor facturación**: el mes (`$topMonth['month']`) y el total (`$topMonth['total']`).
  - Si no hay datos, cada tarjeta dice "Sin contrataciones.".
- Debajo, dos tablas con el detalle:
  - **Suscriptores por plan**: recorre `$services` con `@foreach`.
  - **Facturación por mes**: recorre `$billingByMonth` y aparece solo si hay meses (`count($billingByMonth) > 0`).
- Las tablas usan `<th scope="col">` en cada encabezado. Así, un lector de pantalla sabe a qué columna pertenece cada celda.

**Entradas (`admin/posts/index`, `create`, `edit`, `delete`).**

- **Listado**: recorre `$posts` con `@foreach` y muestra cada entrada con sus acciones de editar y eliminar.
- **Alta y edición**: usan el patrón de formulario de la sección 3, con los campos título, resumen, contenido, imagen y descripción de la imagen.
- **Imagen actual en edición**: se muestra con `asset('storage/' . $post->image)`. El texto alternativo (`alt`) es `$post->image_description`, así la imagen queda descrita para quien no la ve.
- **Confirmación de borrado (`delete`)**: muestra los datos de la entrada y un formulario POST a `admin.posts.destroy`. Borrar no sucede al abrir la pantalla, sino al enviar el formulario.

**Usuarios (`admin/users/index.blade.php` y `show.blade.php`).**

- **Listado**: recorre `$users` con `@foreach` y muestra cada usuario con un enlace a su detalle.
- **Detalle**: recorre `$user->services` con `@forelse`. Por cada plan muestra el título, el precio y la fecha de contratación:

```blade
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

- `@forelse` cumple dos funciones: recorre la colección y, si está vacía, muestra el texto de `@empty`.
- `$service->pivot->created_at` es la fecha de la contratación, que llega desde la tabla pivot gracias a `withTimestamps()`.
- El elemento `<time>` lleva el atributo `datetime`, que da la fecha en un formato legible por máquinas.

## 6. Vistas del perfil

**Perfil (`profile/show.blade.php`).** Usa `<x-layouts.main>` y tiene un solo formulario con nombre, email y nueva contraseña.

- Los campos de nombre y email traen los datos actuales: `old('name', $user->name)` y `old('email', $user->email)`.
- El campo de contraseña está vacío siempre.
- Al guardar, la contraseña es obligatoria. El texto de la página lo aclara: "Para guardar, volvé a escribir la contraseña".
- Si hay errores, el aviso general aparece arriba y cada campo muestra su mensaje.
- Después de guardar, el controlador redirige a esta misma página con el mensaje de éxito del layout.

## 7. Vistas de la suscripción

**Suscripción (`subscriptions/show.blade.php`).** Recibe `contracts` y `services` del `SubscriptionsController`.

Muestra tres partes:

1. **Errores.** Si hay errores de validación (por ejemplo, un plan que no existe), se listan con `@foreach ($errors->all() as $error)`.
2. **Mis contrataciones.** Recorre `$contracts` con `@forelse`. Por cada contratación muestra el título, el precio, la fecha (`$service->pivot->created_at`) y un enlace "Cancelar" a la confirmación:

```blade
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

El enlace de cancelar lleva el `id` de la fila de la pivot (`$service->pivot->id`), no el del servicio. Así cancela exactamente esa contratación.

3. **Planes disponibles.** Recorre `$services` con `@foreach`. Cada plan tiene un formulario POST con `@csrf` y un botón que envía el `service_id`:

```blade
@foreach ($services as $service)
    <form action="{{ route('subscriptions.process') }}" method="post">
        @csrf
        <button type="submit" name="service_id" value="{{ $service->id }}">Contratar</button>
    </form>
@endforeach
```

El botón envía solo el id del plan. El precio no viaja en el formulario, porque el servidor lo toma de la base. Cada plan tiene el botón aunque el usuario ya lo haya contratado, porque la consigna pide poder recontratar.

**Pago (`subscriptions/pay.blade.php`).** Se muestra después de que el servidor creó la orden en Mercado Pago.

- Una tabla con producto, precio, cantidad y subtotal. Los valores vienen del servicio que eligió el usuario. La cantidad es siempre 1.
- Un botón "Pagar con Mercado Pago". Ese botón no envía datos al servidor: un script de JavaScript intercepta el envío y redirige al link de pago que devolvió Mercado Pago:

```blade
<script>
    document.getElementById('form-mp').addEventListener('submit', function (ev) {
        ev.preventDefault();
        location.href = @json($checkout_url);
    });
</script>
```

`@json($checkout_url)` convierte la dirección en un texto seguro para JavaScript. Así el valor no puede romper el script.

**Cancelar (`subscriptions/delete.blade.php`).** Muestra el plan a cancelar, su precio y la fecha de contratación, y un formulario POST a `subscriptions.destroy` con el `id` de la pivot. También tiene un enlace "Volver" a la lista. Sin el envío del formulario no se borra nada.

Puntos para la oral:
- ¿Por qué el borrado tiene dos pantallas? Para que el GET no borre: un enlace o una imagen de otro sitio no puede cancelar una contratación.
- ¿Por qué el precio no viaja en el formulario de contratar? Porque el usuario podría modificarlo. El precio se lee de la base en el servidor.
