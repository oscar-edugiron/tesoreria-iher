<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Años académicos | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="pagina">
        <p class="institucion">IHER · Choluteca</p>
        <h1>Años académicos</h1>
        <p><a href="{{ route('catalogs.home') }}">Volver a organización académica</a></p>
        <p><a href="{{ route('academic-years.create') }}">Crear año académico</a></p>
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
                <thead><tr><th>Año</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>
                    @forelse ($academicYears as $academicYear)
                        <tr>
                            <td>{{ $academicYear->year }}</td>
                            <td>{{ $academicYear->is_active ? 'Activo' : 'Inactivo' }}</td>
                            <td>
                                <a href="{{ route('academic-years.edit', $academicYear) }}">Editar</a>
                                @if ($academicYear->is_active)
                                    <form method="POST" action="{{ route('academic-years.deactivate', $academicYear) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit">Desactivar</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('academic-years.activate', $academicYear) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit">Reactivar</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3">No hay años académicos registrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>
