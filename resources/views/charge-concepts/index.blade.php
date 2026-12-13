<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Conceptos de cobro | Tesorería IHER</title>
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
                    <a class="lateral-enlace" href="{{ route('reports.index') }}"><span class="icono icono-reportes" aria-hidden="true"></span>Reportes</a>
                @endcanany
                @can('catalogs.manage')
                    <a class="lateral-enlace" href="{{ route('catalogs.home') }}"><span class="icono icono-academico" aria-hidden="true"></span>Organización académica</a>
                @endcan
                @can('academic-results.manage')
                    <a class="lateral-enlace" href="{{ route('year-closing.index') }}"><span class="icono icono-cierre-anio" aria-hidden="true"></span>Cierre de año</a>
                @endcan
                @can('fees.manage')
                    <a class="lateral-enlace activo" href="{{ route('charge-concepts.index') }}" aria-current="page"><span class="icono icono-conceptos" aria-hidden="true"></span>Conceptos de cobro</a>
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
                    <span class="encabezado-icono"><span class="icono icono-conceptos" aria-hidden="true"></span></span>
                    <div>
                        <h1>Conceptos de cobro</h1>
                        <p>Rubros que se cobran a los estudiantes.</p>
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
                <section class="panel" aria-label="Listado de conceptos de cobro">
                    <div class="herramientas">
                        <a class="boton boton-secundario" href="{{ route('fees.index') }}"><span class="icono icono-tarifas" aria-hidden="true"></span>Tarifas</a>
                        <a class="boton boton-principal" href="{{ route('charge-concepts.create') }}"><span class="icono icono-mas" aria-hidden="true"></span>Crear concepto de cobro</a>
                    </div>
                    <div class="tabla-contenedor">
                        <table>
                            <thead><tr><th>Nombre</th><th>Tipo</th><th>Precio al público y uso</th><th>Estado</th><th class="columna-acciones">Acciones</th></tr></thead>
                            <tbody>
                                @forelse ($chargeConcepts as $chargeConcept)
                                    <tr>
                                        <td>{{ $chargeConcept->name }}</td>
                                        <td>{{ $chargeConcept->kind->value }}</td>
                                        <td>{{ $chargeConcept->public_price === null ? '—' : \App\Support\Money::format($chargeConcept->public_price).' · '.$chargeConcept->public_use?->value }}</td>
                                        <td><span class="insignia {{ $chargeConcept->is_active ? 'insignia-verde' : 'insignia-gris' }}">{{ $chargeConcept->is_active ? 'Activo' : 'Inactivo' }}</span></td>
                                        <td class="celda-acciones acciones-en-linea">
                                            <a class="boton boton-icono" href="{{ route('charge-concepts.edit', $chargeConcept) }}" title="Editar" aria-label="Editar"><span class="icono icono-editar" aria-hidden="true"></span><span class="solo-lectores">Editar</span></a>
                                            @if ($chargeConcept->is_active)
                                                <form method="POST" action="{{ route('charge-concepts.deactivate', $chargeConcept) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button class="boton boton-secundario" type="submit">Desactivar</button>
                                                </form>
                                            @else
                                                <form method="POST" action="{{ route('charge-concepts.activate', $chargeConcept) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button class="boton boton-secundario" type="submit">Reactivar</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5">No hay conceptos de cobro registrados.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
