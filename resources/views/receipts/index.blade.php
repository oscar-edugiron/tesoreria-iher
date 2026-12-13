<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recibos | Tesorería IHER</title>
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
                    <a class="lateral-enlace activo" href="{{ route('receipts.index') }}" aria-current="page"><span class="icono icono-recibos" aria-hidden="true"></span>Recibos</a>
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
                    <a class="lateral-enlace" href="{{ route('reports.index') }}"><span class="icono icono-reportes" aria-hidden="true"></span>Reportes</a>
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
                @can('dashboard.view')
                    <a class="enlace-volver" href="{{ route('dashboard') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver al panel</a>
                @endcan
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-recibos" aria-hidden="true"></span></span>
                    <div>
                        <h1>Recibos</h1>
                        <p>Consulte los recibos emitidos.</p>
                    </div>
                </div>
                @if ($errors->any())
                    <div class="error" role="alert">
                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif
                <section class="panel" aria-label="Listado de recibos">
                    <div class="herramientas">
                        <form method="GET" action="{{ route('receipts.index') }}" class="herramientas-formulario">
                            <div class="campo-icono">
                                <label class="solo-lectores" for="search">Buscar por número de recibo, DNI o nombre del estudiante</label>
                                <span class="icono icono-buscar" aria-hidden="true"></span>
                                <input id="search" type="search" name="search" value="{{ $search }}" maxlength="100" placeholder="Buscar por número, DNI o nombre...">
                            </div>
                            <div class="filtro">
                                <label for="from">Fecha inicial</label>
                                <input id="from" type="date" name="from" value="{{ $filters['from'] }}">
                            </div>
                            <div class="filtro">
                                <label for="to">Fecha final</label>
                                <input id="to" type="date" name="to" value="{{ $filters['to'] }}">
                            </div>
                            <div class="filtro">
                                <label for="status">Estado</label>
                                <select id="status" name="status">
                                    <option value="">Todos</option>
                                    <option value="Emitido" @selected($filters['status'] === 'Emitido')>Emitido</option>
                                    <option value="Anulado" @selected($filters['status'] === 'Anulado')>Anulado</option>
                                </select>
                            </div>
                            @if ($canFilterCashier)
                                <div class="filtro">
                                    <label for="cashier">Cajero</label>
                                    <select id="cashier" name="cashier">
                                        <option value="">Todos</option>
                                        @foreach ($cashiers as $cashier)
                                            <option value="{{ $cashier['id'] }}" @selected($filters['cashier'] === $cashier['id'])>{{ $cashier['name'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <button class="boton boton-secundario" type="submit"><span class="icono icono-filtro" aria-hidden="true"></span>Buscar</button>
                        </form>
                        @can('sales.create')
                            <a class="boton boton-principal" href="{{ route('public-sales.create') }}"><span class="icono icono-recibos" aria-hidden="true"></span>Venta a consumidor final</a>
                        @endcan
                        @can('document-requests.view')
                            <a class="boton boton-secundario" href="{{ route('document-requests.index') }}"><span class="icono icono-recibos" aria-hidden="true"></span>Certificaciones</a>
                        @endcan
                        @if ($canExport)
                            <a class="boton boton-secundario" href="{{ route('receipts.report', request()->except('page')) }}"><span class="icono icono-imprimir" aria-hidden="true"></span>Imprimir / Guardar PDF</a>
                        @endif
                    </div>
                    <div class="tabla-contenedor">
                        <table>
                            <thead><tr><th>Número</th><th>Fecha</th><th>Estudiante o cliente</th><th class="monto">Total</th><th>Forma de pago</th><th>Estado</th><th class="columna-acciones">Acciones</th></tr></thead>
                            <tbody>
                                @forelse ($receipts as $receipt)
                                    <tr>
                                        <td>{{ $receipt->formatted_number }}</td>
                                        <td>{{ $receipt->issued_at->format('d/m/Y H:i') }}</td>
                                        <td>{{ $receipt->student_name }}</td>
                                        <td class="monto">{{ $receipt->formatted_total }}</td>
                                        <td>{{ $receipt->payment_method->value }}</td>
                                        <td>
                                            <span class="insignia {{ $receipt->isVoided() ? 'insignia-roja' : 'insignia-verde' }}">{{ $receipt->status->value }}</span>
                                            @if ($receipt->isVoided())
                                                <span class="celda-detalle">Anulado por {{ $receipt->voided_by_name }} el {{ $receipt->voided_at?->format('d/m/Y H:i') }}. Motivo: {{ $receipt->void_reason }}</span>
                                            @endif
                                        </td>
                                        <td class="celda-acciones">
                                            <a class="boton boton-icono" href="{{ route('receipts.show', $receipt) }}" title="Ver" aria-label="Ver"><span class="icono icono-ver" aria-hidden="true"></span><span class="solo-lectores">Ver</span></a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7">No se encontraron recibos.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="tabla-contenedor">
                        <table class="tabla-reporte" aria-label="Totales del listado">
                            <thead><tr><th>Totales de todos los recibos filtrados</th><th class="monto">Cantidad</th><th class="monto">Total</th></tr></thead>
                            <tbody>
                                <tr><td>Emitidos</td><td class="monto">{{ $totals['issuedCount'] }}</td><td class="monto">{{ \App\Support\Money::format($totals['issuedTotal']) }}</td></tr>
                                <tr><td>Anulados</td><td class="monto">{{ $totals['voidedCount'] }}</td><td class="monto">{{ \App\Support\Money::format($totals['voidedTotal']) }}</td></tr>
                            </tbody>
                            <tfoot><tr><th colspan="2">Ingreso neto (total emitido)</th><td class="monto">{{ \App\Support\Money::format($totals['net']) }}</td></tr></tfoot>
                        </table>
                    </div>
                    <div class="paginacion">
                        <nav aria-label="Paginación">
                            @if ($receipts->previousPageUrl())
                                <a href="{{ $receipts->previousPageUrl() }}">Anterior</a>
                            @endif
                            <span>Página {{ $receipts->currentPage() }} de {{ $receipts->lastPage() }}</span>
                            @if ($receipts->nextPageUrl())
                                <a href="{{ $receipts->nextPageUrl() }}">Siguiente</a>
                            @endif
                        </nav>
                    </div>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
