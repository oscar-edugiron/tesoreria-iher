<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crear tarifa | Tesorería IHER</title>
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
                    <a class="lateral-enlace" href="{{ route('year-closing.index') }}"><span class="icono icono-cierre-anio" aria-hidden="true"></span>Cierre de año</a>
                @endcan
                @can('fees.manage')
                    <a class="lateral-enlace" href="{{ route('charge-concepts.index') }}"><span class="icono icono-conceptos" aria-hidden="true"></span>Conceptos de cobro</a>
                    <a class="lateral-enlace activo" href="{{ route('fees.index') }}" aria-current="page"><span class="icono icono-tarifas" aria-hidden="true"></span>Tarifas</a>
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
                <a class="enlace-volver" href="{{ route('fees.index') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a tarifas</a>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-tarifas" aria-hidden="true"></span></span>
                    <div>
                        <h1>Crear tarifa</h1>
                        <p>Defina el monto de un concepto para un año y un grado.</p>
                    </div>
                </div>
                <section class="panel panel-formulario" aria-label="Datos de la tarifa">
                    @if ($errors->any())
                        <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                    @endif
                    @if (count($missing) > 0)
                        <div class="aviso" role="status">
                            <p>No se puede crear una tarifa todavía.</p>
                            @foreach ($missing as $message)
                                <p>{{ $message }}</p>
                            @endforeach
                        </div>
                    @else
                        <form method="POST" action="{{ route('fees.store') }}">
                            @csrf
                            <div class="campo">
                                <label for="academic_year_id">Año académico</label>
                                <select id="academic_year_id" name="academic_year_id" required>
                                    <option value="">Seleccione</option>
                                    @foreach ($academicYears as $academicYear)
                                        <option value="{{ $academicYear->id }}" @selected((string) old('academic_year_id') === (string) $academicYear->id)>{{ $academicYear->year }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="campo">
                                <label for="grade_id">Grado</label>
                                <select id="grade_id" name="grade_id" required>
                                    <option value="">Seleccione</option>
                                    @foreach ($grades as $grade)
                                        <option value="{{ $grade->id }}" @selected((string) old('grade_id') === (string) $grade->id)>{{ $grade->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="campo">
                                <label for="career_id">Carrera (opcional)</label>
                                <select id="career_id" name="career_id">
                                    <option value="">Sin carrera</option>
                                    @foreach ($careers as $career)
                                        <option value="{{ $career->id }}" @selected((string) old('career_id') === (string) $career->id)>{{ $career->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="campo">
                                <label for="charge_concept_id">Concepto de cobro</label>
                                <select id="charge_concept_id" name="charge_concept_id" required>
                                    <option value="">Seleccione</option>
                                    @foreach ($chargeConcepts as $chargeConcept)
                                        <option value="{{ $chargeConcept->id }}" @selected((string) old('charge_concept_id') === (string) $chargeConcept->id)>{{ $chargeConcept->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="campo"><label for="amount">Monto en lempiras (máximo 2 decimales)</label><input id="amount" name="amount" type="text" inputmode="decimal" value="{{ old('amount') }}" required></div>
                            <div class="acciones">
                                <button class="boton boton-principal" type="submit">Crear tarifa</button>
                                <a class="boton boton-secundario" href="{{ route('fees.index') }}">Cancelar</a>
                            </div>
                        </form>
                    @endif
                    @if (count($missing) > 0)
                        <div class="acciones">
                            <a class="boton boton-secundario" href="{{ route('fees.index') }}">Cancelar</a>
                        </div>
                    @endif
                </section>
            </main>
        </div>
    </div>
</body>
</html>
