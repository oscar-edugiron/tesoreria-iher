<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;

#[Signature('iher:create-initial-admin')]
#[Description('Crear la primera cuenta administradora de forma interactiva')]
class CreateInitialAdministrator extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! Role::where('name', 'Administrador')->where('guard_name', 'web')->exists()) {
            $this->error('Primero inicialice los roles y permisos.');

            return self::FAILURE;
        }

        if (User::role('Administrador')->exists()) {
            $this->error('Ya existe una cuenta administradora.');

            return self::FAILURE;
        }

        $data = [
            'name' => $this->ask('Nombre'),
            'email' => $this->ask('Correo electrónico'),
            'password' => $this->secret('Contraseña'),
            'password_confirmation' => $this->secret('Confirmar contraseña'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if ($validator->fails()) {
            $this->error('Los datos proporcionados no son válidos o el correo ya existe.');

            return self::FAILURE;
        }

        $created = DB::transaction(function () use ($data): bool {
            Role::where('name', 'Administrador')->where('guard_name', 'web')->lockForUpdate()->firstOrFail();

            if (User::role('Administrador')->exists()) {
                return false;
            }

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);
            $user->assignRole('Administrador');

            return true;
        });

        if (! $created) {
            $this->error('Ya existe una cuenta administradora.');

            return self::FAILURE;
        }

        $this->info('Cuenta administradora creada.');

        return self::SUCCESS;
    }
}
