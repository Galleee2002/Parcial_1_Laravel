# Guía de estudio: el perfil de usuario

El perfil deja a la persona autenticada ver y editar su nombre, su email y su contraseña. Es la F3 del final. No tiene `{id}` en la dirección: el controller trabaja siempre sobre `Auth::user()`, así nadie puede editar la cuenta de otro cambiando la URL.

No hay tabla nueva ni migración. Los datos son las columnas de `users`.

## Dónde se abre

La dirección es `/perfil`. Tiene dos rutas: GET muestra el formulario y POST guarda los cambios.

```php
// routes/web.php
Route::get('/perfil', [ProfileController::class, 'show'])
    ->name('profile.show')
    ->middleware('auth');
Route::post('/perfil', [ProfileController::class, 'update'])
    ->name('profile.update')
    ->middleware('auth');
```

Las dos llevan `middleware('auth')`. Sin sesión, Laravel manda a `/admin/login` con `redirectGuestsTo` (ver `bootstrap/app.php`). Entran tanto el usuario común como el administrador: el perfil no pregunta por el rol.

El enlace "Perfil" aparece en el nav del layout `main`, dentro de `@auth`, en el header y en el footer.

```blade
{{-- resources/views/components/layouts/main.blade.php --}}
@auth
    <li><a class="hover:text-blue-300" href="{{ route('profile.show') }}">Perfil</a></li>
@endauth
```

## El controller

```php
// app/Http/Controllers/ProfileController.php
public function show()
{
    return view('profile.show', ['user' => Auth::user()]);
}
```

`show()` solo pasa el usuario a la vista. La vista lo usa para llenar los campos.

```php
public function update(Request $request)
{
    $user = Auth::user();

    $data = $request->validate([
        'name' => 'required',
        'email' => 'required|email|unique:users,email,'.$user->id,
        'password' => 'required',
    ], [
        'name.required' => 'El nombre es obligatorio.',
        'email.required' => 'El email es obligatorio.',
        'email.email' => 'El email no tiene un formato válido.',
        'email.unique' => 'Ese email ya está registrado.',
        'password.required' => 'La contraseña es obligatoria.',
    ]);

    $data['password'] = Hash::make($data['password']);

    $user->update($data);

    return redirect()
        ->route('profile.show')
        ->with('feedback.message', 'Perfil actualizado con éxito.');
}
```

Hay tres partes que conviene conocer.

**La validación va primero.** `$request->validate()` devuelve solo los campos que están en las reglas. Si el formulario mandara `role` o `id`, no llegan a `$data`. Por eso nadie puede subirse a administrador desde el perfil.

**El email ignora al propio usuario.** La regla `unique:users,email,{id}` dice "único en la tabla `users`, salvo la fila con este id". Si no se pasa el id, guardar el mismo email que ya tenés da error.

**La contraseña se hashea a mano.** `Hash::make()` es el mismo paso que hace el registro en `AuthController::processRegister`. El modelo `User` tiene `'password' => 'hashed'` en `casts()`: Laravel no vuelve a hashear un valor que ya es hash, así que no se guarda doble.

## La vista

`resources/views/profile/show.blade.php` usa `<x-layouts.main>` y copia la estructura de `auth/register.blade.php`.

```blade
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
```

`old('name', $user->name)` tiene dos fuentes. Si el envío falló, muestra lo que escribió la persona. Si no, muestra el valor guardado.

El campo de contraseña usa solo `old()` sin valor por defecto. La contraseña nunca se muestra en el formulario, ni hasheada ni en claro.

El formulario tiene `@csrf`, `method="post"` y `novalidate`. La validación del navegador está apagada, como en el resto del sitio: el error lo dice Laravel en español.

## Por qué la contraseña es obligatoria

El enunciado de la consigna no pide confirmar la contraseña, y el perfil tampoco la pide. Pero la regla pide siempre un valor: si el campo llega vacío, el envío falla. Eso significa que cada vez que guardás, también tenés que volver a escribir la contraseña. No hay forma de cambiar solo el nombre.

Es una decisión del proyecto, no una regla de Laravel. Si cambiara a opcional, habría que usar `required_with` o quitar la clave de `$data` cuando llega vacía.

## Qué pasa al guardar

1. Laravel valida los tres campos. Si uno falla, vuelve a `/perfil` con `$errors` y los datos escritos. La contraseña no vuelve, porque `old()` no la incluye.
2. El controller hashea la contraseña y llama a `$user->update($data)`. `update()` escribe solo los campos que están en `$fillable` de `User` (`name`, `email`, `password`, `role`). Como `role` no viene en `$data`, no cambia.
3. Redirige a `/perfil` con el aviso "Perfil actualizado con éxito.", que el layout muestra en verde.

El email nuevo no pide verificación. La tabla `users` tiene `email_verified_at`, pero el proyecto no lo usa.

## Cómo probarlo

Probado en el navegador: todos los casos de abajo pasan.

```powershell
php artisan migrate:fresh --seed
php artisan serve
```

Pruebas de la F3:

- Sin sesión, `/perfil` responde 302 a `/admin/login`.
- Con `usuario@restocode.com` / `restocode`, el nav muestra "Perfil". El formulario trae nombre y email, y la contraseña vacía.
- Enviar con nombre, email o contraseña vacíos muestra el error debajo de cada campo.
- Usar el email de `admin@restocode.com` muestra "Ese email ya está registrado.".
- Guardar con el mismo email propio no da error.
- Guardar con datos válidos vuelve a `/perfil` con el aviso verde. Después, la contraseña nueva entra en `/admin/login` y la vieja no.

## Lo que no hace

- No confirma la contraseña.
- No tiene contraseña opcional.
- No cambia el rol.
- No verifica el email nuevo.
- No tiene pruebas automáticas: solo existe `ExampleTest`.
