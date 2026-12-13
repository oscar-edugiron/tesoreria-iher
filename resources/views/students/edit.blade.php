<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editar estudiante | Tesorería IHER</title>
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
                    <a class="lateral-enlace activo" href="{{ route('students.index') }}" aria-current="page"><span class="icono icono-estudiantes" aria-hidden="true"></span>Estudiantes</a>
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
                <a class="enlace-volver" href="{{ route('students.index') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a estudiantes</a>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-estudiantes" aria-hidden="true"></span></span>
                    <div>
                        <h1>Editar estudiante</h1>
                        <p>Actualice los datos personales del estudiante.</p>
                    </div>
                </div>
                <section class="panel panel-formulario" aria-label="Datos del estudiante">
                    @if ($errors->any())
                        <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                    @endif
                    <form method="POST" action="{{ route('students.update', $student) }}">
                        @csrf
                        @method('PUT')
                        <div class="campo"><label for="first_names">Nombres</label><input id="first_names" name="first_names" value="{{ old('first_names', $student->first_names) }}" maxlength="100" required></div>
                        <div class="campo"><label for="last_names">Apellidos</label><input id="last_names" name="last_names" value="{{ old('last_names', $student->last_names) }}" maxlength="100" required></div>
                        <div class="campo"><label for="dni">DNI (opcional)</label><input id="dni" name="dni" value="{{ old('dni', $student->formatted_dni) }}" maxlength="15" inputmode="numeric" placeholder="0601-1990-01234"></div>
                        <div class="campo"><label for="birth_date">Fecha de nacimiento (opcional)</label><input id="birth_date" name="birth_date" type="date" value="{{ old('birth_date', $student->birth_date?->format('Y-m-d')) }}"></div>
                        <div class="campo"><label for="phone">Teléfono (opcional)</label><input id="phone" name="phone" value="{{ old('phone', $student->phone) }}" maxlength="20"></div>
                        <div class="campo"><label for="address">Dirección (opcional)</label><input id="address" name="address" value="{{ old('address', $student->address) }}" maxlength="255"></div>
                        @if ($errors->has('confirm_duplicate') || old('confirm_duplicate'))
                            <div class="campo casilla"><input id="confirm_duplicate" name="confirm_duplicate" type="checkbox" value="1" @checked(old('confirm_duplicate'))><label for="confirm_duplicate">Confirmo que es otra persona</label></div>
                        @endif
                        <div class="acciones">
                            <button class="boton boton-principal" type="submit">Guardar cambios</button>
                            <a class="boton boton-secundario" href="{{ route('students.show', $student) }}">Cancelar</a>
                        </div>
                    </form>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
