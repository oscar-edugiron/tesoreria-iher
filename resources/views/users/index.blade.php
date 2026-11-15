<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Usuarios | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="pagina">
        <p class="institucion">IHER · Choluteca</p>
        <h1>Usuarios</h1>
        @can('dashboard.view')
            <p><a href="{{ route('dashboard') }}">Volver al panel</a></p>
        @endcan
        @can('users.create')
            <p><a href="{{ route('users.create') }}">Crear usuario</a></p>
        @endcan
        @if (session('status'))
            <p class="exito" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="error" role="alert">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td>{{ $user->name }}</td>
                            <td>{{ $user->email }}</td>
                            <td>{{ $user->getRoleNames()->join(', ') ?: 'Sin rol' }}</td>
                            <td>{{ $user->is_active ? 'Activo' : 'Desactivado' }}</td>
                            <td>
                                @can('users.update')
                                    <a href="{{ route('users.edit', $user) }}">Editar</a>
                                @endcan
                                @can('users.deactivate')
                                    @if ($user->is_active && auth()->id() !== $user->id)
                                        <form method="POST" action="{{ route('users.deactivate', $user) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit">Desactivar</button>
                                        </form>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <nav aria-label="Paginación">
            @if ($users->previousPageUrl())
                <a href="{{ $users->previousPageUrl() }}">Anterior</a>
            @endif
            <span>Página {{ $users->currentPage() }} de {{ $users->lastPage() }}</span>
            @if ($users->nextPageUrl())
                <a href="{{ $users->nextPageUrl() }}">Siguiente</a>
            @endif
        </nav>
    </main>
</body>
</html>
