<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Generar prematrícula {{ $year->year }} | Tesorería IHER</title>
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
                        <h1>Generar prematrícula del año {{ $year->year }}</h1>
                        <p>Se propone la matrícula del año siguiente según el resultado de cada estudiante. No se crean matrículas ni cargos: eso ocurre al confirmar.</p>
                    </div>
                </div>
                @if ($errors->any())
                    <div class="error" role="alert">
                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif
                <section class="panel panel-formulario" aria-label="Año destino">
                    @if ($targets->isEmpty())
                        <p class="aviso">No hay un año académico posterior al {{ $year->year }}. Regístrelo primero en Organización académica.</p>
                    @else
                        <form class="filtros-reporte" method="GET" action="{{ route('year-closing.prepare.form', $year) }}">
                            <div class="filtro">
                                <label for="target">Año destino</label>
                                <select id="target" name="target">
                                    <option value="">Seleccione un año</option>
                                    @foreach ($targets as $option)
                                        <option value="{{ $option->id }}" @selected($target?->id === $option->id)>{{ $option->year }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button class="boton boton-secundario" type="submit"><span class="icono icono-filtro" aria-hidden="true"></span>Ver vista previa</button>
                        </form>
                    @endif
                </section>
                @if ($preview !== null)
                    <section class="panel" aria-labelledby="titulo-vista-previa">
                        <h2 id="titulo-vista-previa">Vista previa hacia {{ $target->year }}</h2>
                        <div class="tabla-contenedor">
                            <table class="tabla-reporte">
                                <thead><tr><th>Situación de la matrícula de origen</th><th>Cantidad</th></tr></thead>
                                <tbody>
                                    <tr><td>Prematrículas por generar</td><td>{{ $preview['created'] }}</td></tr>
                                    <tr><td>Ya tienen prematrícula</td><td>{{ $preview['existing'] }}</td></tr>
                                    <tr><td>Egresados (sin prematrícula)</td><td>{{ $preview['graduated'] }}</td></tr>
                                    <tr><td>Retirados (sin prematrícula)</td><td>{{ $preview['withdrawn'] }}</td></tr>
                                    <tr><td>Pendientes de resultado (sin prematrícula)</td><td>{{ $preview['pending'] }}</td></tr>
                                    <tr><td>Grado sin regla (sin prematrícula)</td><td>{{ $preview['without_rule'] }}</td></tr>
                                    <tr><td>Ya matriculados en {{ $target->year }}</td><td>{{ $preview['already_enrolled'] }}</td></tr>
                                </tbody>
                            </table>
                        </div>
                        @if ($preview['pending'] > 0)
                            <p class="aviso">Hay matrículas sin resultado: no reciben prematrícula hasta que se registre su resultado. Puede volver a preparar después; solo se crean las que faltan.</p>
                        @endif
                        @if ($preview['without_rule'] > 0)
                            <p class="aviso">Hay aprobados en grados sin regla: configure el grado siguiente o el último grado en Organización académica y vuelva a preparar.</p>
                        @endif
                        <form method="POST" action="{{ route('year-closing.prepare', $year) }}">
                            @csrf
                            <input type="hidden" name="target_academic_year_id" value="{{ $target->id }}">
                            <div class="acciones">
                                <button class="boton boton-principal" type="submit">Generar prematrícula</button>
                                <a class="boton boton-secundario" href="{{ route('year-closing.proposals', $year) }}">Ver prematrícula</a>
                            </div>
                        </form>
                    </section>
                @endif
            </main>
        </div>
    </div>
</body>
</html>
