<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $texts['plural'] }} | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="pagina">
        <p class="institucion">IHER · Choluteca</p>
        <h1>{{ $texts['plural'] }}</h1>
        <p><a href="{{ route('catalogs.home') }}">Volver a organización académica</a></p>
        <p><a href="{{ route('catalogs.create', $catalog) }}">Crear {{ $texts['singularLower'] }}</a></p>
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
                <thead><tr><th>Nombre</th>@if ($hasSortOrder)<th>Orden</th>@endif<th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td>{{ $item->name }}</td>
                            @if ($hasSortOrder)
                                <td>{{ $item->sort_order }}</td>
                            @endif
                            <td>{{ $item->is_active ? 'Activo' : 'Inactivo' }}</td>
                            <td>
                                <a href="{{ route('catalogs.edit', [$catalog, $item->id]) }}">Editar</a>
                                @if ($item->is_active)
                                    <form method="POST" action="{{ route('catalogs.deactivate', [$catalog, $item->id]) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit">Desactivar</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('catalogs.activate', [$catalog, $item->id]) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit">Reactivar</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $hasSortOrder ? 4 : 3 }}">No hay registros en este catálogo.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>
