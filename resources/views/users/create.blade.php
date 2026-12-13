<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crear usuario | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
    <script src="{{ asset('js/mostrar-contrasena.js') }}" defer></script>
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
                    <a class="lateral-enlace" href="{{ route('year-closing.index') }}"><span class="icono icono-cierre-anio" aria-hidden="true"></span>Cierre de año</a>
                @endcan
                @can('fees.manage')
                    <a class="lateral-enlace" href="{{ route('charge-concepts.index') }}"><span class="icono icono-conceptos" aria-hidden="true"></span>Conceptos de cobro</a>
                    <a class="lateral-enlace" href="{{ route('fees.index') }}"><span class="icono icono-tarifas" aria-hidden="true"></span>Tarifas</a>
                @endcan
                @can('users.view')
                    <a class="lateral-enlace activo" href="{{ route('users.index') }}" aria-current="page"><span class="icono icono-usuarios" aria-hidden="true"></span>Usuarios</a>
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
                @can('users.view')
                    <a class="enlace-volver" href="{{ route('users.index') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a usuarios</a>
                @else
                    <a class="enlace-volver" href="{{ route('dashboard') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver al panel</a>
                @endcan
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-usuarios" aria-hidden="true"></span></span>
                    <div>
                        <h1>Crear usuario</h1>
                        <p>Registre una cuenta de acceso para el personal.</p>
                    </div>
                </div>
                <section class="panel panel-formulario" aria-label="Datos del usuario">
                    @if ($errors->any())
                        <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                    @endif
                    <form method="POST" action="{{ route('users.store') }}">
                        @csrf
                        <div class="campo"><label for="name">Nombre</label><input id="name" name="name" value="{{ old('name') }}" maxlength="255" required></div>
                        <div class="campo"><label for="email">Correo electrónico</label><input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="255" required></div>
                        <div class="campo"><label for="role">Rol</label><select id="role" name="role" required><option value="">Seleccione un rol</option>@foreach ($roles as $role)<option value="{{ $role }}" @selected(old('role') === $role)>{{ $role }}</option>@endforeach</select></div>
                        <div class="campo"><label for="password">Contraseña</label><div class="campo-contrasena"><input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required><button class="boton-ojo" type="button" data-campo="password" aria-label="Mostrar contraseña" aria-pressed="false" hidden><span class="icono" aria-hidden="true"></span></button></div></div>
                        <div class="campo"><label for="password_confirmation">Confirmar contraseña</label><div class="campo-contrasena"><input id="password_confirmation" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required><button class="boton-ojo" type="button" data-campo="password_confirmation" aria-label="Mostrar contraseña" aria-pressed="false" hidden><span class="icono" aria-hidden="true"></span></button></div></div>
                        <div class="acciones">
                            <button class="boton boton-principal" type="submit">Crear usuario</button>
                            @can('users.view')
                                <a class="boton boton-secundario" href="{{ route('users.index') }}">Cancelar</a>
                            @else
                                <a class="boton boton-secundario" href="{{ route('dashboard') }}">Cancelar</a>
                            @endcan
                        </div>
                    </form>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
