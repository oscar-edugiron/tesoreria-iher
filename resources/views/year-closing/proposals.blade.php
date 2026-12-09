<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Propuestas {{ $year->year }} | Tesorería IHER</title>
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
                @php($canPrepare = auth()->user()->can('enrollment-transition.prepare'))
                @php($canConfirm = auth()->user()->can('enrollment-transition.confirm'))
                <a class="enlace-volver" href="{{ route('year-closing.index') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a cierre de año</a>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-cierre-anio" aria-hidden="true"></span></span>
                    <div>
                        <h1>Propuestas de matrícula del año {{ $year->year }}</h1>
                        <p>Revise y corrija las propuestas antes de confirmarlas. Confirmar crea la matrícula del año siguiente, pero no genera cargos. El saldo de años anteriores es solo informativo.</p>
                    </div>
                </div>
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
                    <section class="panel resultado-lote" aria-label="Resultado de preparar">
                        <p>Hacia {{ $prepared['target'] }}: {{ $prepared['created'] }} propuestas creadas, {{ $prepared['existing'] }} ya existentes, {{ $prepared['graduated'] }} egresados, {{ $prepared['withdrawn'] }} retirados, {{ $prepared['pending'] }} pendientes de resultado, {{ $prepared['without_rule'] }} en grado sin regla y {{ $prepared['already_enrolled'] }} ya matriculados.</p>
                    </section>
                @endif
                @if (session('transition_result') && count(session('transition_result')['failed']) > 0)
                    @php($result = session('transition_result'))
                    <section class="panel resultado-lote" aria-label="Resultado de confirmar">
                        @if (count($result['failed']) > 0)
                            <div class="error" role="alert">
                                <p>No se pudieron confirmar {{ count($result['failed']) }} propuestas:</p>
                                <ul>
                                    @foreach ($result['failed'] as $failure)
                                        <li>{{ $failure['student'] }}: {{ $failure['reason'] }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </section>
                @endif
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
                                        <option value="{{ $option->value }}" @selected($filters['status'] === $option->value)>{{ $option->value }}</option>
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
                            <a class="boton boton-secundario" href="{{ route('year-closing.proposals', $year) }}"><span class="icono icono-reportes" aria-hidden="true"></span>Ver propuestas</a>
                        @else
                            <a class="boton boton-secundario" href="{{ route('year-closing.proposals', ['academicYear' => $year, 'vista' => 'sin-propuesta']) }}"><span class="icono icono-estudiantes" aria-hidden="true"></span>Matrículas sin propuesta</a>
                        @endif
                        @if ($canPrepare)
                            <a class="boton boton-secundario" href="{{ route('year-closing.prepare.form', $year) }}"><span class="icono icono-matricular" aria-hidden="true"></span>Preparar propuestas</a>
                        @endif
                    </form>
                </section>
                @if ($withoutProposal)
                    <section class="panel" aria-label="Matrículas sin propuesta">
                        @if ($unproposed->isEmpty())
                            <p class="grafico-vacio">No hay matrículas sin propuesta con estos filtros.</p>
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
                                                        <a class="boton boton-secundario" href="{{ route('year-closing.proposals.create', ['academicYear' => $year, 'enrollment_id' => $enrollment->id]) }}">Crear propuesta</a>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </section>
                @else
                    <section class="panel" aria-label="Propuestas">
                        @if ($proposals->isEmpty())
                            <p class="grafico-vacio">No hay propuestas con estos filtros.@if ($canPrepare) Use «Preparar propuestas» para crearlas desde los resultados.@endif</p>
                        @else
                            @if ($canConfirm)
                                <form id="confirmar-lote" method="POST" action="{{ route('year-closing.proposals.confirm', $year) }}">
                                    @csrf
                                </form>
                                <div class="confirmacion-lote">
                                    <label for="enrolled_on">Fecha de matrícula de las nuevas matrículas</label>
                                    <input id="enrolled_on" name="enrolled_on" type="date" form="confirmar-lote" value="{{ old('enrolled_on', $suggestedDate) }}" max="{{ $today }}" required>
                                    <button class="boton boton-principal" type="submit" form="confirmar-lote">Confirmar seleccionadas</button>
                                </div>
                            @endif
                            <div class="tabla-contenedor">
                                <table class="tabla-propuestas">
                                    <thead>
                                        <tr>
                                            @if ($canConfirm)<th>Elegir</th>@endif
                                            <th>Estudiante</th><th>Origen</th><th>Propuesta</th><th>Decisión</th><th>Estado</th><th>Saldo de años anteriores</th><th>Nota</th><th class="columna-acciones">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($proposals as $proposal)
                                            <tr>
                                                @if ($canConfirm)
                                                    <td>
                                                        @if ($proposal->isProposed())
                                                            <label class="solo-lectores" for="elegir_{{ $proposal->id }}">Elegir a {{ $proposal->student->last_names }}</label>
                                                            <input id="elegir_{{ $proposal->id }}" type="checkbox" name="proposals[]" value="{{ $proposal->id }}" form="confirmar-lote">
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
                                                    @else
                                                        {{ $proposal->targetAcademicYear->year }} · —
                                                    @endif
                                                </td>
                                                <td>{{ $proposal->decision->value }}</td>
                                                <td>
                                                    @if ($proposal->isConfirmed())
                                                        <span class="insignia insignia-verde">Confirmada</span>
                                                    @elseif ($proposal->isDiscarded())
                                                        <span class="insignia insignia-roja">Descartada</span>
                                                    @else
                                                        <span class="insignia insignia-gris">Propuesta</span>
                                                    @endif
                                                </td>
                                                <td>{{ \App\Support\Money::format($balances[$proposal->student_id] ?? '0') }}</td>
                                                <td>{{ $proposal->notes ?? '—' }}</td>
                                                <td class="celda-acciones">
                                                    @if ($proposal->isProposed())
                                                        @if ($canConfirm)
                                                            <button class="boton boton-secundario" type="submit" form="confirmar-lote" formaction="{{ route('year-closing.proposals.confirm-one', ['academicYear' => $year, 'proposal' => $proposal]) }}">Confirmar</button>
                                                        @endif
                                                        @if ($canPrepare)
                                                            <a class="boton boton-secundario" href="{{ route('year-closing.proposals.edit', ['academicYear' => $year, 'proposal' => $proposal]) }}">Editar</a>
                                                            <form method="POST" action="{{ route('year-closing.proposals.discard', ['academicYear' => $year, 'proposal' => $proposal]) }}">
                                                                @csrf
                                                                @method('PATCH')
                                                                <button class="boton boton-secundario" type="submit">Descartar</button>
                                                            </form>
                                                        @endif
                                                    @elseif ($proposal->isDiscarded() && $canPrepare)
                                                        <form method="POST" action="{{ route('year-closing.proposals.restore', ['academicYear' => $year, 'proposal' => $proposal]) }}">
                                                            @csrf
                                                            @method('PATCH')
                                                            <button class="boton boton-secundario" type="submit">Restaurar</button>
                                                        </form>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <div class="paginacion">
                                <p>{{ $proposals->total() }} propuestas</p>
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
