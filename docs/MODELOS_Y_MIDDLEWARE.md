# Modelos, relaciones, migraciones, seeders y middleware

Esta guía explica la capa de datos y de acceso del proyecto: los modelos de Eloquent, las relaciones entre tablas, las migraciones que crean la base, los seeders que cargan datos de prueba y el middleware que protege el panel.

Los controladores que usan estas piezas están en [CONTROLADORES.md](CONTROLADORES.md). La correspondencia con la consigna está en [CONSIGNA_Y_CODIGO.md](CONSIGNA_Y_CODIGO.md).

## 1. Qué es un modelo y qué es un middleware

Un **modelo** representa una tabla de la base de datos. Cada fila de la tabla es un objeto PHP. Laravel lo llama Eloquent. El modelo lee y escribe datos, pero no decide qué respuesta recibe el usuario: eso lo hace el controlador.

Un **middleware** es código que corre antes del controlador. Puede dejar pasar la petición o cortarla con una redirección. No atiende la petición por sí mismo.

El recorrido completo de una petición protegida es:

```
navegador → routes/web.php → middleware (auth, administrator) → controlador → modelo → base de datos
                                                                            ↘ vista Blade
```

## 2. Convenciones comunes

**`$fillable` en cada modelo.** Es la lista de campos que `create()` y `update()` pueden asignar en masa (*mass assignment*). Un campo que no esté en la lista se ignora. Así, un campo extra enviado en un formulario no puede modificar una columna que no corresponde.

**Relaciones con claves explícitas.** Las relaciones muchos a muchos indican la tabla pivot y las claves de forma explícita. Laravel tiene una convención para los nombres (`service_user`, `user_id`, `service_id`), pero la tabla del proyecto es `users_have_services` y sus columnas son `user_fk` y `service_fk`. Por eso hay que decirlo.

**Accesores con `Attribute::make`.** Sirven para transformar un valor al leerlo o al guardarlo. El proyecto los usa en un solo lugar: el precio de `Service`.

**PHPDoc en los métodos públicos.** Cada método de relación y cada método público tiene su bloque de documentación.

## 3. Modelos

### 3.1 Post

```php
// app/Models/Post.php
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

Algunos campos de `$fillable` no los escribe el usuario:

- `published_at` lo pone el servidor con la fecha de hoy, en `AdminPostsController::store()`.
- `image` contiene la ruta del archivo subido. La agrega el controlador después de guardar el archivo.

Los dos tienen que estar en `$fillable` para que `create()` los acepte. Lo que no está en la lista no se guarda.

`Post` no define `casts`. La columna `published_at` es de tipo fecha y PHP la recibe como texto con formato `Y-m-d`. Alcanza para el proyecto, porque la fecha solo se muestra y se ordena.

### 3.2 Service

```php
// app/Models/Service.php
protected $fillable = [
    'title',
    'short_description',
    'full_description',
    'price',
    'delivery_days',
    'is_active',
];

public function price(): Attribute
{
    return Attribute::make(
        get: fn ($value) => $value / 100,
        set: fn ($value) => $value * 100,
    );
}
```

**El precio en centavos.** La base guarda el precio como un entero sin signo (`unsignedInteger`), en centavos. Un entero no pierde precisión al sumar, a diferencia de un número con decimales. El modelo convierte el valor en las dos direcciones:

| Valor en la base | Lo que ve PHP en `$service->price` |
|---|---|
| `150000` | `1500` |
| `280000` | `2800` |

- **`get`** divide entre 100 al leer. Por eso el dashboard y la pantalla de pago reciben el precio en pesos.
- **`set`** multiplica por 100 al escribir con `create()` o `update()`.

El accessor hace la conversión una sola vez, en el modelo. Ni las vistas ni los controladores tienen que recordarla.

Los seeders insertan con `DB::table()`, que no pasa por el modelo. Por eso escriben los centavos directamente.

**La relación con los usuarios.**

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

Los argumentos van en este orden:

1. `User::class`: el modelo del otro lado de la relación.
2. `'users_have_services'`: la tabla pivot que une ambas tablas.
3. `'service_fk'`: la columna de la pivot que apunta a este modelo (`Service`).
4. `'user_fk'`: la columna de la pivot que apunta al otro modelo (`User`).
5. `'id'`: la clave local, en `services`.
6. `'id'`: la clave relacionada, en `users`.

`withTimestamps()` hace que `created_at` y `updated_at` se completen en la pivot. Gracias a eso, el detalle de un usuario puede mostrar cuándo contrató cada plan.

`withPivot('id')` trae el `id` de la fila de la pivot. Lo necesita `SubscriptionsController::destroy()` para cancelar una contratación concreta.

Puntos para la oral:
- ¿Por qué el precio se guarda en centavos? Para no trabajar con decimales en la base.
- ¿Por qué el modelo devuelve pesos? El accessor hace la conversión en un solo lugar.

### 3.3 User

```php
// app/Models/User.php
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
}
```

`User` extiende `Illuminate\Foundation\Auth\User`, importado con el alias `Authenticatable`. Esa es la clase que usa la autenticación de Laravel: `Auth::attempt()` busca usuarios con este modelo.

Puntos a remarcar:

- **`#[Fillable]` y `#[Hidden]`** son atributos de PHP. Laravel 13 los usa en lugar de la propiedad `protected $fillable` que tienen `Post` y `Service`. Cumplen la misma función. `Hidden` evita que `password` y `remember_token` aparezcan si el modelo se convierte a arreglo o a JSON.
- **`role`** está en `$fillable`, pero el valor lo asigna el servidor. `AuthController::processRegister()` escribe `'usuario'` y nunca toma el valor del formulario. Los dos valores del proyecto son `usuario` y `administrador`.
- **`'password' => 'hashed'`** hace que Laravel cifre la contraseña al asignarla. Por eso, al actualizar el perfil, el valor igual se hashea de forma explícita con `Hash::make()`, como en el registro.
- **`email_verified_at`** y el trait `Notifiable` vienen de la plantilla de Laravel. Forman parte de la clase aunque el proyecto no verifica emails.

**La relación inversa.** `User::services()` es la misma relación que `Service::users()`, con las claves en el orden inverso: `user_fk` apunta a este modelo y `service_fk` al otro. Por eso `$user->services` devuelve los planes contratados, y cada plan trae `pivot->created_at` y `pivot->id`.

Puntos para la oral:
- ¿Por qué `$user->services` y `$user->services()` no son lo mismo? Sin paréntesis, Laravel carga la colección. Con paréntesis, devuelve el objeto de la relación, sobre el que se pueden encadenar `wherePivot()`, `attach()` y otros métodos.

### 3.4 La tabla pivot `users_have_services`

No es un modelo. Se accede a ella mediante las relaciones de `User` y `Service`.

| Columna | Tipo | Función |
|---|---|---|
| `id` | `bigint` autoincremental | Identifica cada contratación |
| `user_fk` | clave foránea a `users.id` | Usuario que contrató |
| `service_fk` | clave foránea a `services.id` | Plan contratado |
| `created_at`, `updated_at` | timestamps | Fecha de la contratación |

La clave primaria es `id` y no la combinación de `user_fk` y `service_fk`. La tabla tampoco tiene un índice único sobre esas dos columnas. Por eso la misma persona puede contratar el mismo plan varias veces, cada vez con una fila nueva. Esa es la base de `attach()` y de la cancelación por `id`.

En el proyecto de referencia del docente, una tabla intermedia similar usa una clave primaria compuesta. Acá se eligió `id` a propósito, para guardar el historial de cada contratación.

## 4. Migraciones

Las migraciones crean y modifican la estructura de la base. Se ejecutan en orden por la fecha de su nombre, con `php artisan migrate`.

| Migración | Qué hace |
|---|---|
| `0001_01_01_000000_create_users_table` | Tabla `users` de Laravel: `id`, `name`, `email`, `password`, `remember_token` y fechas |
| `2026_09_23_005006_create_services_table` | Tabla `services` con `title`, `short_description`, `full_description`, `price`, `delivery_days`, `is_active` y fechas |
| `2026_09_29_132002_create_posts_table` | Tabla `posts` del blog |
| `2026_11_02_100000_add_image_column_to_posts_table` | Agrega `image` (ruta del archivo, nullable) a `posts` |
| `2026_11_08_100000_add_image_description_column_to_posts_table` | Agrega `image_description` (texto opcional) a `posts` |
| `2026_11_08_100000_add_role_column_to_users_table` | Agrega `role` (`string`) a `users` |
| `2026_11_08_120000_create_users_have_services_table` | Crea la tabla pivot de las contrataciones |

**Las migraciones que agregan columnas** usan `Schema::table()` en lugar de `Schema::create()`. Así no recrean la tabla: solo suman la columna nueva. Esto permite evolucionar la base sin perder datos ya cargados.

**La migración de la pivot:**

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

`foreignId()->constrained()` crea la clave foránea hacia `users`. La clave hacia `services` se define aparte, con `foreign()`. Las dos garantizan que no se pueda contratar un usuario o un plan que no existe.

`timestamps()` agrega `created_at` y `updated_at`. Para este proyecto, `created_at` es la fecha de la contratación.

**La columna `role`.** La migración agrega una columna de texto. Los valores posibles son `administrador` y `usuario`. No se creó una tabla de roles separada: con dos roles, una columna alcanza. Esto cumple el requisito de la consigna de tener al menos dos roles.

## 5. Seeders

Los seeders cargan datos iniciales. Sirven para que la aplicación tenga usuarios y contrataciones desde el primer momento, y para que la carga pueda repetirse con `php artisan migrate:fresh --seed`.

```php
// database/seeders/DatabaseSeeder.php
$this->call([
    UserSeeder::class,
    ServiceSeeder::class,
    PostSeeder::class,
    UserHasServiceSeeder::class,
]);
```

El orden importa. `UserHasServiceSeeder` va último porque sus claves foráneas apuntan a usuarios y servicios que tienen que existir antes.

**`UserSeeder`** crea tres usuarios con ids fijos:

| id | Nombre | Email | Rol |
|---|---|---|---|
| 1 | Admin RestoCode | `admin@restocode.com` | `administrador` |
| 2 | Usuario RestoCode | `usuario@restocode.com` | `usuario` |
| 3 | Cliente RestoCode | `cliente@restocode.com` | `usuario` |

Las contraseñas se guardan con `Hash::make()`. Los ids fijos permiten que `UserHasServiceSeeder` sepa a qué usuario pertenece cada contratación.

**`ServiceSeeder`** carga cinco servicios. Los precios están en centavos: `150000` es $1.500. Uno de ellos (`Web Premium + Reservas`) tiene `is_active` en `false`, para mostrar que la vista y el controlador lo excluyen de la contratación.

**`UserHasServiceSeeder`** carga las contrataciones iniciales:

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

- `usuario@restocode.com` tiene dos contrataciones del Menú QR Básico. Sirve para mostrar que se puede recontratar el mismo plan y que cada contratación tiene su propia fecha.
- `cliente@restocode.com` tiene una contratación de la Landing Gastronómica.
- El administrador no tiene contrataciones.

Estos datos cumplen el requisito de que, desde los seeders, al menos un usuario tenga un servicio contratado.

**Fechas.** Los seeders completan `created_at` y `updated_at` con `now()` en todas las filas, para que ninguna fecha quede vacía.

## 6. Middleware

### 6.1 EnsureIsAdministrator

La consigna pide un middleware personalizado para verificar al administrador. Este es el archivo:

```php
// app/Http/Middleware/EnsureIsAdministrator.php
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

- `handle(Request $request, Closure $next)` es la firma que Laravel exige a todo middleware.
- Si el rol es `administrador`, `$next($request)` deja pasar la petición al controlador.
- Si no lo es, la petición se corta y redirige a la home con un mensaje de error.

**Cómo se registra.** En `bootstrap/app.php`:

```php
$middleware->redirectGuestsTo(fn () => route('auth.login.form'));

$middleware->alias([
    'administrator' => EnsureIsAdministrator::class,
]);
```

- `alias()` da un nombre corto al middleware. Por eso las rutas usan `->middleware('administrator')` y no la clase completa.
- `redirectGuestsTo()` indica a `auth` a dónde enviar a un visitante sin sesión: al login.

**Cómo se usa.** Todas las rutas del panel llevan los dos middleware, en este orden:

```php
Route::get('/admin/dashboard', [AdminDashboardController::class, 'index'])
    ->name('admin.dashboard')
    ->middleware('auth')
    ->middleware('administrator');
```

El orden importa. `auth` va primero: si no hay sesión, redirige al login y el código no llega a `administrator`. Si `administrator` corriera sin sesión, `Auth::user()` devolvería `null`, y la lectura de `->role` daría un error 500.

| Middleware | Pregunta que responde | Si falla |
|---|---|---|
| `auth` (de Laravel) | ¿Hay una sesión iniciada? | Redirige al login |
| `administrator` (propio) | ¿El usuario tiene rol de administrador? | Redirige a la home con un error |

Las rutas de suscripción y de perfil llevan solo `auth`. El administrador tiene sesión, así que pasa ese control, y cada controlador de suscripción agrega su propia comprobación de rol con `redirectIfAdministrator()`.
