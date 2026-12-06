<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Perfil del usuario autenticado: ver y editar nombre, email y contraseña.
 */
class ProfileController extends Controller
{
    /**
     * Muestra el formulario del perfil con los datos del usuario autenticado.
     */
    public function show()
    {
        return view('profile.show', ['user' => Auth::user()]);
    }

    /**
     * Valida los datos, guarda los cambios del usuario autenticado y vuelve al perfil.
     * El email debe ser único, ignorando el del propio usuario.
     * Si la validación falla, vuelve al formulario con los errores y lo escrito.
     */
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
}
