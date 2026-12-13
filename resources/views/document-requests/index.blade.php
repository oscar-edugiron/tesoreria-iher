<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Certificaciones | Tesorería IHER</title>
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
                    <a class="lateral-enlace activo" href="{{ route('document-requests.index') }}" aria-current="page"><span class="icono icono-matricular" aria-hidden="true"></span>Certificaciones</a>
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
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-recibos" aria-hidden="true"></span></span>
                    <div>
                        <h1>Certificaciones</h1>
                        <p>Solicitudes de documentos de estudiantes y exestudiantes, con su cobro y su estado de verificación.</p>
                    </div>
                </div>
                @if (session('status'))
                    <p class="exito" role="status">{{ session('status') }}</p>
                @endif
                @if ($errors->any())
                    <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                <section class="panel" aria-label="Listado de solicitudes">
                    <div class="herramientas">
                        <form method="GET" action="{{ route('document-requests.index') }}" class="herramientas-formulario">
                            <div class="campo-icono">
                                <label class="solo-lectores" for="search">Buscar por nombre, DNI o número de recibo</label>
                                <span class="icono icono-buscar" aria-hidden="true"></span>
                                <input id="search" type="search" name="search" value="{{ $search }}" maxlength="100" placeholder="Buscar por nombre, DNI o número de recibo...">
                            </div>
                            <div class="filtro">
                                <label for="status">Estado</label>
                                <select id="status" name="status">
                                    <option value="">Todos</option>
                                    @foreach ($statuses as $option)
                                        <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->value }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button class="boton boton-secundario" type="submit"><span class="icono icono-filtro" aria-hidden="true"></span>Buscar</button>
                        </form>
                        @can('document-requests.create')
                            <a class="boton boton-principal" href="{{ route('document-requests.create') }}"><span class="icono icono-mas" aria-hidden="true"></span>Registrar certificación</a>
                        @endcan
                    </div>
                    <div class="tabla-contenedor">
                        <table>
                            <thead><tr><th>Fecha</th><th>Persona</th><th>DNI</th><th>Documento</th><th>Recibo</th><th>Estado</th><th class="columna-acciones">Acciones</th></tr></thead>
                            <tbody>
                                @forelse ($requests as $documentRequest)
                                    <tr>
                                        <td>{{ $documentRequest->created_at->format('d/m/Y H:i') }}</td>
                                        <td>{{ $documentRequest->student->first_names }} {{ $documentRequest->student->last_names }}</td>
                                        <td>{{ $documentRequest->student->formatted_dni ?? 'Sin DNI' }}</td>
                                        <td>{{ $documentRequest->chargeConcept->name }}</td>
                                        <td>{{ $documentRequest->receipt->formatted_number }}@if ($documentRequest->receipt->isVoided()) <span class="insignia insignia-roja">Anulado</span>@endif</td>
                                        <td><span class="insignia {{ $documentRequest->status->badgeClass() }}">{{ $documentRequest->status->value }}</span></td>
                                        <td class="celda-acciones">
                                            <a class="boton boton-icono" href="{{ route('document-requests.show', $documentRequest) }}" title="Ver" aria-label="Ver"><span class="icono icono-ver" aria-hidden="true"></span><span class="solo-lectores">Ver</span></a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td class="tabla-vacia" colspan="7">No se encontraron solicitudes.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="paginacion">
                        <p>Mostrando {{ $requests->firstItem() ?? 0 }} a {{ $requests->lastItem() ?? 0 }} de {{ $requests->total() }} {{ $requests->total() === 1 ? 'solicitud' : 'solicitudes' }}</p>
                        <nav aria-label="Paginación">
                            @if ($requests->previousPageUrl())
                                <a href="{{ $requests->previousPageUrl() }}">Anterior</a>
                            @endif
                            <span>Página {{ $requests->currentPage() }} de {{ $requests->lastPage() }}</span>
                            @if ($requests->nextPageUrl())
                                <a href="{{ $requests->nextPageUrl() }}">Siguiente</a>
                            @endif
                        </nav>
                    </div>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
