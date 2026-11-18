<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Estudiantes con saldo pendiente | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="hoja-reporte">
        <p class="no-imprimir reporte-aviso">Use Ctrl+P para imprimir o guardar como PDF. <a href="{{ route('reports.pending', request()->query()) }}">Volver al reporte</a></p>
        <header class="reporte-cabecera">
            <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
            <div>
                <p class="reporte-institucion">Instituto Hondureño de Educación por Radio</p>
                <p>Sede Choluteca</p>
            </div>
        </header>
        <h1>Estudiantes con saldo pendiente</h1>
        @if ($report === null)
            <p>No hay años académicos registrados.</p>
        @else
            <p class="reporte-filtros">Año académico: {{ $filters['yearLabel'] }} · Grado: {{ $filters['gradeName'] ?? 'Todos' }} · Sección: {{ $filters['sectionName'] ?? 'Todas' }} · Carrera: {{ $filters['careerName'] ?? 'Todas' }}</p>
            <p><strong>Saldo pendiente: {{ \App\Support\Money::format($report['totals']['balance']) }}</strong> · Estudiantes con saldo: {{ $report['totals']['students'] }}</p>
            @if ($report['totals']['students'] > $printLimit)
                <p class="reporte-aviso"><strong>Se muestran los primeros {{ $printLimit }} de {{ $report['totals']['students'] }} estudiantes; filtre por grado para imprimir el resto.</strong></p>
            @endif
            @if ($report['students'] === [])
                <p>No hay estudiantes con saldo pendiente.</p>
            @else
                <table class="tabla-reporte">
                    <thead><tr><th>Descripción</th><th>Concepto</th><th class="monto">Monto</th><th class="monto">Abonado</th><th class="monto">Saldo</th></tr></thead>
                    @foreach ($report['students'] as $student)
                        <tbody>
                            <tr class="fila-tipo">
                                <th colspan="5">{{ $student['name'] }} · DNI {{ $student['dni'] ?? 'sin DNI' }} · Año {{ $student['year'] }} · {{ $student['grade'] }}@if ($student['section']) · Sección {{ $student['section'] }}@endif @if ($student['career']) · {{ $student['career'] }}@endif</th>
                            </tr>
                            @foreach ($student['charges'] as $charge)
                                <tr><td>{{ $charge['description'] }}</td><td>{{ $charge['concept'] }}</td><td class="monto">{{ \App\Support\Money::format($charge['amount']) }}</td><td class="monto">{{ \App\Support\Money::format($charge['paid']) }}</td><td class="monto">{{ \App\Support\Money::format($charge['balance']) }}</td></tr>
                            @endforeach
                            <tr class="fila-subtotal"><th colspan="2">Subtotal del estudiante</th><td class="monto">{{ \App\Support\Money::format($student['amount']) }}</td><td class="monto">{{ \App\Support\Money::format($student['paid']) }}</td><td class="monto">{{ \App\Support\Money::format($student['balance']) }}</td></tr>
                        </tbody>
                    @endforeach
                    <tfoot><tr><th colspan="2">Total general ({{ $report['totals']['students'] }} estudiantes, todos los del filtro)</th><td class="monto">{{ \App\Support\Money::format($report['totals']['amount']) }}</td><td class="monto">{{ \App\Support\Money::format($report['totals']['paid']) }}</td><td class="monto">{{ \App\Support\Money::format($report['totals']['balance']) }}</td></tr></tfoot>
                </table>
            @endif
            @if ($report['unassigned']['students'] !== [])
                <h2 class="reporte-subtitulo">Sin matrícula asociada</h2>
                <table class="tabla-reporte">
                    <thead><tr><th>Descripción</th><th>Concepto</th><th class="monto">Monto</th><th class="monto">Abonado</th><th class="monto">Saldo</th></tr></thead>
                    @foreach ($report['unassigned']['students'] as $student)
                        <tbody>
                            <tr class="fila-tipo"><th colspan="5">{{ $student['name'] }}</th></tr>
                            @foreach ($student['charges'] as $charge)
                                <tr><td>{{ $charge['description'] }}</td><td>{{ $charge['concept'] }}</td><td class="monto">{{ \App\Support\Money::format($charge['amount']) }}</td><td class="monto">{{ \App\Support\Money::format($charge['paid']) }}</td><td class="monto">{{ \App\Support\Money::format($charge['balance']) }}</td></tr>
                            @endforeach
                            <tr class="fila-subtotal"><th colspan="2">Subtotal del estudiante</th><td class="monto">{{ \App\Support\Money::format($student['amount']) }}</td><td class="monto">{{ \App\Support\Money::format($student['paid']) }}</td><td class="monto">{{ \App\Support\Money::format($student['balance']) }}</td></tr>
                        </tbody>
                    @endforeach
                    <tfoot><tr><th colspan="2">Total sin matrícula asociada</th><td class="monto">{{ \App\Support\Money::format($report['unassigned']['totals']['amount']) }}</td><td class="monto">{{ \App\Support\Money::format($report['unassigned']['totals']['paid']) }}</td><td class="monto">{{ \App\Support\Money::format($report['unassigned']['totals']['balance']) }}</td></tr></tfoot>
                </table>
            @endif
        @endif
        <p class="reporte-generado">Generado el {{ $generatedAt }} por {{ $generatedBy }}</p>
    </main>
</body>
</html>
