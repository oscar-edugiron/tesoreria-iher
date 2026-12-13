<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ingresos por concepto | Tesorería IHER</title>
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
                    <span class="encabezado-icono"><span class="icono icono-conceptos" aria-hidden="true"></span></span>
                    <div>
                        <h1>Ingresos por concepto</h1>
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
                    <form class="filtros-reporte" method="GET" action="{{ route('reports.concepts') }}">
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
                        <a class="boton boton-secundario" href="{{ route('reports.concepts.print', ['from' => $filters['from'], 'to' => $filters['to']]) }}"><span class="icono icono-imprimir" aria-hidden="true"></span>Imprimir / Guardar PDF</a>
                    </div>
                @endif
                <section class="panel" aria-labelledby="titulo-conceptos">
                    <h2 id="titulo-conceptos">Ingresos por concepto</h2>
                    @if ($report['subsedeCount'] > 0)
                        <p>Recibos: {{ \App\Support\Money::format($report['receiptsTotal']) }} · Aportes de subsedes: {{ \App\Support\Money::format($report['subsedeTotal']) }}</p>
                    @endif
                    @if ($report['rows'] === [])
                        <p class="grafico-vacio">No hay ingresos en este período.</p>
                    @else
                        <div class="tabla-contenedor">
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
                        </div>
                        @if ($report['monthly'] !== [])
                            <h3 class="reporte-subtitulo">Mensualidades por mes</h3>
                            <div class="tabla-contenedor">
                                <table class="tabla-reporte">
                                    <thead><tr><th>Mes</th><th class="monto">Pagos</th><th class="monto">Monto</th></tr></thead>
                                    <tbody>
                                        @foreach ($report['monthly'] as $row)
                                            <tr><td>{{ ucfirst($row['name']) }}</td><td class="monto">{{ $row['count'] }}</td><td class="monto">{{ \App\Support\Money::format($row['amount']) }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    @endif
                </section>
            </main>
        </div>
    </div>
</body>
</html>
