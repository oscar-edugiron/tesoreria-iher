<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Panel | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <div class="app">
        <aside class="lateral no-imprimir">
            <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
            <nav aria-label="Navegación principal">
                @can('dashboard.view')
                    <a class="lateral-enlace activo" href="{{ route('dashboard') }}" aria-current="page"><span class="icono icono-inicio" aria-hidden="true"></span>Inicio</a>
                @endcan
                @can('students.view')
                    <a class="lateral-enlace" href="{{ route('students.index') }}"><span class="icono icono-estudiantes" aria-hidden="true"></span>Estudiantes</a>
                @endcan
                @can('receipts.view')
                    <a class="lateral-enlace" href="{{ route('receipts.index') }}"><span class="icono icono-recibos" aria-hidden="true"></span>Recibos</a>
                @endcan
                @can('catalogs.manage')
                    <a class="lateral-enlace" href="{{ route('catalogs.home') }}"><span class="icono icono-academico" aria-hidden="true"></span>Organización académica</a>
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
                    <span class="encabezado-icono"><span class="icono icono-inicio" aria-hidden="true"></span></span>
                    <div>
                        <h1>Panel de tesorería</h1>
                        <p>Bienvenido, {{ auth()->user()->name }}.</p>
                    </div>
                </div>
                @if (session('status'))
                    <p class="exito" role="status">{{ session('status') }}</p>
                @endif
                <div class="accesos">
                    @can('users.view')
                        <a class="acceso" href="{{ route('users.index') }}">
                            <span class="acceso-icono"><span class="icono icono-usuarios" aria-hidden="true"></span></span>
                            <span class="acceso-nombre">Administrar usuarios</span>
                            <span class="acceso-descripcion">Cuentas de acceso y roles del personal.</span>
                        </a>
                    @endcan
                    @can('students.view')
                        <a class="acceso" href="{{ route('students.index') }}">
                            <span class="acceso-icono"><span class="icono icono-estudiantes" aria-hidden="true"></span></span>
                            <span class="acceso-nombre">Estudiantes</span>
                            <span class="acceso-descripcion">Registro y consulta de estudiantes.</span>
                        </a>
                    @endcan
                    @can('receipts.view')
                        <a class="acceso" href="{{ route('receipts.index') }}">
                            <span class="acceso-icono"><span class="icono icono-recibos" aria-hidden="true"></span></span>
                            <span class="acceso-nombre">Recibos</span>
                            <span class="acceso-descripcion">Consulta de los recibos emitidos.</span>
                        </a>
                    @endcan
                    @can('catalogs.manage')
                        <a class="acceso" href="{{ route('catalogs.home') }}">
                            <span class="acceso-icono"><span class="icono icono-academico" aria-hidden="true"></span></span>
                            <span class="acceso-nombre">Organización académica</span>
                            <span class="acceso-descripcion">Años, grados, carreras, jornadas y secciones.</span>
                        </a>
                    @endcan
                    @can('fees.manage')
                        <a class="acceso" href="{{ route('charge-concepts.index') }}">
                            <span class="acceso-icono"><span class="icono icono-conceptos" aria-hidden="true"></span></span>
                            <span class="acceso-nombre">Conceptos de cobro</span>
                            <span class="acceso-descripcion">Tipos de cobro que se pueden aplicar.</span>
                        </a>
                        <a class="acceso" href="{{ route('fees.index') }}">
                            <span class="acceso-icono"><span class="icono icono-tarifas" aria-hidden="true"></span></span>
                            <span class="acceso-nombre">Tarifas</span>
                            <span class="acceso-descripcion">Montos de cada concepto de cobro.</span>
                        </a>
                    @endcan
                </div>
            </main>
        </div>
    </div>
</body>
</html>
