<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recibos | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="pagina">
        <p class="institucion">IHER · Choluteca</p>
        <h1>Recibos</h1>
        @can('dashboard.view')
            <p><a href="{{ route('dashboard') }}">Volver al panel</a></p>
        @endcan
        @if ($errors->any())
            <div class="error" role="alert">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif
        <form method="GET" action="{{ route('receipts.index') }}" class="busqueda">
            <label for="search">Buscar por número de recibo, DNI o nombre del estudiante</label>
            <input id="search" type="search" name="search" value="{{ $search }}" maxlength="100">
            <button type="submit">Buscar</button>
        </form>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Número</th><th>Fecha</th><th>Estudiante</th><th>Total</th><th>Forma de pago</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>
                    @forelse ($receipts as $receipt)
                        <tr>
                            <td>{{ $receipt->formatted_number }}</td>
                            <td>{{ $receipt->issued_at->format('d/m/Y H:i') }}</td>
                            <td>{{ $receipt->student_name }}</td>
                            <td>{{ $receipt->formatted_total }}</td>
                            <td>{{ $receipt->payment_method->value }}</td>
                            <td>{{ $receipt->status->value }}</td>
                            <td><a href="{{ route('receipts.show', $receipt) }}">Ver</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7">No se encontraron recibos.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <nav aria-label="Paginación">
            @if ($receipts->previousPageUrl())
                <a href="{{ $receipts->previousPageUrl() }}">Anterior</a>
            @endif
            <span>Página {{ $receipts->currentPage() }} de {{ $receipts->lastPage() }}</span>
            @if ($receipts->nextPageUrl())
                <a href="{{ $receipts->nextPageUrl() }}">Siguiente</a>
            @endif
        </nav>
    </main>
</body>
</html>
