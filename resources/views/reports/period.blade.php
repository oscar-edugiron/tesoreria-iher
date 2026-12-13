<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ingresos por período | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <div class="app">
        <aside class="lateral no-imprimir">
            <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
            <nav aria-label="Navegación principal">
                @can('dashboard.view')
                    <a class="lateral-enlace" href="{{ route('dashboard') }}"><span class="icono icono-inicio" aria-hidden="true"></span>Inicio</a>
                @endcan
                @can('students.view')
                    <a class="lateral-enlace" href="{{ route('students.index') }}"><span class="icono icono-estudiantes" aria-hidden="true"></span>Estudiantes</a>
                @endcan
                @can('receipts.view')
                    <a class="lateral-enlace" href="{{ route('receipts.index') }}"><span class="icono icono-recibos" aria-hidden="true"></span>Recibos</a>
                @endcan
                @can('sales.create')
                    <a class="lateral-enlace" href="{{ route('public-sales.create') }}"><span class="icono icono-cobrar" aria-hidden="true"></span>Venta al público</a>
                @endcan
                @can('document-requests.view')
                    <a class="lateral-enlace" href="{{ route('document-requests.index') }}"><span class="icono icono-matricular" aria-hidden="true"></span>Certificaciones</a>
                @endcan
                @canany(['subsedes.manage', 'subsede-contributions.view'])
                    <a class="lateral-enlace" href="{{ route('subsedes.home') }}"><span class="icono icono-subsedes" aria-hidden="true"></span>Subsedes</a>
                @endcanany
                @canany(['reports.view', 'reports.income', 'receipts.view'])
                    <a class="lateral-enlace activo" href="{{ route('reports.index') }}" aria-current="page"><span class="icono icono-reportes" aria-hidden="true"></span>Reportes</a>
                @endcanany
                @can('catalogs.manage')
                    <a class="lateral-enlace" href="{{ route('catalogs.home') }}"><span class="icono icono-academico" aria-hidden="true"></span>Organización académica</a>
                @endcan
                @can('academic-results.manage')
                    <a class="lateral-enlace" href="{{ route('year-closing.index') }}"><span class="icono icono-cierre-anio" aria-hidden="true"></span>Cierre de año</a>
                @endcan
                @can('fees.manage')
                    <a class="lateral-enlace" href="{{ route('charge-concepts.index') }}"><span class="icono icono-conceptos" aria-hidden="true"></span>Conceptos de cobro</a>
                    <a class="lateral-enlace" href="{{ route('fees.index') }}"><span class="icono icono-tarifas" aria-hidden="true"></span>Tarifas</a>
                @endcan
                @can('users.view')
                    <a class="lateral-enlace" href="{{ route('users.index') }}"><span class="icono icono-usuarios" aria-hidden="true"></span>Usuarios</a>
                @endcan
            </nav>
        </aside>
        <div class="principal">
            <header class="barra no-imprimir">
                <details class="usuario">
                    <summary>
                        <span class="usuario-iniciales" aria-hidden="true">{{ auth()->user()->initials }}</span>
                        <span class="usuario-datos">
                            <span class="usuario-nombre">{{ auth()->user()->name }}</span>
                            <span class="usuario-rol">{{ auth()->user()->getRoleNames()->first() ?? 'Sin rol' }}</span>
                        </span>
                        <span class="icono icono-abajo" aria-hidden="true"></span>
                    </summary>
                    <div class="usuario-menu">
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="boton boton-secundario boton-bloque" type="submit"><span class="icono icono-salir" aria-hidden="true"></span>Cerrar sesión</button>
                        </form>
                    </div>
                </details>
            </header>
            <main class="contenido">
                <a class="enlace-volver" href="{{ route('reports.index') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a reportes</a>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-reportes" aria-hidden="true"></span></span>
                    <div>
                        <h1>Ingresos por período</h1>
                        <p>Del {{ $filters['fromLabel'] }} al {{ $filters['toLabel'] }}.</p>
                    </div>
                </div>
                @if ($errors->any())
                    <div class="error" role="alert">
                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif
                <section class="panel" aria-label="Filtros del reporte">
                    <form class="filtros-reporte" method="GET" action="{{ route('reports.period') }}">
                        <div class="filtro">
                            <label for="from">Fecha inicial</label>
                            <input id="from" type="date" name="from" value="{{ $filters['from'] }}">
                        </div>
                        <div class="filtro">
                            <label for="to">Fecha final</label>
                            <input id="to" type="date" name="to" value="{{ $filters['to'] }}">
                        </div>
                        <button class="boton boton-secundario" type="submit"><span class="icono icono-filtro" aria-hidden="true"></span>Ver reporte</button>
                    </form>
                </section>
                @if ($canExport)
                    <div class="reporte-acciones">
                        <a class="boton boton-secundario" href="{{ route('reports.period.print', ['from' => $filters['from'], 'to' => $filters['to']]) }}"><span class="icono icono-imprimir" aria-hidden="true"></span>Imprimir / Guardar PDF</a>
                    </div>
                @endif
                <div class="tablero-cifras">
                    <div class="tarjeta-cifra tarjeta-cifra-amarilla">
                        <span class="tarjeta-cifra-numero">{{ \App\Support\Money::format($report['total']) }}</span>
                        <span class="tarjeta-cifra-etiqueta">Total recaudado</span>
                        <span class="tarjeta-cifra-detalle">{{ $filters['fromLabel'] }} - {{ $filters['toLabel'] }}</span>
                    </div>
                    <div class="tarjeta-cifra tarjeta-cifra-oscura">
                        <span class="tarjeta-cifra-numero">{{ \App\Support\Money::format($report['subsedeTotal']) }}</span>
                        <span class="tarjeta-cifra-etiqueta">Aportes de subsedes</span>
                        <span class="tarjeta-cifra-detalle">Recibos: {{ \App\Support\Money::format($report['receiptsTotal']) }}</span>
                    </div>
                    <div class="tarjeta-cifra tarjeta-cifra-oscura">
                        <span class="tarjeta-cifra-numero">{{ $report['receiptCount'] }}</span>
                        <span class="tarjeta-cifra-etiqueta">Recibos emitidos</span>
                    </div>
                    <div class="tarjeta-cifra tarjeta-cifra-amarilla">
                        <span class="tarjeta-cifra-numero">{{ $report['paymentCount'] }}</span>
                        <span class="tarjeta-cifra-etiqueta">Líneas de pago</span>
                    </div>
                </div>
                @if ($report['receiptCount'] === 0 && $report['subsedeCount'] === 0)
                    <section class="panel" aria-label="Sin ingresos">
                        <p class="grafico-vacio">No hay ingresos en este período.</p>
                    </section>
                @else
                    <section class="panel" aria-labelledby="titulo-concepto">
                        <h2 id="titulo-concepto">Ingresos por concepto</h2>
                        <div class="tabla-contenedor">
                            <table class="tabla-reporte">
                                <thead><tr><th>Concepto</th><th>Tipo</th><th class="monto">Pagos</th><th class="monto">Monto</th></tr></thead>
                                <tbody>
                                    @foreach ($report['byConcept'] as $row)
                                        <tr><td>{{ $row['name'] }}</td><td>{{ $row['kind'] }}</td><td class="monto">{{ $row['count'] }}</td><td class="monto">{{ \App\Support\Money::format($row['amount']) }}</td></tr>
                                    @endforeach
                                </tbody>
                                <tfoot><tr><th colspan="3">Total</th><td class="monto">{{ \App\Support\Money::format($report['total']) }}</td></tr></tfoot>
                            </table>
                        </div>
                    </section>
                @endif
                <section class="panel grafico" aria-labelledby="titulo-serie">
                    <h2 id="titulo-serie">Ingresos {{ $report['granularity'] === 'day' ? 'por día' : 'por mes' }}</h2>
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
                    <div class="tabla-contenedor">
                        <table class="tabla-reporte">
                            <caption class="solo-lectores">Ingresos {{ $report['granularity'] === 'day' ? 'por día' : 'por mes' }}</caption>
                            <thead><tr><th>{{ $report['granularity'] === 'day' ? 'Día' : 'Mes' }}</th><th class="monto">Monto</th></tr></thead>
                            <tbody>
                                @foreach ($report['series'] as $row)
                                    <tr><td>{{ $row['label'] }}</td><td class="monto">{{ \App\Support\Money::format($row['amount']) }}</td></tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr><th>Total</th><td class="monto">{{ \App\Support\Money::format($report['total']) }}</td></tr></tfoot>
                        </table>
                    </div>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
