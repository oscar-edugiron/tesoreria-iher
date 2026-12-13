<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recibos emitidos y anulados | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="hoja-reporte">
        <p class="no-imprimir reporte-aviso">Use Ctrl+P para imprimir o guardar como PDF. <a href="{{ route('receipts.index', request()->query()) }}">Volver al reporte</a></p>
        <header class="reporte-cabecera">
            <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
            <div>
                <p class="reporte-institucion">Instituto Hondureño de Educación por Radio</p>
                <p>Sede Choluteca</p>
            </div>
        </header>
        <h1>Recibos emitidos y anulados</h1>
        <p class="reporte-filtros">
            Período: {{ $filters['fromLabel'] ?? 'sin fecha inicial' }} a {{ $filters['toLabel'] ?? 'sin fecha final' }}
            · Estado: {{ $filters['status'] === '' ? 'Todos' : $filters['status'] }}
            · Cajero: {{ $filters['cashierName'] ?? 'Todos' }}
            @if ($search !== '')
                · Búsqueda: {{ $search }}
            @endif
        </p>
        <p><strong>Ingreso neto: {{ \App\Support\Money::format($totals['net']) }}</strong> · Emitidos: {{ $totals['issuedCount'] }} ({{ \App\Support\Money::format($totals['issuedTotal']) }}) · Anulados: {{ $totals['voidedCount'] }} ({{ \App\Support\Money::format($totals['voidedTotal']) }})</p>
        @if ($truncated)
            <p class="aviso">Hay más de {{ number_format($limit) }} recibos con estos filtros: se muestran los {{ number_format($limit) }} más recientes. Los totales incluyen todos.</p>
        @endif
        @if ($receipts->isEmpty())
            <p>No se encontraron recibos.</p>
        @else
            <table class="tabla-reporte">
                <thead><tr><th>Número</th><th>Fecha</th><th>Estudiante o cliente</th><th>Forma de pago</th><th>Cajero</th><th>Estado</th><th class="monto">Total</th></tr></thead>
                <tbody>
                    @foreach ($receipts as $receipt)
                        <tr>
                            <td>{{ $receipt->formatted_number }}</td>
                            <td>{{ $receipt->issued_at->format('d/m/Y H:i') }}</td>
                            <td>{{ $receipt->student_name }}</td>
                            <td>{{ $receipt->payment_method->value }}</td>
                            <td>{{ $receipt->received_by_name }}</td>
                            <td>
                                {{ $receipt->status->value }}
                                @if ($receipt->isVoided())
                                    <br>Anulado por {{ $receipt->voided_by_name }} el {{ $receipt->voided_at?->format('d/m/Y H:i') }}. Motivo: {{ $receipt->void_reason }}
                                @endif
                            </td>
                            <td class="monto">{{ $receipt->formatted_total }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><th colspan="6">Total emitidos ({{ $totals['issuedCount'] }})</th><td class="monto">{{ \App\Support\Money::format($totals['issuedTotal']) }}</td></tr>
                    <tr><th colspan="6">Total anulados ({{ $totals['voidedCount'] }})</th><td class="monto">{{ \App\Support\Money::format($totals['voidedTotal']) }}</td></tr>
                    <tr><th colspan="6">Ingreso neto</th><td class="monto">{{ \App\Support\Money::format($totals['net']) }}</td></tr>
                </tfoot>
            </table>
        @endif
        <p class="reporte-generado">Generado el {{ $generatedAt }} por {{ $generatedBy }}</p>
    </main>
</body>
</html>
