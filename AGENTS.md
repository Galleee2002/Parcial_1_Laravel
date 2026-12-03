# RestoCode — guía para agentes

Este repositorio es **RestoCode**: sitio Laravel de soluciones digitales para gastronomía (menú QR, landing, reservas) más un blog y un panel que administra entradas.

No asumas técnicas, tablas ni patrones que no estén en las fuentes de abajo. Copiá la sintaxis **activa** de `proyecto-docente` (no las alternativas comentadas) y cambiá el dominio (gastronomía, `services`, `posts`). Marcá las diferencias: no entregues un clon del docente.

## Leer primero

1. [`docs/SEGUNDO_PARCIAL.md`](docs/SEGUNDO_PARCIAL.md) — inventario del material docente vs consigna del 2do.
2. [`docs/PRIMER_PARCIAL.md`](docs/PRIMER_PARCIAL.md) — snapshot del 1er (no reescribirlo con clases nuevas).
3. [`docs/RULES.md`](docs/RULES.md) — cómo se escribe el código.
4. [`docs/ROADMAP.md`](docs/ROADMAP.md) — orden de features y qué está hecho.
5. [`docs/PRD.md`](docs/PRD.md) — dominio y páginas.
6. Consignas en `docs/`: [`PARCIAL_1.md`](docs/PARCIAL_1.md), [`PARCIAL_2.md`](docs/PARCIAL_2.md) y [`CONSIGNA_FINAL.md`](docs/CONSIGNA_FINAL.md).
7. [`proyecto-docente/`](proyecto-docente/) — Laravel del docente en disco (local, gitignoreado). Corte de octubre (`proyecto.rar`, 27-oct-2026): login, `cover`, middleware de edad y géneros. No se modifica ni se entrega.

## Fuente de verdad

1. **`proyecto-docente/`** (local, gitignoreada). Corte de octubre, extraído de `proyecto.rar`. No se modifica ni se entrega. Ahí están `AuthController`, `EnsureIsOver18YearsOld`, la migración de `cover`, `Movie::rating()` y `Movie::genres()`. El inventario está en [`docs/SEGUNDO_PARCIAL.md`](docs/SEGUNDO_PARCIAL.md). Copiá la técnica activa, no las alternativas comentadas.
2. **Consignas** en `docs/` (ahora manda la final: [`CONSIGNA_FINAL.md`](docs/CONSIGNA_FINAL.md)).
3. **RULES / ROADMAP / PRD**, actualizados cuando una clase nueva los contradiga.

Si el docente muestra algo que el parcial no pide, no se agrega. Si el parcial obliga a apartarse, la excepción se documenta en RULES y se justifica.

Equivalencia: lectura de `movies` → `services`; ABM de `movies` → `admin/posts`; login `/iniciar-sesion` → `/admin/login` (mismos nombres de ruta). PK `id`, no `movie_id`.

## Stack

- PHP `^8.3`, Laravel `^13`.
- MySQL. Nombre de base según consigna: `apellido_nombre` o `apellido1_apellido2`, **sin prefijos**. El `.env.example` todavía tiene `dw3_kuringhian_garcia`; eso no cumple.
- Tailwind 4 + Vite 8, cargados con `@vite` en los layouts.
- Front: **pnpm** (`pnpm-lock.yaml`). Íconos: Lucide en `resources/js/app.js`.
- No está instalado Laravel Boost, Breeze, Jetstream, Fortify ni Sanctum.

## Qué hay implementado (1er parcial)

Rutas en [`routes/web.php`](routes/web.php):

- Públicas: `home`, `services.index`, `services.show`, `blog.index`, `blog.show`, `auth.register.form` / `auth.register.process` (`/registro`).
- Auth propia: `auth.login.form` / `auth.login.process` (`/admin/login`), `auth.logout.process` (`POST /admin/logout`).
- ABM: `admin.posts.*` (listar, crear, editar, eliminar con GET de confirmación + POST), cada una con `->middleware('auth')` y `->middleware('administrator')`.
- Usuarios: `admin.users.index` (`/admin/usuarios`) y `admin.users.show` (`/admin/usuarios/{id}`), con `->middleware('auth')` y `->middleware('administrator')`. Sin alta, edición ni baja.
- Prueba de Mercado Pago (clase): `mp.test.show` (`/mp/test`) y `mp.test.success`, con `auth`; `mp.test.receiveNotification` no lleva `auth` y valida la firma. Ver [`docs/PAGO.md`](docs/PAGO.md).

Controllers: `HomeController`, `ServicesController`, `PostsController`, `AdminPostsController`, `AdminUsersController`, `AuthController` (`Auth::attempt`, `session()->regenerate()` al entrar).

Tablas: `users` (Laravel más columna `role`), `services` (6 campos de negocio; precio en centavos + accessor), `posts` (`title`, `summary`, `content`, `image` nullable, `published_at`).

Seeders: `UserSeeder` (`admin@restocode.com` / `restocode`, rol `administrador`; `usuario@restocode.com` / `restocode`, rol `usuario`), 5 servicios (el último inactivo), 3 posts. `php artisan migrate:fresh --seed`.

Layouts: `<x-layouts.main>` (sitio y login), `<x-layouts.admin>` (panel).

Las rutas `admin.posts.*` llevan `->middleware('auth')` y `->middleware('administrator')`. `bootstrap/app.php` redirige al invitado con `redirectGuestsTo` hacia `auth.login.form` (paso 20 / 22). El rol ya está (paso 24): columna `role` con `administrador` y `usuario`. El middleware `EnsureIsAdministrator` ya está (paso 26): alias `administrator`; si el rol no es `administrador`, vuelve a `home` con `feedback.type` `danger`.

No hay `datos.txt`.

## Qué hay en `proyecto-docente` y qué no se copia

En disco, `proyecto-docente` es el corte de octubre. Ahí están `AuthController`, `EnsureIsOver18YearsOld`, `belongsToMany` y la migración de `cover`. El inventario está en [`docs/SEGUNDO_PARCIAL.md`](docs/SEGUNDO_PARCIAL.md).

Ya copiado a RestoCode (paso 20): `redirectGuestsTo` + `middleware('auth')` en el ABM.

Ya copiado (paso 23): upload de `cover` pasado a `posts.image` (`hasFile` → `store('posts', 'public')` + `Storage::disk('public')->delete`).

No se copia, aunque la carpeta lo tenga:

- Verificación de edad ni `AgeVerificationController`. El paso 26 copia solo la estructura `handle` + alias.
- Mail / `MoviesReservationController` / `MovieReserved`.
- Bootstrap, `public/css`, PK `movie_id`, comentarios largos de cursada.
- `$request->input()` para guardar (en RestoCode `$data` sale de `validate()`).
- Vistas `movies/*` ni el dominio cine (`ratings`, `genres`).
- `with`, `orderBy`, `paginate`, salvo la excepción ya hecha de las 3 novedades de la home.
- `attach` / `sync` / `detach` en un controller. La pivot del paso 27 se carga solo en el seeder.

El registro ya está (paso 25): `showRegisterForm` y `processRegister` en el `AuthController`, rol `usuario`. El middleware de administrador ya está (paso 26). La contratación ya está (paso 27): pivot `users_have_services`, `User::services()`, `Service::users()` y una fila en `UserHasServiceSeeder`. El listado y el detalle de usuarios ya están (paso 28): `AdminUsersController` en `/admin/usuarios` y `/admin/usuarios/{id}`. El rol ya está (paso 24). No se implementa un paso hasta que se pida. Dos excepciones, porque no están en la carpeta ni en la cursada:

- Columna `role` (`string`) en `users`, con `administrador` y `usuario`. No una tabla de roles. Técnica: `Schema::table`, como la migración de `posts.image`.
- Una sola regla nueva en el `validate` del registro: `unique:users,email`. El índice `unique` de la migración de `users` no es esa regla.

## Qué no se usa

- Breeze, Jetstream, Fortify y los controllers de autenticación de Laravel. El login es nuestro `AuthController`.
- Form Requests. Validación: `$request->validate()` en el controller, mensajes en español.
- PUT / DELETE. GET muestra el form, POST lo procesa. Todo POST lleva `@csrf`.
- Atributos HTML de validación (`required`, `min`, `max`). Con `type="email"` el form lleva `novalidate`.
- `with` / `orderBy` / `paginate` en RestoCode hasta que el ROADMAP lo pida (excepción hecha: 3 novedades de la home).
- Carrito de compras.
- `{!! !!}` para datos de la base.

Nombres de ruta, `$fillable`, `route()`, PHPDoc, `feedback.message` / `feedback.type`: ver RULES.

## Segundo parcial

Los pasos 22, 23, 24, 25, 26, 27 y 28 están hechos. El paso 29 no se implementa salvo que el usuario pida ese paso en el turno. El orden que sigue es la entrega.

La final ([`docs/CONSIGNA_FINAL.md`](docs/CONSIGNA_FINAL.md)) está en la sección Final de [`docs/ROADMAP.md`](docs/ROADMAP.md). La prueba de Mercado Pago existe; el flujo de pago real, el modelo de negocio (suscripción o e-commerce), el perfil de usuario y el dashboard todavía no están definidos. No se implementan hasta que el usuario los defina.

Detalle en [`docs/ROADMAP.md`](docs/ROADMAP.md) y en [`docs/SEGUNDO_PARCIAL.md`](docs/SEGUNDO_PARCIAL.md).

## Entrega (zip de Classroom)

No incluir: `docs/`, `proyecto-docente/`, `docs-docente/`, `AGENTS.md`, `CLAUDE.md`, `node_modules`, `vendor`, `.env`, ni el link `public/storage`. Sí incluir `public/build/` después de `pnpm build` (está en `.gitignore`). `datos.txt` con carácter **2do parcial**.

### Limpieza total (solo cuando el usuario lo pida)

**No** borrar ni sacar del repo la documentación ni los recursos del docente de forma anticipada. Eso queda para el cierre final.

Únicamente cuando **yo** (el usuario de este chat) lo pida de forma explícita —p. ej. “borrá todos los documentos del parcial para una entrega limpia”— el agente debe:

1. Eliminar del disco todo rastro de material de cursada / agentes / consignas locales: `docs/`, `proyecto-docente/`, `docs-docente/` si todavía existe, `AGENTS.md`, `CLAUDE.md`, y cualquier otra carpeta o archivo equivalente que solo sirva de contexto de parcial (no el código de RestoCode).
2. Sacar esas entradas del `.gitignore` si ya no existen (o limpiar las que apuntaban a ese material).
3. Revisar el proyecto y quitar referencias sueltas a ese material (rutas, comentarios de entrega en reglas internas, etc.) **solo** si quedan huérfanas tras el borrado.

**No** tocar el historial de ramas ni reescribir git por esta limpieza: las ramas se dejan como están. No ejecutar esta limpieza “porque estamos cerca de entregar” ni por checklist del ROADMAP: hace falta el pedido explícito del usuario.

## Comandos

```sh
php artisan migrate:fresh --seed
pnpm dev
pnpm build
```

No commitees `.env`. No actualices git config. No hagas commit ni push a menos que el usuario lo pida.
