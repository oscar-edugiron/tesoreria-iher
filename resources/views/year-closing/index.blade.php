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
                        <p>Seleccione el año académico para registrar los resultados de sus matrículas y ver el resumen.</p>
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
                <section class="panel" aria-label="Años académicos">
                    <div class="tabla-contenedor">
                        <table>
                            <thead><tr><th>Año</th><th>Matrículas</th><th>Con resultado</th><th>Pendientes</th><th>Resultados</th><th>Acciones</th></tr></thead>
                            <tbody>
                                @forelse ($years as $row)
                                    <tr>
                                        <td>{{ $row['year']->year }}</td>
                                        <td>{{ $row['total'] }}</td>
                                        <td>{{ $row['recorded'] }}</td>
                                        <td>{{ $row['pending'] }}</td>
                                        <td><span class="insignia {{ $row['closed'] ? 'insignia-gris' : 'insignia-verde' }}">{{ $row['closed'] ? 'Cerrados' : 'Abiertos' }}</span></td>
                                        <td class="celda-acciones-cierre">
                                            <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.results', $row['year']) }}"><span class="icono icono-matricular" aria-hidden="true"></span>Registrar resultados</a>
                                            <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.summary', $row['year']) }}"><span class="icono icono-reportes" aria-hidden="true"></span>Resumen</a>
                                            @can('enrollment-transition.prepare')
                                                <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.prepare.form', $row['year']) }}"><span class="icono icono-matricular" aria-hidden="true"></span>Preparar propuestas</a>
                                            @endcan
                                            @canany(['enrollment-transition.prepare', 'enrollment-transition.confirm'])
                                                <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.proposals', $row['year']) }}"><span class="icono icono-estudiantes" aria-hidden="true"></span>Propuestas</a>
                                            @endcanany
                                            @if ($row['closed'])
                                                <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.reopen.form', $row['year']) }}"><span class="icono icono-cierre-anio" aria-hidden="true"></span>Reabrir resultados</a>
                                            @else
                                                <a class="boton boton-secundario boton-pequeno" href="{{ route('year-closing.close.form', $row['year']) }}"><span class="icono icono-cierre-anio" aria-hidden="true"></span>Cerrar resultados</a>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6">No hay años académicos registrados.</td></tr>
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
