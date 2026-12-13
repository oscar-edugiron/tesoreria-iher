<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Generar cargos | Tesorería IHER</title>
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
                    <a class="lateral-enlace activo" href="{{ route('students.index') }}" aria-current="page"><span class="icono icono-estudiantes" aria-hidden="true"></span>Estudiantes</a>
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
                <a class="enlace-volver" href="{{ route('students.show', $student) }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a la ficha</a>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-cuenta" aria-hidden="true"></span></span>
                    <div>
                        <h1>Generar cargos</h1>
                        <p>Revise los cargos previstos para esta matrícula.</p>
                    </div>
                </div>
                <section class="panel" aria-label="Datos de la matrícula">
                    <dl class="ficha ficha-doble">
                        <div><dt>Estudiante</dt><dd>{{ $student->first_names }} {{ $student->last_names }}</dd></div>
                        <div><dt>Año académico</dt><dd>{{ $enrollment->academicYear->year }}</dd></div>
                        <div><dt>Grado</dt><dd>{{ $enrollment->grade->name }}</dd></div>
                        <div><dt>Carrera</dt><dd>{{ $enrollment->career?->name ?? 'Sin carrera' }}</dd></div>
                    </dl>
                </section>
                @if (count($messages) > 0)
                    <div class="error" role="alert">
                        <p>No se pueden generar los cargos.</p>
                        @foreach ($messages as $message)
                            <p>{{ $message }}</p>
                        @endforeach
                    </div>
                @endif
                @if ($plan->isUpToDate())
                    <p class="aviso" role="status">Los cargos de esta matrícula ya estaban generados.</p>
                @endif
                @if (count($plan->items) > 0)
                    <section class="panel" aria-label="Cargos previstos">
                        <div class="tabla-contenedor">
                            <table>
                                <thead><tr><th>Cargo</th><th class="monto">Monto</th><th>Estado</th></tr></thead>
                                <tbody>
                                    @foreach ($plan->items as $item)
                                        <tr>
                                            <td>{{ $item->description }}</td>
                                            <td class="monto">{{ $item->formattedAmount() }}</td>
                                            <td><span class="insignia {{ $item->exists ? 'insignia-gris' : 'insignia-amarilla' }}">{{ $item->exists ? 'Ya generado' : 'Se creará' }}</span></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if ($plan->hasPending())
                            <p class="total-destacado"><strong>Total a generar: {{ $plan->formattedPendingTotal() }}</strong></p>
                        @endif
                    </section>
                @endif
                <div class="acciones">
                    @if ($plan->canGenerate())
                        <form method="POST" action="{{ route('enrollments.charges.generate', $enrollment) }}">
                            @csrf
                            <button class="boton boton-principal" type="submit">Generar cargos</button>
                        </form>
                    @endif
                    <a class="boton boton-secundario" href="{{ route('students.show', $student) }}">Cancelar</a>
                </div>
            </main>
        </div>
    </div>
</body>
</html>
