<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registrar certificación | Tesorería IHER</title>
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
                    <a class="lateral-enlace activo" href="{{ route('document-requests.index') }}" aria-current="page"><span class="icono icono-matricular" aria-hidden="true"></span>Certificaciones</a>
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
                @can('document-requests.view')
                    <a class="enlace-volver" href="{{ route('document-requests.index') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a certificaciones</a>
                @endcan
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-recibos" aria-hidden="true"></span></span>
                    <div>
                        <h1>Registrar certificación</h1>
                        <p>Busque primero a la persona: puede ser un estudiante actual, anterior o alguien que ya pidió un documento. El precio sale del tipo de documento.</p>
                    </div>
                </div>
                @if (session('status'))
                    <p class="exito" role="status">{{ session('status') }}</p>
                @endif
                @if ($errors->any())
                    <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                @if ($person === null && ! $creatingNewPerson)
                    <section class="panel" aria-label="Buscar persona">
                        <form method="GET" action="{{ route('document-requests.create') }}" class="herramientas-formulario">
                            <div class="campo-icono">
                                <label class="solo-lectores" for="search">Buscar por DNI o nombre</label>
                                <span class="icono icono-buscar" aria-hidden="true"></span>
                                <input id="search" type="search" name="search" value="{{ $search }}" maxlength="100" placeholder="Buscar por DNI o nombre..." required>
                            </div>
                            <button class="boton boton-secundario" type="submit"><span class="icono icono-filtro" aria-hidden="true"></span>Buscar</button>
                            <a class="boton boton-principal" href="{{ route('document-requests.create', ['new' => 1]) }}"><span class="icono icono-mas" aria-hidden="true"></span>Registrar persona nueva</a>
                        </form>
                    </section>
                    @if ($searched)
                        <section class="panel" aria-label="Personas encontradas">
                            <div class="tabla-contenedor">
                                <table>
                                    <thead><tr><th>Persona</th><th>DNI</th>@if ($canViewEnrollments)<th>Matrículas</th>@endif<th>Solicitudes previas</th><th class="columna-acciones">Acciones</th></tr></thead>
                                    <tbody>
                                        @forelse ($found as $candidate)
                                            <tr>
                                                <td>{{ $candidate->first_names }} {{ $candidate->last_names }}</td>
                                                <td>{{ $candidate->formatted_dni ?? 'Sin DNI' }}</td>
                                                @if ($canViewEnrollments)
                                                    <td>
                                                        @forelse ($candidate->enrollments->sortByDesc(fn ($enrollment) => $enrollment->academicYear->year) as $enrollment)
                                                            {{ $enrollment->academicYear->year }} · {{ $enrollment->grade->name }}@if (! $loop->last)<br>@endif
                                                        @empty
                                                            Sin matrículas
                                                        @endforelse
                                                    </td>
                                                @endif
                                                <td>
                                                    @forelse ($candidate->documentRequests as $previous)
                                                        {{ $previous->chargeConcept->name }} ({{ $previous->status->value }})@if (! $loop->last)<br>@endif
                                                    @empty
                                                        Ninguna
                                                    @endforelse
                                                </td>
                                                <td class="celda-acciones">
                                                    <a class="boton boton-secundario boton-pequeno" href="{{ route('document-requests.create', ['student_id' => $candidate->id]) }}">Elegir</a>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr><td class="tabla-vacia" colspan="{{ $canViewEnrollments ? 5 : 4 }}">No se encontró a nadie con «{{ $search }}». Puede registrar a la persona como nueva.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    @endif
                @else
                    <form method="POST" action="{{ route('document-requests.store') }}">
                        @csrf
                        <input type="hidden" name="submission_token" value="{{ $submissionToken }}">
                        @if ($person)
                            <input type="hidden" name="student_id" value="{{ $person->id }}">
                            <section class="panel" aria-labelledby="persona">
                                <h2 id="persona">Persona</h2>
                                <dl class="ficha ficha-doble">
                                    <div><dt>Nombre</dt><dd>{{ $person->first_names }} {{ $person->last_names }}</dd></div>
                                    <div><dt>DNI</dt><dd>{{ $person->formatted_dni ?? 'Sin DNI' }}</dd></div>
                                    @if ($canViewEnrollments)
                                        <div><dt>Matrículas</dt><dd>
                                            @forelse ($person->enrollments->sortByDesc(fn ($enrollment) => $enrollment->academicYear->year) as $enrollment)
                                                {{ $enrollment->academicYear->year }} · {{ $enrollment->grade->name }}@if (! $loop->last)<br>@endif
                                            @empty
                                                Sin matrículas
                                            @endforelse
                                        </dd></div>
                                    @endif
                                    <div><dt>Solicitudes previas</dt><dd>
                                        @forelse ($person->documentRequests as $previous)
                                            {{ $previous->chargeConcept->name }} ({{ $previous->status->value }})@if (! $loop->last)<br>@endif
                                        @empty
                                            Ninguna
                                        @endforelse
                                    </dd></div>
                                </dl>
                                <a class="boton boton-secundario" href="{{ route('document-requests.create') }}">Elegir a otra persona</a>
                            </section>
                        @else
                            <section class="panel" aria-labelledby="persona-nueva">
                                <h2 id="persona-nueva">Persona nueva</h2>
                                @if ($sameNames->isNotEmpty())
                                    <p class="aviso">Ya existe alguien con los mismos nombres y apellidos:</p>
                                    <ul>
                                        @foreach ($sameNames as $same)
                                            <li>{{ $same->first_names }} {{ $same->last_names }} · {{ $same->formatted_dni ?? 'Sin DNI' }} · <a href="{{ route('document-requests.create', ['student_id' => $same->id]) }}">Elegir a esta persona</a></li>
                                        @endforeach
                                    </ul>
                                    <div class="campo">
                                        <label for="confirm_different"><input id="confirm_different" name="confirm_different" type="checkbox" value="1" @checked(old('confirm_different'))> Es una persona diferente</label>
                                    </div>
                                @endif
                                <div class="campo">
                                    <label for="first_names">Nombres</label>
                                    <input id="first_names" name="first_names" type="text" value="{{ old('first_names') }}" maxlength="100" required>
                                </div>
                                <div class="campo">
                                    <label for="last_names">Apellidos</label>
                                    <input id="last_names" name="last_names" type="text" value="{{ old('last_names') }}" maxlength="100" required>
                                </div>
                                <div class="campo">
                                    <label for="dni">DNI (opcional)</label>
                                    <input id="dni" name="dni" type="text" value="{{ old('dni') }}" maxlength="20" inputmode="numeric">
                                </div>
                                <div class="campo">
                                    <label for="phone">Teléfono (opcional)</label>
                                    <input id="phone" name="phone" type="text" value="{{ old('phone') }}" maxlength="20">
                                </div>
                                <a class="boton boton-secundario" href="{{ route('document-requests.create') }}">Buscar de nuevo</a>
                            </section>
                        @endif
                        @if ($concepts->isEmpty())
                            <p class="aviso">No hay tipos de documento con precio. Registre un concepto de tipo Otro con precio de venta al público en «Conceptos de cobro».</p>
                        @else
                            <section class="panel" aria-labelledby="datos-solicitud">
                                <h2 id="datos-solicitud">Documento y datos declarados (sin verificar)</h2>
                                <div class="campo">
                                    <label for="charge_concept_id">Tipo de documento</label>
                                    <select id="charge_concept_id" name="charge_concept_id" required>
                                        <option value="">Seleccione</option>
                                        @foreach ($concepts as $concept)
                                            <option value="{{ $concept['id'] }}" @selected((string) old('charge_concept_id') === (string) $concept['id'])>{{ $concept['name'] }} — {{ $concept['price'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="campo">
                                    <label for="declared_year">Año que dice haber estudiado (1950 a {{ $maxYear }})</label>
                                    <input id="declared_year" name="declared_year" type="text" inputmode="numeric" value="{{ old('declared_year') }}" maxlength="4">
                                </div>
                                <div class="campo">
                                    <label for="declared_grade">Grado declarado</label>
                                    <input id="declared_grade" name="declared_grade" type="text" value="{{ old('declared_grade') }}" maxlength="100">
                                </div>
                                <div class="campo">
                                    <label for="declared_career">Carrera declarada</label>
                                    <input id="declared_career" name="declared_career" type="text" value="{{ old('declared_career') }}" maxlength="150">
                                </div>
                                <div class="campo">
                                    <label for="notes">Observaciones</label>
                                    <input id="notes" name="notes" type="text" value="{{ old('notes') }}" maxlength="500">
                                </div>
                            </section>
                            <section class="panel" aria-labelledby="pago">
                                <h2 id="pago">Pago</h2>
                                <div class="campo">
                                    <label for="payer_name">Pagado por (si es otra persona)</label>
                                    <input id="payer_name" name="payer_name" type="text" value="{{ old('payer_name') }}" maxlength="255">
                                </div>
                                <div class="campo">
                                    <label for="payer_dni">DNI del pagador (opcional)</label>
                                    <input id="payer_dni" name="payer_dni" type="text" value="{{ old('payer_dni') }}" maxlength="20" inputmode="numeric">
                                </div>
                                <div class="fila-pago">
                                    <div class="campo">
                                        <label for="payment_method">Forma de pago</label>
                                        <select id="payment_method" name="payment_method" required>
                                            <option value="">Seleccione</option>
                                            @foreach ($paymentMethods as $method)
                                                <option value="{{ $method->value }}" @selected(old('payment_method', count($paymentMethods) === 1 ? $method->value : null) === $method->value)>{{ $method->value }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="campo">
                                        <label for="payment_reference">Referencia (opcional)</label>
                                        <input id="payment_reference" name="payment_reference" type="text" value="{{ old('payment_reference') }}" maxlength="100">
                                    </div>
                                </div>
                                @if ($canVerify)
                                    <div class="campo">
                                        <label for="deliver_now"><input id="deliver_now" name="deliver_now" type="checkbox" value="1" @checked(old('deliver_now'))> Ya verifiqué los antecedentes; entregar ahora</label>
                                    </div>
                                @endif
                                <div class="acciones">
                                    <button class="boton boton-principal" type="submit"><span class="icono icono-cobrar" aria-hidden="true"></span>Cobrar y registrar solicitud</button>
                                    <a class="boton boton-secundario" href="{{ route('document-requests.create') }}">Cancelar</a>
                                </div>
                            </section>
                        @endif
                    </form>
                @endif
            </main>
        </div>
    </div>
</body>
</html>
