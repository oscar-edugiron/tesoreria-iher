<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registrar entrega de subsede | Tesorería IHER</title>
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
                    <a class="lateral-enlace activo" href="{{ route('subsedes.home') }}" aria-current="page"><span class="icono icono-subsedes" aria-hidden="true"></span>Subsedes</a>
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
                <a class="enlace-volver" href="{{ route('subsedes.home') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a subsedes</a>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-subsedes" aria-hidden="true"></span></span>
                    <div>
                        <h1>Registrar entrega</h1>
                        <p>Anote el dinero que entrega el tesorero de una subsede. Una entrega cubre un solo concepto.</p>
                    </div>
                </div>
                <section class="panel panel-formulario" aria-label="Datos de la entrega">
                    @if ($errors->any())
                        <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                    @endif
                    @if ($subsedes->isEmpty())
                        <p class="aviso">No hay subsedes activas. Registre o reactive una subsede en el catálogo antes de registrar una entrega.</p>
                    @endif
                    <form method="POST" action="{{ route('subsede-contributions.store') }}">
                        @csrf
                        <input type="hidden" name="submission_token" value="{{ $submissionToken }}">
                        <div class="campo">
                            <label for="subsede_id">Subsede</label>
                            <select id="subsede_id" name="subsede_id" required>
                                <option value="">Seleccione una subsede</option>
                                @foreach ($subsedes as $subsede)
                                    <option value="{{ $subsede->id }}" @selected((string) old('subsede_id') === (string) $subsede->id)>{{ $subsede->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="campo">
                            <label for="academic_year_id">Año académico</label>
                            <select id="academic_year_id" name="academic_year_id" required>
                                <option value="">Seleccione un año</option>
                                @foreach ($years as $year)
                                    <option value="{{ $year->id }}" @selected((string) old('academic_year_id', $years->firstWhere('year', now()->year)?->id) === (string) $year->id)>{{ $year->year }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="campo">
                            <label for="concept">Concepto</label>
                            <select id="concept" name="concept" required>
                                <option value="">Seleccione un concepto</option>
                                @foreach ($concepts as $concept)
                                    <option value="{{ $concept->value }}" @selected(old('concept') === $concept->value)>{{ $concept->value }}</option>
                                @endforeach
                            </select>
                        </div>
                        @php($selectedMonths = array_map('intval', (array) old('months', [])))
                        <fieldset class="campo">
                            <legend>Meses que cubre el aporte</legend>
                            <div class="casillas-meses">
                                @foreach ($months as $number => $name)
                                    <div class="campo casilla"><input id="month_{{ $number }}" type="checkbox" name="months[]" value="{{ $number }}" @checked(in_array($number, $selectedMonths, true))><label for="month_{{ $number }}">{{ $name }}</label></div>
                                @endforeach
                            </div>
                            <p class="ayuda-campo">Solo para «Aporte de mensualidad»: marque al menos un mes. En los demás conceptos no marque ninguno.</p>
                        </fieldset>
                        <div class="campo">
                            <label for="students_count">Cantidad de estudiantes que cubre</label>
                            <input id="students_count" name="students_count" type="number" min="1" max="100000" step="1" value="{{ old('students_count') }}" required>
                        </div>
                        <div class="campo">
                            <label for="amount">Monto total entregado (L)</label>
                            <input id="amount" name="amount" type="text" inputmode="decimal" value="{{ old('amount') }}" required>
                        </div>
                        <div class="campo">
                            <label for="delivered_by">Quién entrega el dinero</label>
                            <input id="delivered_by" name="delivered_by" type="text" value="{{ old('delivered_by') }}" maxlength="150" required>
                        </div>
                        <div class="campo">
                            <label for="notes">Observaciones (opcional)</label>
                            <input id="notes" name="notes" type="text" value="{{ old('notes') }}" maxlength="255">
                        </div>
                        <div class="acciones">
                            <button class="boton boton-principal" type="submit">Registrar entrega</button>
                            <a class="boton boton-secundario" href="{{ route('subsede-contributions.index') }}">Cancelar</a>
                        </div>
                    </form>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
