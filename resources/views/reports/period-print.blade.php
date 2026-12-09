<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ingresos por período | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="hoja-reporte">
        <p class="no-imprimir reporte-aviso">Use Ctrl+P para imprimir o guardar como PDF. <a href="{{ route('reports.period', request()->query()) }}">Volver al reporte</a></p>
        <header class="reporte-cabecera">
            <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
            <div>
                <p class="reporte-institucion">Instituto Hondureño de Educación por Radio</p>
                <p>Sede Choluteca</p>
            </div>
        </header>
        <h1>Ingresos por período</h1>
        <p class="reporte-filtros">Período: del {{ $filters['fromLabel'] }} al {{ $filters['toLabel'] }}</p>
        <p><strong>Total recaudado: {{ \App\Support\Money::format($report['total']) }}</strong> · Recibos emitidos: {{ $report['receiptCount'] }} · Líneas de pago: {{ $report['paymentCount'] }}</p>
        <p>Recibos de estudiantes: {{ \App\Support\Money::format($report['receiptsTotal']) }} · Aportes de subsedes: {{ \App\Support\Money::format($report['subsedeTotal']) }}</p>
        @if ($report['receiptCount'] === 0 && $report['subsedeCount'] === 0)
            <p>No hay ingresos en este período.</p>
        @else
            <h2 class="reporte-subtitulo">Ingresos por concepto</h2>
            <table class="tabla-reporte">
                <thead><tr><th>Concepto</th><th>Tipo</th><th class="monto">Pagos</th><th class="monto">Monto</th></tr></thead>
                <tbody>
                    @foreach ($report['byConcept'] as $row)
                        <tr><td>{{ $row['name'] }}</td><td>{{ $row['kind'] }}</td><td class="monto">{{ $row['count'] }}</td><td class="monto">{{ \App\Support\Money::format($row['amount']) }}</td></tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th colspan="3">Total</th><td class="monto">{{ \App\Support\Money::format($report['total']) }}</td></tr></tfoot>
            </table>
        @endif
        <h2 class="reporte-subtitulo">Ingresos {{ $report['granularity'] === 'day' ? 'por día' : 'por mes' }}</h2>
        @php($chart = $report['chart'])
        <div class="reporte-grafico">
            <svg class="grafico-lineas" viewBox="0 0 {{ $chart['width'] }} {{ $chart['height'] }}" role="img" aria-label="Ingresos {{ $report['granularity'] === 'day' ? 'por día' : 'por mes' }} del {{ $filters['fromLabel'] }} al {{ $filters['toLabel'] }}.">
                @foreach ($chart['guides'] as $guide)
                    <line class="grafico-guia" x1="96" x2="616" y1="{{ $guide['y'] }}" y2="{{ $guide['y'] }}"></line>
                    <text class="grafico-texto" x="88" y="{{ $guide['textY'] }}" text-anchor="end">{{ $guide['label'] }}</text>
                @endforeach
                <polygon class="grafico-area" points="{{ $chart['area'] }}"></polygon>
                <polyline class="grafico-linea" fill="none" points="{{ $chart['points'] }}"></polyline>
                @if (count($chart['dots']) <= 31)
                    @foreach ($chart['dots'] as $dot)
                        <circle class="grafico-punto" cx="{{ $dot['x'] }}" cy="{{ $dot['y'] }}" r="3.5"></circle>
                    @endforeach
                @endif
                @foreach ($chart['labels'] as $label)
                    <text class="grafico-texto" x="{{ $label['x'] }}" y="276" text-anchor="middle">{{ $label['text'] }}</text>
                @endforeach
            </svg>
        </div>
        <table class="tabla-reporte">
            <thead><tr><th>{{ $report['granularity'] === 'day' ? 'Día' : 'Mes' }}</th><th class="monto">Monto</th></tr></thead>
            <tbody>
                @foreach ($report['series'] as $row)
                    <tr><td>{{ $row['label'] }}</td><td class="monto">{{ \App\Support\Money::format($row['amount']) }}</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr><th>Total</th><td class="monto">{{ \App\Support\Money::format($report['total']) }}</td></tr></tfoot>
        </table>
        <p class="reporte-generado">Generado el {{ $generatedAt }} por {{ $generatedBy }}</p>
    </main>
</body>
</html>
