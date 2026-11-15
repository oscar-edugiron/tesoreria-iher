<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editar usuario | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Editar usuario</h1>
            @can('users.view')
                <p><a href="{{ route('users.index') }}">Volver a usuarios</a></p>
            @else
                <p><a href="{{ route('dashboard') }}">Volver al panel</a></p>
            @endcan
            @if ($errors->any())
                <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            <form method="POST" action="{{ route('users.update', $user) }}">
                @csrf
                @method('PUT')
                <div class="campo"><label for="name">Nombre</label><input id="name" name="name" value="{{ old('name', $user->name) }}" maxlength="255" required></div>
                <div class="campo"><label for="email">Correo electrónico</label><input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" maxlength="255" required></div>
                <div class="campo"><label for="role">Rol</label><select id="role" name="role" required><option value="">Seleccione un rol</option>@foreach ($roles as $role)<option value="{{ $role }}" @selected(old('role', $user->getRoleNames()->first()) === $role)>{{ $role }}</option>@endforeach</select></div>
                <button type="submit">Guardar cambios</button>
            </form>
        </div>
    </main>
</body>
</html>
