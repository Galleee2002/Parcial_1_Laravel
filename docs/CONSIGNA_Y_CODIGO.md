# Mapa de la consigna

Esta guía relaciona cada punto de [CONSIGNA_FINAL.md](CONSIGNA_FINAL.md) con el código que lo cumple y con la guía donde se explica. Sirve para responder al docente en la oral: se parte del requisito y se llega al archivo.

Las guías son:

- [CONTROLADORES.md](CONTROLADORES.md): controladores, rutas y flujos.
- [MODELOS_Y_MIDDLEWARE.md](MODELOS_Y_MIDDLEWARE.md): modelos, relaciones, migraciones, seeders y middleware.
- [VISTAS.md](VISTAS.md): Blade, layouts, formularios y pantallas.

## Sitio

| Requisito | Dónde está | Explicado en |
|---|---|---|
| Sitio dinámico con un servicio para contratar | Tabla `services`, `ServicesController`, `services/*.blade.php` | CONTROLADORES 3.2; MODELOS 3.2 |
| Sección de blog, novedades o noticias | Tabla `posts`, `PostsController`, `blog/*.blade.php` | CONTROLADORES 3.3 |
| Home que presenta el producto | `HomeController::index()`, `home.blade.php` | CONTROLADORES 3.1; VISTAS 4 |
| Registro y autenticación propios, sin controladores de Laravel | `AuthController` (login, logout y registro) | CONTROLADORES 3.7 |
| Perfil donde el usuario ve y edita sus datos | `ProfileController`, `profile/show.blade.php` | CONTROLADORES 3.8; VISTAS 6 |
| Pasarela de pago con el sandbox de Mercado Pago | `SubscriptionsController::process()` y `success()`, `subscriptions/pay.blade.php` | CONTROLADORES 3.9 |
| Sin carrito de compras | No aplica: el sitio vende suscripciones | CONTROLADORES 3.9 |
| Administrar la suscripción: cancelar, cambiar y ver desde cuándo | `delete()` y `destroy()` (cancelar), `process()` (contratar otro plan), columna `created_at` de la pivot | CONTROLADORES 3.9; VISTAS 7 |
| Suscripciones cargadas desde seeders | `UserHasServiceSeeder`, llamado desde `DatabaseSeeder` | MODELOS 5 |

## Admin

| Requisito | Dónde está | Explicado en |
|---|---|---|
| Autenticación de administrador para entrar | `auth` + middleware `administrator` en todas las rutas de `/admin` | MODELOS 6 |
| ABM de entradas del blog | `AdminPostsController` (7 métodos) y sus vistas | CONTROLADORES 3.4; VISTAS 5 |
| Ver usuarios | `AdminUsersController::index()`, `admin/users/index.blade.php` | CONTROLADORES 3.5; VISTAS 5 |
| Detalle de cada usuario con su servicio contratado | `AdminUsersController::show()`, `admin/users/show.blade.php` | CONTROLADORES 3.5; VISTAS 5 |
| Dashboard inicial con estadísticas | `AdminDashboardController::index()`, `admin/dashboard.blade.php` | CONTROLADORES 3.6; VISTAS 5 |

## Base de datos

| Requisito | Dónde está | Explicado en |
|---|---|---|
| Nombre de la base `apellido_nombre` (o `apellido1_apellido2` en grupo) | Variable `DB_DATABASE` del `.env`. Ver [RULES.md](RULES.md) | RULES.md, sección Base de datos |
| Tabla de usuarios con id, nombre, email y contraseña | Migración `create_users_table` de Laravel | MODELOS 4 |
| Otra tabla con al menos 5 campos (sin PK ni fechas) | `services`: `title`, `short_description`, `full_description`, `price`, `delivery_days`, `is_active` | MODELOS 4 |
| Creación de tablas con migraciones | Carpeta `database/migrations/` | MODELOS 4 |
| Carga inicial con seeders | Carpeta `database/seeders/` y `DatabaseSeeder` | MODELOS 5 |
| Al menos un usuario con servicio contratado desde seeders | `UserHasServiceSeeder` | MODELOS 5 |
| Relaciones entre tablas | `belongsToMany` en `User::services()` y `Service::users()` | MODELOS 3.2 y 3.3 |
| Tablas de relaciones extras | Pivot `users_have_services` | MODELOS 3.4 |

## PHP y Laravel

| Requisito | Dónde está | Explicado en |
|---|---|---|
| Laravel actual con programación orientada a objetos | Modelos, controladores y middleware como clases | MODELOS 1; CONTROLADORES 1 |
| Vistas con Blade | `resources/views/` | VISTAS 1 |
| Validación de todos los ingresos, sin validación de HTML | `$request->validate()` en cada método que recibe datos; formularios con `novalidate` | CONTROLADORES 2; VISTAS 3 |
| Mensajes de error al usuario | Segundo argumento de `validate()` y `@error` en las vistas | CONTROLADORES 2; VISTAS 3 |
| Mensajes de feedback | `feedback.message` y `feedback.type` en la sesión, mostrados por los layouts | CONTROLADORES 2; VISTAS 2 |
| Alta y modificación de imágenes en el blog | `store()` y `update()` con `file()->store()`, columna `image` | CONTROLADORES 3.4 |
| Al menos dos roles: usuario común y administrador | Columna `role` en `users` | MODELOS 4 |
| Middleware personalizado para el administrador | `EnsureIsAdministrator`, registrado como alias `administrator` | MODELOS 6 |
| Modelos relacionados según las relaciones de la base | `Service`, `User`, `Post` con sus relaciones | MODELOS 3 |

## Evaluación

| Criterio | Dónde se cumple |
|---|---|
| Complejidad de la tarea | Pasarela de pago, pivot con historial, dashboard con cálculos y subida de archivos |
| Accesibilidad y usabilidad | `aria-invalid`, `aria-errormessage`, `aria-current`, `scope="col"`, `<time datetime>`, `alt` de imágenes. Explicado en VISTAS 2, 3 y 5 |
| Tablas de relaciones extras | `users_have_services`, explicada en MODELOS 3.4 |
| Principios de orientación a objetos (responsabilidad única) | Un controlador por área; validación en el controlador; formato en la vista. Explicado en CONTROLADORES 1 |
| Coherencia en los nombres | Código en inglés, textos y mensajes en español. Explicado en [RULES.md](RULES.md) |
| Uso correcto de etiquetas semánticas | `header`, `nav`, `main`, `footer`, `aside`, `article`, `section`, `table`, `dl`, `address`. Explicado en VISTAS 2 y 5 |
| Documentación con PHPDoc | Clases y métodos públicos en `app/` |
| Uso de componentes vistos en clase | Models, Controllers, Middleware, Migrations, Seeders, Blade components |
| Prolijidad del proyecto | Carpeta limpia, sin rutas ni archivos sobrantes |

## Entrega

| Requisito | Cómo se cumple |
|---|---|
| Nombre del archivo `apellido-nombre_final_.zip` | Al armar la entrega |
| Incluir `vendor` y todos los archivos para correr el proyecto | Al armar la entrega. `public/build/` se incluye después de `pnpm build` |
| Archivo `datos.txt` con carrera, materia, cuatrimestre, año, turno, comisión, integrantes, docente y carácter de entrega | Al armar la entrega |
| No incluir el link simbólico `public/storage` | `php artisan storage:link` se ejecuta solo en la máquina local |
