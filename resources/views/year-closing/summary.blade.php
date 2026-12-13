<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Resumen del año {{ $year->year }} | Tesorería IHER</title>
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
                    <a class="lateral-enlace activo" href="{{ route('year-closing.index') }}" aria-current="page"><span class="icono icono-cierre-anio" aria-hidden="true"></span>Cierre de año</a>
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
                <a class="enlace-volver" href="{{ route('year-closing.index') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a cierre de año</a>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-cierre-anio" aria-hidden="true"></span></span>
                    <div>
                        <h1>Resumen del año {{ $year->year }}</h1>
                        <p>Resultado académico de las matrículas del año, en total y por grado.</p>
                    </div>
                </div>
                @php
                    $currentStep = 1;
                @endphp
                <nav class="pasos-cierre no-imprimir" aria-label="Pasos del cierre del año {{ $year->year }}">
                    <ol>
                        @foreach ($steps as $step)
                            @php
                                $stepUrl = match ($step['key']) {
                                    'results' => auth()->user()->can('academic-results.manage') ? route('year-closing.results', $year) : null,
                                    'proposals' => auth()->user()->canAny(['enrollment-transition.prepare', 'enrollment-transition.confirm']) ? route('year-closing.proposals', $year) : null,
                                    'confirm' => auth()->user()->canAny(['enrollment-transition.prepare', 'enrollment-transition.confirm']) ? route('year-closing.proposals', ['academicYear' => $year, 'status' => 'Propuesta']) : null,
                                    default => auth()->user()->can('academic-results.manage') ? ($year->resultsAreClosed() ? route('year-closing.reopen.form', $year) : route('year-closing.close.form', $year)) : null,
                                };
                            @endphp
                            <li>
                                <a class="pasos-cierre-enlace {{ $step['status'] === 'done' ? 'paso-hecho' : ($step['status'] === 'muted' ? 'paso-atenuado' : '') }} {{ $currentStep === $step['number'] ? 'paso-marcado' : '' }}" @if ($stepUrl) href="{{ $stepUrl }}" @endif @if ($currentStep === $step['number']) aria-current="step" @endif>
                                    <span class="paso-numero" aria-hidden="true">{{ $step['status'] === 'done' ? '✓' : $step['number'] }}</span>
                                    <span><strong>{{ $step['title'] }}</strong><small>{{ $step['key'] === 'close' ? ($year->resultsAreClosed() ? 'Cerrados' : 'Abiertos') : $step['done'].' de '.$step['total'] }}</small></span>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </nav>
                @if ($year->resultsAreClosed())
                    <p class="aviso">Los resultados de este año están cerrados.</p>
                @endif
                <div class="tablero-cifras">
                    <div class="tarjeta-cifra tarjeta-cifra-amarilla">
                        <span class="tarjeta-cifra-numero">{{ $totals['advancing'] }}</span>
                        <span class="tarjeta-cifra-etiqueta">Aprobados que avanzan</span>
                    </div>
                    <div class="tarjeta-cifra">
                        <span class="tarjeta-cifra-numero">{{ $totals['graduated'] }}</span>
                        <span class="tarjeta-cifra-etiqueta">Egresados</span>
                    </div>
                    <div class="tarjeta-cifra">
                        <span class="tarjeta-cifra-numero">{{ $totals['approved_without_rule'] }}</span>
                        <span class="tarjeta-cifra-etiqueta">Aprobados en grado sin regla</span>
                    </div>
                    <div class="tarjeta-cifra">
                        <span class="tarjeta-cifra-numero">{{ $totals['failed'] }}</span>
                        <span class="tarjeta-cifra-etiqueta">Reprobados</span>
                    </div>
                    <div class="tarjeta-cifra">
                        <span class="tarjeta-cifra-numero">{{ $totals['withdrawn'] }}</span>
                        <span class="tarjeta-cifra-etiqueta">Retirados</span>
                    </div>
                    <div class="tarjeta-cifra tarjeta-cifra-oscura">
                        <span class="tarjeta-cifra-numero">{{ $totals['pending'] }}</span>
                        <span class="tarjeta-cifra-etiqueta">Pendientes</span>
                        <span class="tarjeta-cifra-detalle">Total de matrículas: {{ $totals['total'] }}</span>
                    </div>
                </div>
                @if ($totals['approved_without_rule'] > 0)
                    <p class="aviso">Hay aprobados en grados sin regla: configure el grado siguiente o el último grado en Organización académica.</p>
                @endif
                <section class="panel" aria-labelledby="titulo-por-grado">
                    <h2 id="titulo-por-grado">Por grado</h2>
                    @if ($grades === [])
                        <p class="grafico-vacio">No hay matrículas en este año.</p>
                    @else
                        <div class="tabla-contenedor">
                            <table class="tabla-reporte">
                                <thead>
                                    <tr><th>Grado</th><th>Avanzan</th><th>Egresados</th><th>Sin regla</th><th>Reprobados</th><th>Retirados</th><th>Pendientes</th><th>Total</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($grades as $grade)
                                        <tr>
                                            <td>{{ $grade['name'] }}</td>
                                            <td>{{ $grade['advancing'] }}</td>
                                            <td>{{ $grade['graduated'] }}</td>
                                            <td>{{ $grade['approved_without_rule'] }}</td>
                                            <td>{{ $grade['failed'] }}</td>
                                            <td>{{ $grade['withdrawn'] }}</td>
                                            <td>{{ $grade['pending'] }}</td>
                                            <td>{{ $grade['total'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <th>Total</th>
                                        <th>{{ $totals['advancing'] }}</th>
                                        <th>{{ $totals['graduated'] }}</th>
                                        <th>{{ $totals['approved_without_rule'] }}</th>
                                        <th>{{ $totals['failed'] }}</th>
                                        <th>{{ $totals['withdrawn'] }}</th>
                                        <th>{{ $totals['pending'] }}</th>
                                        <th>{{ $totals['total'] }}</th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    @endif
                </section>
                <section class="panel" aria-labelledby="titulo-egresados">
                    <h2 id="titulo-egresados">Egresados por carrera</h2>
                    @if ($graduates_by_career === [])
                        <p class="grafico-vacio">No hay egresados en este año.</p>
                    @else
                        <div class="tabla-contenedor">
                            <table class="tabla-reporte">
                                <thead><tr><th>Carrera · Grado</th><th>Egresados</th></tr></thead>
                                <tbody>
                                    @foreach ($graduates_by_career as $row)
                                        <tr>
                                            <td>{{ $row['career'] }} · {{ $row['grade'] }}</td>
                                            <td>{{ $row['total'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot><tr><th>Total</th><th>{{ $totals['graduated'] }}</th></tr></tfoot>
                            </table>
                        </div>
                    @endif
                </section>
                <div class="acciones">
                    <a class="boton boton-secundario" href="{{ route('year-closing.results', $year) }}"><span class="icono icono-matricular" aria-hidden="true"></span>Registrar resultados</a>
                    @can('enrollment-transition.prepare')
                        <a class="boton boton-secundario" href="{{ route('year-closing.prepare.form', $year) }}"><span class="icono icono-matricular" aria-hidden="true"></span>Generar prematrícula</a>
                    @endcan
                    @canany(['enrollment-transition.prepare', 'enrollment-transition.confirm'])
                        <a class="boton boton-secundario" href="{{ route('year-closing.proposals', $year) }}"><span class="icono icono-estudiantes" aria-hidden="true"></span>Prematrícula</a>
                    @endcanany
                </div>
            </main>
        </div>
    </div>
</body>
</html>
