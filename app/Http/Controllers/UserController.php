<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(): View
    {
        return view('users.index', ['users' => User::with('roles')->orderBy('name')->orderBy('id')->paginate(20)]);
    }

    public function create(): View
    {
        return view('users.create', ['roles' => $this->roles()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')],
            'role' => ['required', Rule::in($this->roles())],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], $this->validationMessages());

        DB::transaction(function () use ($data): void {
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            $user->assignRole($data['role']);
        });

        return redirect()->route($request->user()->can('users.view') ? 'users.index' : 'dashboard')
            ->with('status', 'Usuario creado correctamente.');
    }

    public function edit(User $user): View
    {
        return view('users.edit', ['user' => $user, 'roles' => $this->roles()]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'role' => ['required', Rule::in($this->roles())],
        ], $this->validationMessages());

        DB::transaction(function () use ($data, $user): void {
            $this->lockAdministratorRole();
            $user = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($data['role'] !== 'Administrador' && $user->is_active && $user->hasRole('Administrador') && $this->activeAdministratorCount() <= 1) {
                throw ValidationException::withMessages(['role' => 'Debe conservarse al menos un administrador activo.']);
            }

            $user->update(['name' => $data['name'], 'email' => $data['email']]);
            $user->syncRoles([$data['role']]);
        });

        return redirect()->route($request->user()->can('users.view') ? 'users.index' : 'dashboard')
            ->with('status', 'Usuario actualizado correctamente.');
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        DB::transaction(function () use ($request, $user): void {
            $this->lockAdministratorRole();
            $user = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($request->user()->is($user)) {
                throw ValidationException::withMessages(['user' => 'No puede desactivar su propia cuenta.']);
            }

            if ($user->is_active && $user->hasRole('Administrador') && $this->activeAdministratorCount() <= 1) {
                throw ValidationException::withMessages(['user' => 'Debe conservarse al menos un administrador activo.']);
            }

            $user->is_active = false;
            $user->save();
        });

        return redirect()->route($request->user()->can('users.view') ? 'users.index' : 'dashboard')
            ->with('status', 'Usuario desactivado correctamente.');
    }

    /** @return list<string> */
    private function roles(): array
    {
        return ['Administrador', 'Directora', 'Cajero'];
    }

    /** @return array<string, string> */
    private function validationMessages(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio.',
            'name.string' => 'El nombre debe ser texto.',
            'name.max' => 'El nombre no puede superar los 255 caracteres.',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.string' => 'El correo electrónico debe ser texto.',
            'email.email' => 'Ingrese un correo electrónico válido.',
            'email.max' => 'El correo electrónico no puede superar los 255 caracteres.',
            'email.unique' => 'El correo electrónico ya está registrado.',
            'role.required' => 'Seleccione un rol.',
            'role.in' => 'Seleccione un rol válido.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.string' => 'La contraseña debe ser texto.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
        ];
    }

    private function lockAdministratorRole(): void
    {
        Role::where('name', 'Administrador')->where('guard_name', 'web')->lockForUpdate()->firstOrFail();
    }

    private function activeAdministratorCount(): int
    {
        return User::role('Administrador')->where('is_active', true)->count();
    }
}
