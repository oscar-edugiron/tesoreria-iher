<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cierre de año | Tesorería IHER</title>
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
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-cierre-anio" aria-hidden="true"></span></span>
                    <div>
                        <h1>Cierre de año</h1>
                        <p>Siga los cuatro pasos de cada año: resultados, prematrícula, confirmar matrícula y cerrar resultados. Son una guía; puede entrar a cualquier paso.</p>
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
                <section class="lista-anios-cierre" aria-label="Años académicos">
                    @forelse ($years as $row)
                        @php
                            $year = $row['year'];
                            $steps = collect($row['steps'])->keyBy('number');
                            $canPrepare = auth()->user()->can('enrollment-transition.prepare');
                            $canTransition = auth()->user()->canAny(['enrollment-transition.prepare', 'enrollment-transition.confirm']);
                        @endphp
                        @if ($row['total'] === 0)
                            <article class="anio-cierre anio-cierre-compacto" aria-label="Año {{ $year->year }}">
                                <span><strong>Año {{ $year->year }}</strong> · Sin matrículas todavía.</span>
                                <div class="paso-acciones">
                                    <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.results', $year) }}"><span class="icono icono-matricular" aria-hidden="true"></span>Registrar resultados</a>
                                    <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.summary', $year) }}"><span class="icono icono-reportes" aria-hidden="true"></span>Resumen</a>
                                    @if ($canPrepare)
                                        @if ($row['next'])
                                            <form class="formulario-en-linea" method="POST" action="{{ route('year-closing.prepare', $year) }}">
                                                @csrf
                                                <input type="hidden" name="target_academic_year_id" value="{{ $row['next']->id }}">
                                                <button class="boton boton-secundario boton-pequeno" type="submit"><span class="icono icono-matricular" aria-hidden="true"></span>Generar prematrícula {{ $row['next']->year }}</button>
                                            </form>
                                        @endif
                                        <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.prepare.form', $year) }}"><span class="icono icono-ver" aria-hidden="true"></span>Vista previa</a>
                                    @endif
                                    @if ($canTransition)
                                        <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.proposals', $year) }}"><span class="icono icono-estudiantes" aria-hidden="true"></span>Prematrícula</a>
                                    @endif
                                    @if ($row['closed'])
                                        <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.reopen.form', $year) }}"><span class="icono icono-cierre-anio" aria-hidden="true"></span>Reabrir resultados</a>
                                    @else
                                        <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.close.form', $year) }}"><span class="icono icono-cierre-anio" aria-hidden="true"></span>Cerrar resultados</a>
                                    @endif
                                </div>
                            </article>
                            @continue
                        @endif
                        <article class="anio-cierre" aria-label="Año {{ $year->year }}">
                            <div class="anio-cierre-cabecera">
                                <h2>Año {{ $year->year }}</h2>
                                <span class="insignia {{ $row['closed'] ? 'insignia-gris' : 'insignia-verde' }}">{{ $row['closed'] ? 'Cerrados' : 'Abiertos' }}</span>
                                <span class="anio-cierre-datos">{{ $row['total'] }} matrículas · {{ $row['recorded'] }} con resultado · {{ $row['pending'] }} pendientes</span>
                            </div>
                            <div class="pasos-tarjeta">
                                @foreach ($steps as $number => $step)
                                    @php
                                        $isCurrent = $step['status'] === 'current';
                                        $primary = $isCurrent ? 'boton-principal' : 'boton-secundario';
                                        $stepClass = ['done' => 'paso-hecho', 'current' => 'paso-actual', 'muted' => 'paso-atenuado', 'todo' => ''][$step['status']];
                                    @endphp
                                    <div class="paso-cierre {{ $stepClass }}" @if ($isCurrent) aria-current="step" @endif>
                                        <div class="paso-cierre-titulo">
                                            <span class="paso-numero" aria-hidden="true">{{ $step['status'] === 'done' ? '✓' : $number }}</span>
                                            <span>{{ $step['title'] }}@if ($step['status'] === 'done') <span class="solo-lectores">(hecho)</span>@endif</span>
                                        </div>
                                        @if ($number === 4)
                                            <span class="paso-cifra"><span class="insignia {{ $row['closed'] ? 'insignia-gris' : 'insignia-verde' }}">{{ $row['closed'] ? 'Cerrados' : 'Abiertos' }}</span></span>
                                        @else
                                            <progress class="barra-progreso" max="{{ max($step['total'], 1) }}" value="{{ $step['done'] }}" aria-label="Avance de {{ $step['title'] }}">{{ $step['percent'] }}%</progress>
                                            <span class="paso-cifra">{{ $step['done'] }} de {{ $step['total'] }}@if ($number === 1) con resultado @elseif ($number === 2) con prematrícula @else confirmadas @endif ({{ $step['percent'] }}%)</span>
                                        @endif
                                        <p class="paso-nota">{{ $step['note'] }}</p>
                                        <div class="paso-acciones">
                                            @if ($number === 1)
                                                <a class="boton {{ $primary }} boton-pequeno" href="{{ route('year-closing.results', $year) }}"><span class="icono icono-matricular" aria-hidden="true"></span>Registrar resultados</a>
                                                <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.summary', $year) }}"><span class="icono icono-reportes" aria-hidden="true"></span>Resumen</a>
                                            @elseif ($number === 2)
                                                @if ($row['next'])
                                                    @if ($canPrepare)
                                                        <form class="formulario-en-linea" method="POST" action="{{ route('year-closing.prepare', $year) }}">
                                                            @csrf
                                                            <input type="hidden" name="target_academic_year_id" value="{{ $row['next']->id }}">
                                                            <button class="boton {{ $primary }} boton-pequeno" type="submit"><span class="icono icono-matricular" aria-hidden="true"></span>Generar prematrícula {{ $row['next']->year }}</button>
                                                        </form>
                                                        <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.prepare.form', $year) }}"><span class="icono icono-ver" aria-hidden="true"></span>Vista previa</a>
                                                    @endif
                                                @else
                                                    @can('catalogs.manage')
                                                        <form class="formulario-en-linea" method="POST" action="{{ route('year-closing.next-year.store', $year) }}">
                                                            @csrf
                                                            <button class="boton {{ $primary }} boton-pequeno" type="submit"><span class="icono icono-academico" aria-hidden="true"></span>Crear año {{ $row['next_number'] }}</button>
                                                        </form>
                                                    @endcan
                                                    @if ($canPrepare)
                                                        <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.prepare.form', $year) }}"><span class="icono icono-ver" aria-hidden="true"></span>Vista previa</a>
                                                    @endif
                                                @endif
                                            @elseif ($number === 3)
                                                @if ($canTransition)
                                                    <a class="boton {{ $primary }} boton-pequeno" href="{{ route('year-closing.proposals', $year) }}"><span class="icono icono-estudiantes" aria-hidden="true"></span>Confirmar matrícula</a>
                                                @endif
                                            @else
                                                @if ($row['closed'])
                                                    <a class="boton {{ $primary }} boton-pequeno" href="{{ route('year-closing.reopen.form', $year) }}"><span class="icono icono-cierre-anio" aria-hidden="true"></span>Reabrir resultados</a>
                                                @else
                                                    <a class="boton {{ $primary }} boton-pequeno" href="{{ route('year-closing.close.form', $year) }}"><span class="icono icono-cierre-anio" aria-hidden="true"></span>Cerrar resultados</a>
                                                @endif
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </article>
                    @empty
                        <section class="panel"><p class="grafico-vacio">No hay años académicos registrados.</p></section>
                    @endforelse
                </section>
            </main>
        </div>
    </div>
</body>
</html>
