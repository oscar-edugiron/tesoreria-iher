<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entregas de subsedes | Tesorería IHER</title>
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
                    <a class="lateral-enlace activo" href="{{ route('subsedes.home') }}" aria-current="page"><span class="icono icono-subsedes" aria-hidden="true"></span>Subsedes</a>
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
                <a class="enlace-volver" href="{{ route('subsedes.home') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a subsedes</a>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-subsedes" aria-hidden="true"></span></span>
                    <div>
                        <h1>Entregas de subsedes</h1>
                        <p>Dinero entregado por las subsedes a la sede.</p>
                    </div>
                </div>
                @if (session('status'))
                    <p class="exito" role="status">{{ session('status') }}</p>
                @endif
                @if ($errors->any())
                    <div class="error" role="alert">
                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif
                <section class="panel" aria-label="Listado de entregas">
                    <div class="herramientas">
                        <form method="GET" action="{{ route('subsede-contributions.index') }}" class="herramientas-formulario">
                            <div class="filtro">
                                <label for="subsede_id">Subsede</label>
                                <select id="subsede_id" name="subsede_id">
                                    <option value="">Todas</option>
                                    @foreach ($subsedes as $subsede)
                                        <option value="{{ $subsede->id }}" @selected($filters['subsede'] === $subsede->id)>{{ $subsede->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="filtro">
                                <label for="academic_year_id">Año</label>
                                <select id="academic_year_id" name="academic_year_id">
                                    <option value="">Todos</option>
                                    @foreach ($years as $year)
                                        <option value="{{ $year->id }}" @selected($filters['year'] === $year->id)>{{ $year->year }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="filtro">
                                <label for="concept">Concepto</label>
                                <select id="concept" name="concept">
                                    <option value="">Todos</option>
                                    @foreach ($concepts as $concept)
                                        <option value="{{ $concept->value }}" @selected($filters['concept'] === $concept->value)>{{ $concept->value }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="filtro">
                                <label for="status">Estado</label>
                                <select id="status" name="status">
                                    <option value="">Todos</option>
                                    <option value="Emitido" @selected($filters['status'] === 'Emitido')>Emitido</option>
                                    <option value="Anulado" @selected($filters['status'] === 'Anulado')>Anulado</option>
                                </select>
                            </div>
                            <div class="filtro">
                                <label for="from">Fecha inicial</label>
                                <input id="from" type="date" name="from" value="{{ $filters['from'] }}">
                            </div>
                            <div class="filtro">
                                <label for="to">Fecha final</label>
                                <input id="to" type="date" name="to" value="{{ $filters['to'] }}">
                            </div>
                            <button class="boton boton-secundario" type="submit"><span class="icono icono-filtro" aria-hidden="true"></span>Filtrar</button>
                        </form>
                        @if ($canCreate)
                            <a class="boton boton-principal" href="{{ route('subsede-contributions.create') }}"><span class="icono icono-mas" aria-hidden="true"></span>Registrar entrega</a>
                        @endif
                    </div>
                    <div class="tabla-contenedor">
                        <table>
                            <thead><tr><th>Número</th><th>Fecha</th><th>Subsede</th><th>Año</th><th>Concepto</th><th>Meses</th><th class="monto">Estudiantes</th><th class="monto">Monto</th><th>Estado</th><th class="columna-acciones">Acciones</th></tr></thead>
                            <tbody>
                                @forelse ($contributions as $contribution)
                                    <tr>
                                        <td>{{ $contribution->formatted_number }}</td>
                                        <td>{{ $contribution->received_at->format('d/m/Y H:i') }}</td>
                                        <td>{{ $contribution->subsede_name }}</td>
                                        <td>{{ $contribution->academicYear?->year }}</td>
                                        <td>{{ $contribution->concept->value }}</td>
                                        <td>{{ $contribution->month_names === [] ? '—' : implode(', ', $contribution->month_names) }}</td>
                                        <td class="monto">{{ $contribution->students_count }}</td>
                                        <td class="monto">{{ $contribution->formatted_amount }}</td>
                                        <td>
                                            <span class="insignia {{ $contribution->isVoided() ? 'insignia-roja' : 'insignia-verde' }}">{{ $contribution->status->value }}</span>
                                            @if ($contribution->isVoided())
                                                <span class="celda-detalle">Anulada por {{ $contribution->voided_by_name }} el {{ $contribution->voided_at?->format('d/m/Y H:i') }}. Motivo: {{ $contribution->void_reason }}</span>
                                            @endif
                                        </td>
                                        <td class="celda-acciones">
                                            <a class="boton boton-icono" href="{{ route('subsede-contributions.show', $contribution) }}" title="Ver" aria-label="Ver"><span class="icono icono-ver" aria-hidden="true"></span><span class="solo-lectores">Ver</span></a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="10">No se encontraron entregas.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="tabla-contenedor">
                        <table class="tabla-reporte" aria-label="Totales del listado">
                            <thead><tr><th>Totales de todas las entregas filtradas</th><th class="monto">Cantidad</th><th class="monto">Monto</th></tr></thead>
                            <tbody>
                                <tr><td>Emitidas</td><td class="monto">{{ $totals['issuedCount'] }}</td><td class="monto">{{ \App\Support\Money::format($totals['issuedTotal']) }}</td></tr>
                                <tr><td>Anuladas</td><td class="monto">{{ $totals['voidedCount'] }}</td><td class="monto">{{ \App\Support\Money::format($totals['voidedTotal']) }}</td></tr>
                            </tbody>
                            <tfoot><tr><th colspan="2">Total emitido</th><td class="monto">{{ \App\Support\Money::format($totals['issuedTotal']) }}</td></tr></tfoot>
                        </table>
                    </div>
                    <div class="paginacion">
                        <nav aria-label="Paginación">
                            @if ($contributions->previousPageUrl())
                                <a href="{{ $contributions->previousPageUrl() }}">Anterior</a>
                            @endif
                            <span>Página {{ $contributions->currentPage() }} de {{ $contributions->lastPage() }}</span>
                            @if ($contributions->nextPageUrl())
                                <a href="{{ $contributions->nextPageUrl() }}">Siguiente</a>
                            @endif
                        </nav>
                    </div>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
