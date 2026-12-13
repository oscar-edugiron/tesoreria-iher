<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ingresos diarios | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="hoja-reporte">
        <p class="no-imprimir reporte-aviso">Use Ctrl+P para imprimir o guardar como PDF. <a href="{{ route('reports.daily', request()->query()) }}">Volver al reporte</a></p>
        <header class="reporte-cabecera">
            <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
            <div>
                <p class="reporte-institucion">Instituto Hondureño de Educación por Radio</p>
                <p>Sede Choluteca</p>
            </div>
        </header>
        <h1>Ingresos diarios</h1>
        <p class="reporte-filtros">Fecha: {{ $filters['dateLabel'] }} · Cajero: {{ $filters['cashierName'] ?? 'Todos' }}</p>
        <p><strong>Total cobrado: {{ \App\Support\Money::format($report['total']) }}</strong> · Recibos válidos: {{ $report['count'] }}</p>
        <p>Recibos: {{ \App\Support\Money::format($report['receiptsTotal']) }} · Aportes de subsedes: {{ \App\Support\Money::format($report['subsedeTotal']) }}</p>
        <h2 class="reporte-subtitulo">Recibos emitidos</h2>
        @if ($report['receipts'] === [])
            <p>No hay recibos en esta fecha.</p>
        @else
            <table class="tabla-reporte">
                <thead><tr><th>Recibo</th><th>Hora</th><th>Estudiante o cliente</th><th>Conceptos pagados</th><th>Forma de pago</th><th>Cajero</th><th class="monto">Total</th></tr></thead>
                <tbody>
                    @foreach ($report['receipts'] as $receipt)
                        <tr>
                            <td>{{ $receipt['number'] }}</td>
                            <td>{{ $receipt['time'] }}</td>
                            <td>{{ $receipt['student'] }}</td>
                            <td>{{ $receipt['concepts'] }}</td>
                            <td>{{ $receipt['method'] }}</td>
                            <td>{{ $receipt['cashier'] }}</td>
                            <td class="monto">{{ \App\Support\Money::format($receipt['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th colspan="6">Total de recibos</th><td class="monto">{{ \App\Support\Money::format($report['receiptsTotal']) }}</td></tr></tfoot>
            </table>
        @endif
        @if ($report['byCashier'] !== [])
            <h2 class="reporte-subtitulo">Subtotal por cajero</h2>
            <table class="tabla-reporte">
                <thead><tr><th>Cajero</th><th class="monto">Recibos y entregas</th><th class="monto">Total</th></tr></thead>
                <tbody>
                    @foreach ($report['byCashier'] as $row)
                        <tr><td>{{ $row['name'] }}</td><td class="monto">{{ $row['count'] }}</td><td class="monto">{{ \App\Support\Money::format($row['total']) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
            <h2 class="reporte-subtitulo">Subtotal por forma de pago</h2>
            <table class="tabla-reporte">
                <thead><tr><th>Forma de pago</th><th class="monto">Recibos y entregas</th><th class="monto">Total</th></tr></thead>
                <tbody>
                    @foreach ($report['byMethod'] as $row)
                        <tr><td>{{ $row['method'] }}</td><td class="monto">{{ $row['count'] }}</td><td class="monto">{{ \App\Support\Money::format($row['total']) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <h2 class="reporte-subtitulo">Aportes de subsedes</h2>
        @if ($report['subsedes'] === [])
            <p>No hay entregas de subsedes en esta fecha.</p>
        @else
            <table class="tabla-reporte">
                <thead><tr><th>Entrega</th><th>Hora</th><th>Subsede</th><th>Concepto</th><th>Meses</th><th class="monto">Estudiantes</th><th>Recibido por</th><th class="monto">Monto</th></tr></thead>
                <tbody>
                    @foreach ($report['subsedes'] as $contribution)
                        <tr>
                            <td>{{ $contribution['number'] }}</td>
                            <td>{{ $contribution['time'] }}</td>
                            <td>{{ $contribution['subsede'] }}</td>
                            <td>{{ $contribution['concept'] }}</td>
                            <td>{{ $contribution['months'] === '' ? '—' : $contribution['months'] }}</td>
                            <td class="monto">{{ $contribution['students'] }}</td>
                            <td>{{ $contribution['receivedBy'] }}</td>
                            <td class="monto">{{ \App\Support\Money::format($contribution['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th colspan="7">Subtotal «Aportes de subsedes» ({{ $report['subsedeCount'] }})</th><td class="monto">{{ \App\Support\Money::format($report['subsedeTotal']) }}</td></tr></tfoot>
            </table>
        @endif
        <h2 class="reporte-subtitulo">Entregas de subsedes anuladas de este día</h2>
        <p>Registradas en esta fecha y anuladas después. No suman en el total.</p>
        @if ($report['subsedesVoided'] === [])
            <p>No hay entregas anuladas de esta fecha.</p>
        @else
            <table class="tabla-reporte">
                <thead><tr><th>Entrega</th><th>Subsede</th><th>Concepto</th><th class="monto">Monto</th><th>Anulada por</th><th>Fecha de anulación</th><th>Motivo</th></tr></thead>
                <tbody>
                    @foreach ($report['subsedesVoided'] as $contribution)
                        <tr>
                            <td>{{ $contribution['number'] }}</td>
                            <td>{{ $contribution['subsede'] }}</td>
                            <td>{{ $contribution['concept'] }}</td>
                            <td class="monto">{{ \App\Support\Money::format($contribution['total']) }}</td>
                            <td>{{ $contribution['voidedBy'] }}</td>
                            <td>{{ $contribution['voidedAt'] }}</td>
                            <td>{{ $contribution['reason'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <h2 class="reporte-subtitulo">Recibos emitidos este día que fueron anulados</h2>
        <p>Emitidos en esta fecha y anulados después. No suman en el total.</p>
        @if ($report['voided'] === [])
            <p>No hay recibos anulados de esta fecha.</p>
        @else
            <table class="tabla-reporte">
                <thead><tr><th>Recibo</th><th>Estudiante o cliente</th><th class="monto">Total</th><th>Anulado por</th><th>Fecha de anulación</th><th>Motivo</th></tr></thead>
                <tbody>
                    @foreach ($report['voided'] as $receipt)
                        <tr>
                            <td>{{ $receipt['number'] }}</td>
                            <td>{{ $receipt['student'] }}</td>
                            <td class="monto">{{ \App\Support\Money::format($receipt['total']) }}</td>
                            <td>{{ $receipt['voidedBy'] }}</td>
                            <td>{{ $receipt['voidedAt'] }}</td>
                            <td>{{ $receipt['reason'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <h2 class="reporte-subtitulo">Recibos de días anteriores anulados en esta fecha</h2>
        <p>Emitidos antes de esta fecha y anulados en ella. No suman en el total ni restan de los días anteriores.</p>
        @if ($report['voidedEarlier'] === [])
            <p>No hay recibos de días anteriores anulados en esta fecha.</p>
        @else
            <table class="tabla-reporte">
                <thead><tr><th>Recibo</th><th>Fecha de emisión</th><th>Estudiante o cliente</th><th class="monto">Total</th><th>Anulado por</th><th>Motivo</th></tr></thead>
                <tbody>
                    @foreach ($report['voidedEarlier'] as $receipt)
                        <tr>
                            <td>{{ $receipt['number'] }}</td>
                            <td>{{ $receipt['issuedAt'] }}</td>
                            <td>{{ $receipt['student'] }}</td>
                            <td class="monto">{{ \App\Support\Money::format($receipt['total']) }}</td>
                            <td>{{ $receipt['voidedBy'] }}</td>
                            <td>{{ $receipt['reason'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <p class="reporte-generado">Generado el {{ $generatedAt }} por {{ $generatedBy }}</p>
    </main>
</body>
</html>
