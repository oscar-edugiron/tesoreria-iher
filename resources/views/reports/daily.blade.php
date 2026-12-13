<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ingresos diarios | Tesorería IHER</title>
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
                    <span class="encabezado-icono"><span class="icono icono-reloj" aria-hidden="true"></span></span>
                    <div>
                        <h1>Ingresos diarios</h1>
                        <p>Recibos emitidos el {{ $filters['dateLabel'] }}.</p>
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
                    <form class="filtros-reporte" method="GET" action="{{ route('reports.daily') }}">
                        <div class="filtro">
                            <label for="date">Fecha</label>
                            <input id="date" type="date" name="date" value="{{ $filters['date'] }}" max="{{ now()->format('Y-m-d') }}">
                        </div>
                        @if ($canFilterCashier)
                            <div class="filtro">
                                <label for="cashier">Cajero</label>
                                <select id="cashier" name="cashier">
                                    <option value="">Todos</option>
                                    @foreach ($cashiers as $cashier)
                                        <option value="{{ $cashier['id'] }}" @selected((string) $filters['cashier'] === (string) $cashier['id'])>{{ $cashier['name'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <button class="boton boton-secundario" type="submit"><span class="icono icono-filtro" aria-hidden="true"></span>Ver reporte</button>
                    </form>
                </section>
                @unless ($canFilterCashier)
                    <p class="aviso">Este reporte muestra solo los recibos cobrados por su usuario.</p>
                @endunless
                @if ($canExport)
                    <div class="reporte-acciones">
                        <a class="boton boton-secundario" href="{{ route('reports.daily.print', array_filter(['date' => $filters['date'], 'cashier' => $filters['cashier']])) }}"><span class="icono icono-imprimir" aria-hidden="true"></span>Imprimir / Guardar PDF</a>
                    </div>
                @endif
                <div class="tablero-cifras">
                    <div class="tarjeta-cifra tarjeta-cifra-amarilla">
                        <span class="tarjeta-cifra-numero">{{ \App\Support\Money::format($report['total']) }}</span>
                        <span class="tarjeta-cifra-etiqueta">Total cobrado</span>
                        <span class="tarjeta-cifra-detalle">{{ $filters['dateLabel'] }}</span>
                    </div>
                    <div class="tarjeta-cifra tarjeta-cifra-oscura">
                        <span class="tarjeta-cifra-numero">{{ \App\Support\Money::format($report['subsedeTotal']) }}</span>
                        <span class="tarjeta-cifra-etiqueta">Aportes de subsedes</span>
                        <span class="tarjeta-cifra-detalle">Recibos: {{ \App\Support\Money::format($report['receiptsTotal']) }}</span>
                    </div>
                    <div class="tarjeta-cifra tarjeta-cifra-oscura">
                        <span class="tarjeta-cifra-numero">{{ $report['count'] }}</span>
                        <span class="tarjeta-cifra-etiqueta">Recibos válidos</span>
                    </div>
                </div>
                <section class="panel" aria-labelledby="titulo-recibos">
                    <h2 id="titulo-recibos">Recibos emitidos</h2>
                    @if ($report['receipts'] === [])
                        <p class="grafico-vacio">No hay recibos en esta fecha.</p>
                    @else
                        <div class="tabla-contenedor">
                            <table class="tabla-reporte">
                                <thead><tr><th>Recibo</th><th>Hora</th><th>Estudiante o cliente</th><th>Conceptos pagados</th><th>Forma de pago</th><th>Cajero</th><th class="monto">Total</th></tr></thead>
                                <tbody>
                                    @foreach ($report['receipts'] as $receipt)
                                        <tr>
                                            <td><a href="{{ route('receipts.show', $receipt['id']) }}">{{ $receipt['number'] }}</a></td>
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
                        </div>
                    @endif
                    @if ($report['byCashier'] !== [])
                        <h3 class="reporte-subtitulo">Subtotal por cajero</h3>
                        <div class="tabla-contenedor">
                            <table class="tabla-reporte">
                                <thead><tr><th>Cajero</th><th class="monto">Recibos y entregas</th><th class="monto">Total</th></tr></thead>
                                <tbody>
                                    @foreach ($report['byCashier'] as $row)
                                        <tr><td>{{ $row['name'] }}</td><td class="monto">{{ $row['count'] }}</td><td class="monto">{{ \App\Support\Money::format($row['total']) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <h3 class="reporte-subtitulo">Subtotal por forma de pago</h3>
                        <div class="tabla-contenedor">
                            <table class="tabla-reporte">
                                <thead><tr><th>Forma de pago</th><th class="monto">Recibos y entregas</th><th class="monto">Total</th></tr></thead>
                                <tbody>
                                    @foreach ($report['byMethod'] as $row)
                                        <tr><td>{{ $row['method'] }}</td><td class="monto">{{ $row['count'] }}</td><td class="monto">{{ \App\Support\Money::format($row['total']) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
                <section class="panel" aria-labelledby="titulo-subsedes">
                    <h2 id="titulo-subsedes">Aportes de subsedes</h2>
                    @if ($report['subsedes'] === [])
                        <p class="grafico-vacio">No hay entregas de subsedes en esta fecha.</p>
                    @else
                        <div class="tabla-contenedor">
                            <table class="tabla-reporte">
                                <thead><tr><th>Entrega</th><th>Hora</th><th>Subsede</th><th>Concepto</th><th>Meses</th><th class="monto">Estudiantes</th><th>Recibido por</th><th class="monto">Monto</th></tr></thead>
                                <tbody>
                                    @foreach ($report['subsedes'] as $contribution)
                                        <tr>
                                            <td>@can('subsede-contributions.view')<a href="{{ route('subsede-contributions.show', $contribution['id']) }}">{{ $contribution['number'] }}</a>@else{{ $contribution['number'] }}@endcan</td>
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
                        </div>
                    @endif
                    <h3 class="reporte-subtitulo">Entregas de subsedes anuladas de este día</h3>
                    <p>Registradas en esta fecha y anuladas después. No suman en el total.</p>
                    @if ($report['subsedesVoided'] === [])
                        <p class="grafico-vacio">No hay entregas anuladas de esta fecha.</p>
                    @else
                        <div class="tabla-contenedor">
                            <table class="tabla-reporte">
                                <thead><tr><th>Entrega</th><th>Subsede</th><th>Concepto</th><th class="monto">Monto</th><th>Anulada por</th><th>Fecha de anulación</th><th>Motivo</th></tr></thead>
                                <tbody>
                                    @foreach ($report['subsedesVoided'] as $contribution)
                                        <tr>
                                            <td>@can('subsede-contributions.view')<a href="{{ route('subsede-contributions.show', $contribution['id']) }}">{{ $contribution['number'] }}</a>@else{{ $contribution['number'] }}@endcan</td>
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
                        </div>
                    @endif
                </section>
                <section class="panel" aria-labelledby="titulo-anulados">
                    <h2 id="titulo-anulados">Recibos emitidos este día que fueron anulados</h2>
                    <p>Emitidos en esta fecha y anulados después. No suman en el total.</p>
                    @if ($report['voided'] === [])
                        <p class="grafico-vacio">No hay recibos anulados de esta fecha.</p>
                    @else
                        <div class="tabla-contenedor">
                            <table class="tabla-reporte">
                                <thead><tr><th>Recibo</th><th>Estudiante o cliente</th><th class="monto">Total</th><th>Anulado por</th><th>Fecha de anulación</th><th>Motivo</th></tr></thead>
                                <tbody>
                                    @foreach ($report['voided'] as $receipt)
                                        <tr>
                                            <td><a href="{{ route('receipts.show', $receipt['id']) }}">{{ $receipt['number'] }}</a></td>
                                            <td>{{ $receipt['student'] }}</td>
                                            <td class="monto">{{ \App\Support\Money::format($receipt['total']) }}</td>
                                            <td>{{ $receipt['voidedBy'] }}</td>
                                            <td>{{ $receipt['voidedAt'] }}</td>
                                            <td>{{ $receipt['reason'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
                <section class="panel" aria-labelledby="titulo-anulados-anteriores">
                    <h2 id="titulo-anulados-anteriores">Recibos de días anteriores anulados en esta fecha</h2>
                    <p>Emitidos antes de esta fecha y anulados en ella. No suman en el total ni restan de los días anteriores.</p>
                    @if ($report['voidedEarlier'] === [])
                        <p class="grafico-vacio">No hay recibos de días anteriores anulados en esta fecha.</p>
                    @else
                        <div class="tabla-contenedor">
                            <table class="tabla-reporte">
                                <thead><tr><th>Recibo</th><th>Fecha de emisión</th><th>Estudiante o cliente</th><th class="monto">Total</th><th>Anulado por</th><th>Motivo</th></tr></thead>
                                <tbody>
                                    @foreach ($report['voidedEarlier'] as $receipt)
                                        <tr>
                                            <td><a href="{{ route('receipts.show', $receipt['id']) }}">{{ $receipt['number'] }}</a></td>
                                            <td>{{ $receipt['issuedAt'] }}</td>
                                            <td>{{ $receipt['student'] }}</td>
                                            <td class="monto">{{ \App\Support\Money::format($receipt['total']) }}</td>
                                            <td>{{ $receipt['voidedBy'] }}</td>
                                            <td>{{ $receipt['reason'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </main>
        </div>
    </div>
</body>
</html>
