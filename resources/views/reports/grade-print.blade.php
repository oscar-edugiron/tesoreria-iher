<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>General por grado y sección | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
    <style>
        @page {
            size: landscape;
            margin: 8mm;
        }
    </style>
</head>
<body>
    <main class="hoja-reporte hoja-ancha">
        <p class="no-imprimir reporte-aviso">Use Ctrl+P para imprimir o guardar como PDF (se imprime en horizontal). <a href="{{ route('reports.grade', request()->query()) }}">Volver al reporte</a></p>
        <header class="reporte-cabecera">
            <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
            <div>
                <p class="reporte-institucion">Instituto Hondureño de Educación por Radio</p>
                <p>Sede Choluteca</p>
            </div>
        </header>
        <h1>General por grado y sección</h1>
        <p class="reporte-filtros">Año académico: {{ $filters['yearLabel'] }} · Grado: {{ $filters['gradeName'] }} · Sección: {{ $filters['sectionName'] ?? 'Todas' }} · Carrera: {{ $filters['careerName'] ?? 'Todas' }} · Jornada: {{ $filters['shiftName'] ?? 'Todas' }}</p>
        <p><strong>Total pagado: {{ \App\Support\Money::format($report['totals']['paid']) }}</strong> · Total pendiente: {{ \App\Support\Money::format($report['totals']['pending']) }} · Estudiantes: {{ count($report['rows']) }}</p>
        @if ($report['rows'] === [])
            <p>No hay estudiantes matriculados con estos filtros.</p>
        @else
            <p class="matriz-leyenda">
                Montos pagados en lempiras (L).
                <span class="matriz-clave matriz-pagado">P</span> Pagado ·
                <span class="matriz-clave matriz-parcial">A</span> Parcial (abono) ·
                <span class="matriz-clave matriz-pendiente">0.00</span> Pendiente sin abono ·
                <span class="matriz-clave">—</span> Sin cargo.
                Otros: monto pagado y, debajo, el pendiente (Pend.).
            </p>
            <table class="tabla-reporte tabla-matriz tabla-matriz-compacta">
                <thead>
                    <tr>
                        <th class="col-estudiante">Estudiante</th><th>Matrícula</th>
                        @foreach ($months as $name)
                            <th>{{ mb_substr(ucfirst($name), 0, 3) }}</th>
                        @endforeach
                        <th>Libros</th><th>Otros</th><th class="monto">Pagado</th><th class="monto">Pendiente</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report['rows'] as $row)
                        <tr>
                            <td class="col-estudiante">
                                {{ $row['name'] }}
                                @if ($row['withdrawn'])
                                    <strong>(Retirado)</strong>
                                @endif
                                <span class="celda-detalle"><span class="dni-linea">{{ $row['dni'] ?? 'Sin DNI' }}</span>@if ($row['section']) · Sec. {{ $row['section'] }}@endif</span>
                            </td>
                            @foreach (array_merge([$row['enrollment']], array_values($row['months']), [$row['books']]) as $cell)
                                @if ($cell === null)
                                    <td class="celda-compacta celda-sin-cargo">—</td>
                                @else
                                    <td class="celda-compacta {{ match ($cell['status']) { 'Pagado' => 'matriz-pagado', 'Parcial' => 'matriz-parcial', default => 'matriz-pendiente' } }}">{{ \App\Support\Money::formatPlain($cell['paid']) }}@if ($cell['status'] === 'Pagado') P @elseif ($cell['status'] === 'Parcial') A @endif</td>
                                @endif
                            @endforeach
                            <td class="celda-compacta">
                                @if ($row['other'] === null)
                                    —
                                @else
                                    {{ \App\Support\Money::formatPlain($row['other']['paid']) }}
                                    @if ($row['other']['pending'] !== '0.00')
                                        <span class="celda-detalle">Pend. {{ \App\Support\Money::formatPlain($row['other']['pending']) }}</span>
                                    @endif
                                @endif
                            </td>
                            <td class="monto celda-compacta">{{ \App\Support\Money::formatPlain($row['paid']) }}</td>
                            <td class="monto celda-compacta">{{ \App\Support\Money::formatPlain($row['pending']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th>Total pagado (L)</th>
                        <td class="monto">{{ \App\Support\Money::formatPlain($report['totals']['enrollment']) }}</td>
                        @foreach ($report['totals']['months'] as $amount)
                            <td class="monto">{{ \App\Support\Money::formatPlain($amount) }}</td>
                        @endforeach
                        <td class="monto">{{ \App\Support\Money::formatPlain($report['totals']['books']) }}</td>
                        <td class="monto">{{ \App\Support\Money::formatPlain($report['totals']['other']) }}</td>
                        <td class="monto">{{ \App\Support\Money::formatPlain($report['totals']['paid']) }}</td>
                        <td class="monto">{{ \App\Support\Money::formatPlain($report['totals']['pending']) }}</td>
                    </tr>
                </tfoot>
            </table>
        @endif
        <p class="reporte-generado">Generado el {{ $generatedAt }} por {{ $generatedBy }}</p>
    </main>
</body>
</html>
