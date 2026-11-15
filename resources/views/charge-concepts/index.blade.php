<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Conceptos de cobro | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="pagina">
        <p class="institucion">IHER · Choluteca</p>
        <h1>Conceptos de cobro</h1>
        @can('dashboard.view')
            <p><a href="{{ route('dashboard') }}">Volver al panel</a></p>
        @endcan
        <p><a href="{{ route('charge-concepts.create') }}">Crear concepto de cobro</a></p>
        <p><a href="{{ route('fees.index') }}">Tarifas</a></p>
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
                <thead><tr><th>Nombre</th><th>Tipo</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>
                    @forelse ($chargeConcepts as $chargeConcept)
                        <tr>
                            <td>{{ $chargeConcept->name }}</td>
                            <td>{{ $chargeConcept->kind->value }}</td>
                            <td>{{ $chargeConcept->is_active ? 'Activo' : 'Inactivo' }}</td>
                            <td>
                                <a href="{{ route('charge-concepts.edit', $chargeConcept) }}">Editar</a>
                                @if ($chargeConcept->is_active)
                                    <form method="POST" action="{{ route('charge-concepts.deactivate', $chargeConcept) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit">Desactivar</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('charge-concepts.activate', $chargeConcept) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit">Reactivar</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No hay conceptos de cobro registrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>
