<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reportes | Tesorería IHER</title>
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
                    <a class="lateral-enlace activo" href="{{ route('reports.index') }}" aria-current="page"><span class="icono icono-reportes" aria-hidden="true"></span>Reportes</a>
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
                @can('dashboard.view')
                    <a class="enlace-volver" href="{{ route('dashboard') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver al panel</a>
                @endcan
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-reportes" aria-hidden="true"></span></span>
                    <div>
                        <h1>Reportes</h1>
                        <p>Consulte e imprima los ingresos de la tesorería.</p>
                    </div>
                </div>
                @if ($canView || $canIncome || $canReceipts || $canSubsedes)
                    <div class="accesos">
                        @if ($canIncome)
                            <a class="acceso" href="{{ route('reports.daily') }}">
                                <span class="acceso-icono"><span class="icono icono-reloj" aria-hidden="true"></span></span>
                                <span class="acceso-nombre">Ingresos diarios</span>
                                <span class="acceso-descripcion">Recibos emitidos en un día, por cajero y forma de pago.</span>
                            </a>
                            <a class="acceso" href="{{ route('reports.period') }}">
                                <span class="acceso-icono"><span class="icono icono-reportes" aria-hidden="true"></span></span>
                                <span class="acceso-nombre">Ingresos por período</span>
                                <span class="acceso-descripcion">Total recaudado entre dos fechas, con gráfico.</span>
                            </a>
                            <a class="acceso" href="{{ route('reports.concepts') }}">
                                <span class="acceso-icono"><span class="icono icono-conceptos" aria-hidden="true"></span></span>
                                <span class="acceso-nombre">Ingresos por concepto</span>
                                <span class="acceso-descripcion">Matrícula, mensualidades, libros y otros cobros.</span>
                            </a>
                        @endif
                        @if ($canView)
                            <a class="acceso" href="{{ route('reports.pending') }}">
                                <span class="acceso-icono"><span class="icono icono-estudiantes" aria-hidden="true"></span></span>
                                <span class="acceso-nombre">Estudiantes con saldo pendiente</span>
                                <span class="acceso-descripcion">Cargos con saldo por año académico, grado y sección.</span>
                            </a>
                            <a class="acceso" href="{{ route('reports.grade') }}">
                                <span class="acceso-icono"><span class="icono icono-academico" aria-hidden="true"></span></span>
                                <span class="acceso-nombre">General por grado y sección</span>
                                <span class="acceso-descripcion">Matrícula, mensualidades y libros pagados por estudiante.</span>
                            </a>
                        @endif
                        @if ($canSubsedes)
                            <a class="acceso" href="{{ route('reports.subsedes') }}">
                                <span class="acceso-icono"><span class="icono icono-subsedes" aria-hidden="true"></span></span>
                                <span class="acceso-nombre">Aportes por subsede</span>
                                <span class="acceso-descripcion">Matrícula, libros y aportes de mensualidad por subsede y año.</span>
                            </a>
                        @endif
                        @if ($canReceipts)
                            <a class="acceso" href="{{ route('receipts.index') }}">
                                <span class="acceso-icono"><span class="icono icono-recibos" aria-hidden="true"></span></span>
                                <span class="acceso-nombre">Recibos emitidos y anulados</span>
                                <span class="acceso-descripcion">Listado de recibos con su estado.</span>
                            </a>
                        @endif
                    </div>
                @else
                    <p class="aviso">Aún no hay reportes disponibles para su usuario.</p>
                @endif
            </main>
        </div>
    </div>
</body>
</html>
