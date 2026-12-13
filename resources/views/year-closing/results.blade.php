<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Resultados del año {{ $year->year }} | Tesorería IHER</title>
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
                        <h1>Resultados del año {{ $year->year }}</h1>
                        <p>Registre si cada estudiante matriculado aprobó o reprobó. Los resultados no modifican cobros ni recibos.</p>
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
                @if ($closed)
                    <p class="aviso">Los resultados de este año están cerrados.</p>
                @endif
                <div class="cifras-cierre" aria-label="Cifras del año {{ $year->year }}">
                    <div class="cifra-cierre cifra-amarilla"><strong>{{ $totals['pending'] }}</strong><span>Pendientes</span></div>
                    <div class="cifra-cierre cifra-verde"><strong>{{ $totals['advancing'] + $totals['graduated'] + $totals['approved_without_rule'] }}</strong><span>Aprobados</span></div>
                    <div class="cifra-cierre cifra-roja"><strong>{{ $totals['failed'] }}</strong><span>Reprobados</span></div>
                    <div class="cifra-cierre"><strong>{{ $totals['withdrawn'] }}</strong><span>Retirados</span></div>
                </div>
                <section class="panel" aria-label="Filtros">
                    <form class="filtros-reporte" method="GET" action="{{ route('year-closing.results', $year) }}">
                        <div class="filtro">
                            <label for="grade_id">Grado</label>
                            <select id="grade_id" name="grade_id">
                                <option value="">Todos</option>
                                @foreach ($grades as $option)
                                    <option value="{{ $option->id }}" @selected($filters['grade'] === $option->id)>{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="filtro">
                            <label for="section_id">Sección</label>
                            <select id="section_id" name="section_id">
                                <option value="">Todas</option>
                                @foreach ($sections as $option)
                                    <option value="{{ $option->id }}" @selected($filters['section'] === $option->id)>{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button class="boton boton-secundario" type="submit"><span class="icono icono-filtro" aria-hidden="true"></span>Filtrar</button>
                        <a class="boton boton-secundario" href="{{ route('year-closing.summary', $year) }}"><span class="icono icono-reportes" aria-hidden="true"></span>Ver resumen</a>
                    </form>
                </section>
                @unless ($closed)
                    <section class="panel panel-bloque" aria-label="Aprobar pendientes en bloque">
                        <span class="panel-bloque-etiqueta">Acción en bloque</span>
                        @if ($pendingInFilter === 0)
                            <p>No hay estudiantes pendientes en este filtro.</p>
                        @else
                            <form method="POST" action="{{ route('year-closing.results.approve-pending', $year) }}">
                                @csrf
                                @if ($filterGrade !== null)
                                    <input type="hidden" name="grade_id" value="{{ $filterGrade->id }}">
                                @endif
                                @if ($filterSection !== null)
                                    <input type="hidden" name="section_id" value="{{ $filterSection->id }}">
                                @endif
                                <p><strong>Marcar como Aprobado a los {{ $pendingInFilter }} estudiantes pendientes de {{ $filterGrade !== null ? $filterGrade->name : 'todos los grados del año '.$year->year }}{{ $filterSection !== null ? ', sección '.$filterSection->name : '' }}</strong></p>
                                <p>Solo cambia a los que siguen pendientes; los que ya tienen resultado y los retirados no se tocan. Después corrija a mano a los reprobados.</p>
                                <div class="campo casilla">
                                    <input id="confirm_approve_pending" type="checkbox" name="confirm" value="1">
                                    <label for="confirm_approve_pending">Confirmo que deseo marcar como aprobados a los pendientes.</label>
                                </div>
                                <div class="acciones">
                                    <button class="boton boton-confirmar" type="submit"><span class="icono icono-ok" aria-hidden="true"></span>Marcar pendientes como aprobados</button>
                                </div>
                            </form>
                        @endif
                    </section>
                @endunless
                <section class="panel" aria-label="Matrículas del año">
                    @if ($enrollments->isEmpty())
                        <p class="grafico-vacio">No hay matrículas con estos filtros.</p>
                    @else
                        <form method="POST" action="{{ route('year-closing.results.update', array_filter(['academicYear' => $year, 'grade_id' => $filters['grade'], 'section_id' => $filters['section'], 'page' => $enrollments->currentPage() > 1 ? $enrollments->currentPage() : null])) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="row_count" value="{{ $closed ? 0 : $enrollments->filter(fn ($row) => $row->isEnrolled())->count() }}">
                            <div class="tabla-contenedor">
                                <table class="tabla-resultados">
                                    <thead>
                                        <tr><th>Estudiante</th><th>DNI</th><th>Grado</th><th>Carrera</th><th>Sección</th><th>Estado</th><th>Resultado</th><th>Observación</th></tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($enrollments as $enrollment)
                                            <tr>
                                                <td>{{ $enrollment->student->last_names }}, {{ $enrollment->student->first_names }}</td>
                                                <td>{{ $enrollment->student->dni ?? '—' }}</td>
                                                <td>{{ $enrollment->grade->name }}</td>
                                                <td>
                                                    {{ $enrollment->career?->name ?? '—' }}
                                                    @if (isset($careerWarnings[$enrollment->id]))
                                                        <br><small class="aviso-fila">{{ $careerWarnings[$enrollment->id] }} Corríjala con «Corregir».</small>
                                                    @endif
                                                </td>
                                                <td>{{ $enrollment->section?->name ?? '—' }}</td>
                                                <td>
                                                    @if ($enrollment->isWithdrawn())
                                                        <span class="insignia insignia-roja">Retirado</span>
                                                    @else
                                                        <span class="insignia insignia-verde">Matriculado</span>
                                                    @endif
                                                </td>
                                                @if ($enrollment->isWithdrawn())
                                                    <td>—</td>
                                                    <td>—</td>
                                                @elseif ($closed)
                                                    <td>{{ $enrollment->academic_result?->value ?? 'Pendiente' }}</td>
                                                    <td>{{ $enrollment->result_notes ?? '—' }}</td>
                                                @else
                                                    @php($current = old("results.{$enrollment->id}.result", $enrollment->academic_result?->value))
                                                    <td>
                                                        <label class="solo-lectores" for="result_{{ $enrollment->id }}">Resultado de {{ $enrollment->student->last_names }}</label>
                                                        <select id="result_{{ $enrollment->id }}" name="results[{{ $enrollment->id }}][result]">
                                                            <option value="">Pendiente</option>
                                                            <option value="Aprobado" @selected($current === 'Aprobado')>Aprobado</option>
                                                            <option value="Reprobado" @selected($current === 'Reprobado')>Reprobado</option>
                                                        </select>
                                                    </td>
                                                    <td>
                                                        <label class="solo-lectores" for="notes_{{ $enrollment->id }}">Observación de {{ $enrollment->student->last_names }}</label>
                                                        <input id="notes_{{ $enrollment->id }}" name="results[{{ $enrollment->id }}][notes]" value="{{ old("results.{$enrollment->id}.notes", $enrollment->result_notes) }}" maxlength="255">
                                                    </td>
                                                @endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @unless ($closed)
                                <div class="acciones">
                                    <button class="boton boton-principal" type="submit"><span class="icono icono-ok" aria-hidden="true"></span>Guardar resultados</button>
                                </div>
                            @endunless
                        </form>
                        <div class="paginacion">
                            <p>{{ $enrollments->total() }} matrículas</p>
                            <nav aria-label="Paginación">
                                @if ($enrollments->previousPageUrl())
                                    <a href="{{ $enrollments->previousPageUrl() }}">Anterior</a>
                                @endif
                                <span>Página {{ $enrollments->currentPage() }} de {{ $enrollments->lastPage() }}</span>
                                @if ($enrollments->nextPageUrl())
                                    <a href="{{ $enrollments->nextPageUrl() }}">Siguiente</a>
                                @endif
                            </nav>
                        </div>
                    @endif
                </section>
            </main>
        </div>
    </div>
</body>
</html>
