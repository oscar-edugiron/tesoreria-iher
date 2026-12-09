<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Aportes por subsede | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="hoja-reporte">
        <p class="no-imprimir reporte-aviso">Use Ctrl+P para imprimir o guardar como PDF. <a href="{{ route('reports.subsedes', request()->query()) }}">Volver al reporte</a></p>
        <header class="reporte-cabecera">
            <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
            <div>
                <p class="reporte-institucion">Instituto Hondureño de Educación por Radio</p>
                <p>Sede Choluteca</p>
            </div>
        </header>
        <h1>Aportes por subsede</h1>
        @if ($report === null)
            <p>No hay años académicos registrados.</p>
        @else
            <p class="reporte-filtros">Año académico: {{ $year->year }}</p>
            @if ($report['rows'] === [])
                <p>No hay entregas emitidas en este año.</p>
            @else
                <table class="tabla-reporte">
                    <thead><tr><th>Subsede</th><th class="monto">Matrícula</th><th class="monto">Libros</th><th class="monto">Aporte de mensualidad</th><th class="monto">Total</th><th class="monto">Entregas</th><th>Meses cubiertos</th></tr></thead>
                    <tbody>
                        @foreach ($report['rows'] as $row)
                            <tr>
                                <td>{{ $row['name'] }}</td>
                                <td class="monto">{{ \App\Support\Money::format($row['enrollment']) }}</td>
                                <td class="monto">{{ \App\Support\Money::format($row['books']) }}</td>
                                <td class="monto">{{ \App\Support\Money::format($row['monthly']) }}</td>
                                <td class="monto">{{ \App\Support\Money::format($row['total']) }}</td>
                                <td class="monto">{{ $row['count'] }}</td>
                                <td>{{ $row['months'] === [] ? '—' : implode(', ', $row['months']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><th>Total</th><td class="monto">{{ \App\Support\Money::format($report['totals']['enrollment']) }}</td><td class="monto">{{ \App\Support\Money::format($report['totals']['books']) }}</td><td class="monto">{{ \App\Support\Money::format($report['totals']['monthly']) }}</td><td class="monto">{{ \App\Support\Money::format($report['totals']['total']) }}</td><td class="monto">{{ $report['totals']['count'] }}</td><td></td></tr></tfoot>
                </table>
            @endif
        @endif
        <p class="reporte-generado">Generado el {{ $generatedAt }} por {{ $generatedBy }}</p>
    </main>
</body>
</html>
