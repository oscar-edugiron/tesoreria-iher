<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Prematrícula {{ $year->year }} | Tesorería IHER</title>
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
                @php
                    $canPrepare = auth()->user()->can('enrollment-transition.prepare');
                    $canConfirm = auth()->user()->can('enrollment-transition.confirm');
                @endphp
                <a class="enlace-volver" href="{{ route('year-closing.index') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a cierre de año</a>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-cierre-anio" aria-hidden="true"></span></span>
                    <div>
                        <h1>Prematrícula del año {{ $year->year }}</h1>
                        <p>Revise la prematrícula por grado y confirme la matrícula de quienes continúan. Confirmar crea la matrícula del año siguiente, pero no genera cargos. El saldo de años anteriores es solo informativo.</p>
                    </div>
                </div>
                @php
                    $currentStep = ($showSummary || $withoutProposal) ? 2 : 3;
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
                @if (session('transition_result') && count(session('transition_result')['warnings'] ?? []) > 0)
                    @foreach (session('transition_result')['warnings'] as $warning)
                        <p class="aviso" role="status">{{ $warning }}</p>
                    @endforeach
                @endif
                @if ($errors->any())
                    <div class="error" role="alert">
                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif
                @if (session('prepare_result'))
                    @php($prepared = session('prepare_result'))
                    <section class="panel resultado-lote" aria-label="Resultado de generar la prematrícula">
                        <p>Hacia {{ $prepared['target'] }}: {{ $prepared['created'] }} prematrículas generadas, {{ $prepared['existing'] }} ya existentes, {{ $prepared['graduated'] }} egresados, {{ $prepared['withdrawn'] }} retirados, {{ $prepared['pending'] }} pendientes de resultado, {{ $prepared['without_rule'] }} en grado sin regla y {{ $prepared['already_enrolled'] }} ya matriculados.</p>
                    </section>
                @endif
                @if (session('transition_result') && count(session('transition_result')['failed']) > 0)
                    @php($result = session('transition_result'))
                    <section class="panel resultado-lote" aria-label="Resultado de confirmar">
                        @if (count($result['failed']) > 0)
                            <div class="error" role="alert">
                                <p>No se pudo confirmar {{ count($result['failed']) === 1 ? '1 prematrícula' : count($result['failed']).' prematrículas' }}:</p>
                                <ul>
                                    @foreach ($result['failed'] as $failure)
                                        <li>{{ $failure['student'] }}: {{ $failure['reason'] }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </section>
                @endif
                <div class="cifras-cierre" aria-label="Cifras de la prematrícula">
                    <div class="cifra-cierre cifra-amarilla"><strong>{{ collect($gradeSummary)->sum('pending') }}</strong><span>Prematriculados</span></div>
                    <div class="cifra-cierre cifra-verde"><strong>{{ collect($gradeSummary)->sum('enrolled') }}</strong><span>Matriculados</span></div>
                    <div class="cifra-cierre cifra-roja"><strong>{{ collect($gradeSummary)->sum('not_continuing') }}</strong><span>No continúa</span></div>
                    <div class="cifra-cierre"><strong>{{ collect($gradeSummary)->sum('without_proposal') }}</strong><span>Sin prematrícula</span></div>
                </div>
                <section class="panel" aria-label="Filtros">
                    <form class="filtros-reporte" method="GET" action="{{ route('year-closing.proposals', $year) }}">
                        @if ($withoutProposal)
                            <input type="hidden" name="vista" value="sin-propuesta">
                        @endif
                        <div class="filtro">
                            <label for="grade_id">Grado de origen</label>
                            <select id="grade_id" name="grade_id">
                                <option value="">Todos</option>
                                @foreach ($grades as $option)
                                    <option value="{{ $option->id }}" @selected($filters['grade'] === $option->id)>{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        @unless ($withoutProposal)
                            <div class="filtro">
                                <label for="status">Estado</label>
                                <select id="status" name="status">
                                    <option value="">Todos</option>
                                    @foreach ($statuses as $option)
                                        <option value="{{ $option->value }}" @selected($filters['status'] === $option->value)>{{ ['Propuesta' => 'Prematriculado', 'Confirmada' => 'Matriculado', 'Descartada' => 'No continúa'][$option->value] ?? $option->value }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="filtro">
                                <label for="decision">Decisión</label>
                                <select id="decision" name="decision">
                                    <option value="">Todas</option>
                                    @foreach ($decisions as $option)
                                        <option value="{{ $option->value }}" @selected($filters['decision'] === $option->value)>{{ $option->value }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endunless
                        <button class="boton boton-secundario" type="submit"><span class="icono icono-filtro" aria-hidden="true"></span>Filtrar</button>
                        @if ($withoutProposal)
                            <a class="boton boton-secundario" href="{{ route('year-closing.proposals', $year) }}"><span class="icono icono-reportes" aria-hidden="true"></span>Ver prematrícula</a>
                        @else
                            <a class="boton boton-secundario" href="{{ route('year-closing.proposals', ['academicYear' => $year, 'vista' => 'sin-propuesta']) }}"><span class="icono icono-estudiantes" aria-hidden="true"></span>Matrículas sin prematrícula</a>
                        @endif
                        @if ($canPrepare)
                            <a class="boton boton-secundario" href="{{ route('year-closing.prepare.form', $year) }}"><span class="icono icono-matricular" aria-hidden="true"></span>Generar prematrícula</a>
                        @endif
                    </form>
                </section>
                @if ($withoutProposal)
                    <section class="panel" aria-label="Matrículas sin prematrícula">
                        @if ($unproposed->isEmpty())
                            <p class="grafico-vacio">No hay matrículas sin prematrícula con estos filtros.</p>
                        @else
                            <div class="tabla-contenedor">
                                <table class="tabla-propuestas">
                                    <thead><tr><th>Estudiante</th><th>Grado</th><th>Situación</th><th class="columna-acciones">Acciones</th></tr></thead>
                                    <tbody>
                                        @foreach ($unproposed as $enrollment)
                                            <tr>
                                                <td>{{ $enrollment->student->last_names }}, {{ $enrollment->student->first_names }}</td>
                                                <td>{{ $enrollment->grade->name }}</td>
                                                <td>
                                                    @if ($enrollment->isWithdrawn())
                                                        <span class="insignia insignia-roja">Retirado</span>
                                                    @elseif ($enrollment->academic_result)
                                                        {{ $enrollment->academic_result->value }}
                                                    @else
                                                        Pendiente
                                                    @endif
                                                </td>
                                                <td class="celda-acciones">
                                                    @if ($canPrepare)
                                                        <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.proposals.create', ['academicYear' => $year, 'enrollment_id' => $enrollment->id]) }}"><span class="icono icono-mas" aria-hidden="true"></span>Crear prematrícula</a>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </section>
                @elseif ($showSummary)
                    <section class="panel" aria-label="Prematrícula por grado">
                        @if (count($gradeSummary) === 0)
                            <p class="grafico-vacio">No hay matrículas ni prematrículas en este año.@if ($canPrepare) Use «Generar prematrícula» para crearlas desde los resultados.@endif</p>
                        @else
                            <div class="tabla-contenedor">
                                <table class="tabla-propuestas tabla-resumen-grado">
                                    <thead><tr><th>Grado de origen</th><th class="numero">Prematriculados pendientes</th><th class="numero">Matriculados</th><th class="numero">No continúa</th><th class="numero">Sin prematrícula</th><th class="columna-acciones">Acciones</th></tr></thead>
                                    <tbody>
                                        @foreach ($gradeSummary as $row)
                                            <tr>
                                                <td><strong>{{ $row['grade']->name }}</strong></td>
                                                <td class="numero"><span class="insignia {{ $row['pending'] > 0 ? 'insignia-amarilla' : 'insignia-gris' }}">{{ $row['pending'] }}</span></td>
                                                <td class="numero"><span class="insignia {{ $row['enrolled'] > 0 ? 'insignia-verde' : 'insignia-gris' }}">{{ $row['enrolled'] }}</span></td>
                                                <td class="numero"><span class="insignia {{ $row['not_continuing'] > 0 ? 'insignia-roja' : 'insignia-gris' }}">{{ $row['not_continuing'] }}</span></td>
                                                <td class="numero"><span class="insignia {{ $row['without_proposal'] > 0 ? 'insignia-amarilla' : 'insignia-gris' }}">{{ $row['without_proposal'] }}</span></td>
                                                <td class="celda-acciones">
                                                    <a class="boton {{ $row['pending'] > 0 ? 'boton-principal' : 'boton-secundario' }} boton-pequeno" href="{{ route('year-closing.proposals', ['academicYear' => $year, 'grade_id' => $row['grade']->id]) }}"><span class="icono icono-ver" aria-hidden="true"></span>Revisar</a>
                                                    @if ($row['without_proposal'] > 0)
                                                        <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.proposals', ['academicYear' => $year, 'grade_id' => $row['grade']->id, 'vista' => 'sin-propuesta']) }}">Ver sin prematrícula</a>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </section>
                    @if ($canConfirm)
                        <section class="panel panel-bloque" aria-label="Confirmar todo el año">
                            <span class="panel-bloque-etiqueta">Acción en bloque</span>
                            <form method="POST" action="{{ route('year-closing.proposals.confirm-all', $year) }}">
                                @csrf
                                <p><strong>Confirmar la matrícula de todas las prematrículas pendientes del año {{ $year->year }}</strong></p>
                                <p>Solo cambia a las que siguen en estado Prematriculado; las que no continúan y las ya matriculadas no se tocan. No genera cargos. Revise cada grado antes si no quiere confirmar todo.</p>
                                <div class="campo">
                                    <label for="enrolled_on_todo">Fecha de matrícula de las nuevas matrículas</label>
                                    <input id="enrolled_on_todo" name="enrolled_on" type="date" value="{{ old('enrolled_on', $suggestedDate) }}" max="{{ $today }}" required>
                                </div>
                                <div class="campo casilla">
                                    <input id="confirm_all_year" type="checkbox" name="confirm" value="1">
                                    <label for="confirm_all_year">Confirmo que deseo matricular a todos los prematriculados pendientes del año.</label>
                                </div>
                                <div class="acciones">
                                    <button class="boton boton-confirmar" type="submit"><span class="icono icono-ok" aria-hidden="true"></span>Confirmar todo el año</button>
                                </div>
                            </form>
                        </section>
                    @endif
                @else
                    @if ($canConfirm && $filters['grade'] !== null)
                        <section class="panel panel-bloque" aria-label="Confirmar todo el grado">
                            <span class="panel-bloque-etiqueta">Acción en bloque</span>
                            <form method="POST" action="{{ route('year-closing.proposals.confirm-all', $year) }}">
                                @csrf
                                <input type="hidden" name="grade_id" value="{{ $filters['grade'] }}">
                                <p><strong>Confirmar la matrícula de todas las prematrículas pendientes de {{ $grades->firstWhere('id', $filters['grade'])?->name }}</strong></p>
                                <p>Confirma todas las que siguen en estado Prematriculado en este grado, no solo las de esta página. No genera cargos.</p>
                                <div class="campo">
                                    <label for="enrolled_on_todo">Fecha de matrícula de las nuevas matrículas</label>
                                    <input id="enrolled_on_todo" name="enrolled_on" type="date" value="{{ old('enrolled_on', $suggestedDate) }}" max="{{ $today }}" required>
                                </div>
                                <div class="campo casilla">
                                    <input id="confirm_all_grade" type="checkbox" name="confirm" value="1">
                                    <label for="confirm_all_grade">Confirmo que deseo matricular a todos los prematriculados pendientes de este grado.</label>
                                </div>
                                <div class="acciones">
                                    <button class="boton boton-confirmar" type="submit"><span class="icono icono-ok" aria-hidden="true"></span>Confirmar todo el grado</button>
                                </div>
                            </form>
                        </section>
                    @endif
                    <section class="panel" aria-label="Prematrícula">
                        @if ($proposals->isEmpty())
                            <p class="grafico-vacio">No hay prematrículas con estos filtros.@if ($canPrepare) Use «Generar prematrícula» para crearlas desde los resultados.@endif</p>
                        @else
                            @php($oldChecked = is_array(old('proposals')) ? array_map('strval', old('proposals')) : null)
                            @php($oldCareers = (array) old('careers', []))
                            @if ($canConfirm)
                                <form id="confirmar-lote" method="POST" action="{{ route('year-closing.proposals.confirm', $year) }}">
                                    @csrf
                                    @if ($filters['grade'] !== null)
                                        <input type="hidden" name="return_grade" value="{{ $filters['grade'] }}">
                                    @endif
                                </form>
                                <div class="confirmacion-lote">
                                    <label for="enrolled_on">Fecha de matrícula de las nuevas matrículas</label>
                                    <input id="enrolled_on" name="enrolled_on" type="date" form="confirmar-lote" value="{{ old('enrolled_on', $suggestedDate) }}" max="{{ $today }}" required>
                                    <button class="boton boton-confirmar" type="submit" form="confirmar-lote"><span class="icono icono-ok" aria-hidden="true"></span>Confirmar matrícula de los marcados</button>
                                </div>
                            @endif
                            <div class="tabla-contenedor">
                                <table class="tabla-propuestas">
                                    <thead>
                                        <tr>
                                            @if ($canConfirm)<th>Elegir</th>@endif
                                            <th>Estudiante</th><th>Origen</th><th>Prematrícula</th><th>Decisión</th><th>Estado</th><th>Saldo de años anteriores</th><th>Nota</th><th class="columna-acciones">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($proposals as $proposal)
                                            <tr>
                                                @if ($canConfirm)
                                                    <td>
                                                        @if ($proposal->isProposed())
                                                            <label class="solo-lectores" for="elegir_{{ $proposal->id }}">Elegir a {{ $proposal->student->last_names }}</label>
                                                            <input id="elegir_{{ $proposal->id }}" type="checkbox" name="proposals[]" value="{{ $proposal->id }}" form="confirmar-lote" {{ $oldChecked === null || in_array((string) $proposal->id, $oldChecked, true) ? 'checked' : '' }}>
                                                        @endif
                                                    </td>
                                                @endif
                                                <td>{{ $proposal->student->last_names }}, {{ $proposal->student->first_names }}</td>
                                                <td>{{ $proposal->sourceEnrollment->grade->name }} · {{ $proposal->sourceEnrollment->academic_result?->value ?? ($proposal->sourceEnrollment->isWithdrawn() ? 'Retirado' : 'Pendiente') }}</td>
                                                <td>
                                                    @if ($proposal->grade)
                                                        {{ $proposal->targetAcademicYear->year }} · {{ $proposal->grade->name }}
                                                        <br><small>{{ $proposal->career?->name ?? 'Sin carrera' }} · {{ $proposal->shift?->name ?? 'Sin jornada' }} · {{ $proposal->section?->name ?? 'Sin sección' }}</small>
                                                        @if (isset($careerWarnings[$proposal->id]))
                                                            <br><span class="insignia insignia-roja">{{ $careerWarnings[$proposal->id] }}</span>
                                                        @endif
                                                        @if ($canConfirm && $proposal->isProposed() && $proposal->decision === \App\Enums\ProposalDecision::Enroll && $proposal->grade->requires_career && isset($careerWarnings[$proposal->id]))
                                                            <br>
                                                            <label class="solo-lectores" for="carrera_{{ $proposal->id }}">Carrera de {{ $proposal->student->last_names }}</label>
                                                            <select id="carrera_{{ $proposal->id }}" name="careers[{{ $proposal->id }}]" form="confirmar-lote">
                                                                <option value="">Elegir carrera</option>
                                                                @foreach ($proposal->grade->careers->where('is_active', true)->sortBy('name') as $careerOption)
                                                                    <option value="{{ $careerOption->id }}" {{ (string) ($oldCareers[$proposal->id] ?? '') === (string) $careerOption->id ? 'selected' : '' }}>{{ $careerOption->name }}</option>
                                                                @endforeach
                                                            </select>
                                                        @endif
                                                    @else
                                                        {{ $proposal->targetAcademicYear->year }} · —
                                                    @endif
                                                </td>
                                                <td>{{ $proposal->decision->value }}</td>
                                                <td>
                                                    @if ($proposal->isConfirmed())
                                                        @if ($proposal->decision === \App\Enums\ProposalDecision::Enroll)
                                                            <span class="insignia insignia-verde">Matriculado</span>
                                                        @else
                                                            <span class="insignia insignia-roja">No continúa</span>
                                                        @endif
                                                    @elseif ($proposal->isDiscarded())
                                                        <span class="insignia insignia-roja">No continúa</span>
                                                    @else
                                                        <span class="insignia insignia-gris">Prematriculado</span>
                                                    @endif
                                                </td>
                                                <td>{{ \App\Support\Money::format($balances[$proposal->student_id] ?? '0') }}</td>
                                                <td>{{ $proposal->notes ?? '—' }}</td>
                                                <td class="celda-acciones">
                                                    @if ($proposal->isProposed())
                                                        @if ($canConfirm)
                                                            <button class="boton boton-confirmar boton-pequeno" type="submit" form="confirmar-lote" formaction="{{ route('year-closing.proposals.confirm-one', ['academicYear' => $year, 'proposal' => $proposal]) }}"><span class="icono icono-ok" aria-hidden="true"></span>Confirmar matrícula</button>
                                                        @endif
                                                        @if ($canPrepare)
                                                            <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.proposals.edit', ['academicYear' => $year, 'proposal' => $proposal]) }}"><span class="icono icono-editar" aria-hidden="true"></span>Editar</a>
                                                            <form method="POST" action="{{ route('year-closing.proposals.discard', ['academicYear' => $year, 'proposal' => $proposal]) }}">
                                                                @csrf
                                                                @method('PATCH')
                                                                <button class="boton boton-peligro boton-pequeno" type="submit">No continúa</button>
                                                            </form>
                                                        @endif
                                                    @elseif ($proposal->isDiscarded() && $canPrepare)
                                                        <form method="POST" action="{{ route('year-closing.proposals.restore', ['academicYear' => $year, 'proposal' => $proposal]) }}">
                                                            @csrf
                                                            @method('PATCH')
                                                            <button class="boton boton-secundario boton-pequeno" type="submit">Restaurar</button>
                                                        </form>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <div class="paginacion">
                                <p>{{ $proposals->total() }} prematrículas</p>
                                <nav aria-label="Paginación">
                                    @if ($proposals->previousPageUrl())
                                        <a href="{{ $proposals->previousPageUrl() }}">Anterior</a>
                                    @endif
                                    <span>Página {{ $proposals->currentPage() }} de {{ $proposals->lastPage() }}</span>
                                    @if ($proposals->nextPageUrl())
                                        <a href="{{ $proposals->nextPageUrl() }}">Siguiente</a>
                                    @endif
                                </nav>
                            </div>
                        @endif
                    </section>
                @endif
            </main>
        </div>
    </div>
</body>
</html>
