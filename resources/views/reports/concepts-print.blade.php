<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ingresos por concepto | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="hoja-reporte">
        <p class="no-imprimir reporte-aviso">Use Ctrl+P para imprimir o guardar como PDF. <a href="{{ route('reports.concepts', request()->query()) }}">Volver al reporte</a></p>
        <header class="reporte-cabecera">
            <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
            <div>
                <p class="reporte-institucion">Instituto Hondureño de Educación por Radio</p>
                <p>Sede Choluteca</p>
            </div>
        </header>
        <h1>Ingresos por concepto</h1>
        <p class="reporte-filtros">Período: del {{ $filters['fromLabel'] }} al {{ $filters['toLabel'] }}</p>
        @if ($report['subsedeCount'] > 0)
            <p>Recibos de estudiantes: {{ \App\Support\Money::format($report['receiptsTotal']) }} · Aportes de subsedes: {{ \App\Support\Money::format($report['subsedeTotal']) }}</p>
        @endif
        @if ($report['rows'] === [])
            <p>No hay ingresos en este período.</p>
        @else
            <table class="tabla-reporte">
                <thead><tr><th>Concepto</th><th>Tipo</th><th class="monto">Pagos</th><th class="monto">Monto</th><th class="monto">Porcentaje</th></tr></thead>
                <tbody>
                    @foreach ($report['rows'] as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['kind'] }}</td>
                            <td class="monto">{{ $row['count'] }}</td>
                            <td class="monto">{{ \App\Support\Money::format($row['amount']) }}</td>
                            <td class="monto">{{ $row['percent'] }} %</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th colspan="2">Total</th><td class="monto">{{ $report['paymentCount'] }}</td><td class="monto">{{ \App\Support\Money::format($report['total']) }}</td><td class="monto">100 %</td></tr></tfoot>
            </table>
            @if ($report['monthly'] !== [])
                <h2 class="reporte-subtitulo">Mensualidades por mes</h2>
                <table class="tabla-reporte">
                    <thead><tr><th>Mes</th><th class="monto">Pagos</th><th class="monto">Monto</th></tr></thead>
                    <tbody>
                        @foreach ($report['monthly'] as $row)
                            <tr><td>{{ ucfirst($row['name']) }}</td><td class="monto">{{ $row['count'] }}</td><td class="monto">{{ \App\Support\Money::format($row['amount']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        @endif
        <p class="reporte-generado">Generado el {{ $generatedAt }} por {{ $generatedBy }}</p>
    </main>
</body>
</html>
