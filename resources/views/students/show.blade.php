<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ficha de estudiante | Tesorería IHER</title>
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
                        <h1>{{ $student->first_names }} {{ $student->last_names }}</h1>
                        <p>Ficha del estudiante.</p>
                    </div>
                </div>
                @if (session('status'))
                    <p class="exito" role="status">{{ session('status') }}</p>
                @endif
                <div class="acciones">
                    @can('students.update')
                        <a class="boton boton-secundario" href="{{ route('students.edit', $student) }}"><span class="icono icono-editar" aria-hidden="true"></span>Editar datos</a>
                    @endcan
                    @can('enrollments.create')
                        <a class="boton boton-secundario" href="{{ route('enrollments.create', $student) }}"><span class="icono icono-matricular" aria-hidden="true"></span>Matricular</a>
                    @endcan
                    @can('charges.view')
                        <a class="boton boton-secundario" href="{{ route('students.account', $student) }}"><span class="icono icono-cuenta" aria-hidden="true"></span>Estado de cuenta</a>
                    @endcan
                    @can('payments.create')
                        <a class="boton boton-principal" href="{{ route('students.payments.create', $student) }}"><span class="icono icono-cobrar" aria-hidden="true"></span>Cobrar</a>
                    @endcan
                </div>
                <section class="panel" aria-labelledby="datos-personales">
                    <h2 id="datos-personales">Datos personales</h2>
                    <dl class="ficha ficha-doble">
                        <div><dt>Nombres</dt><dd>{{ $student->first_names }}</dd></div>
                        <div><dt>Apellidos</dt><dd>{{ $student->last_names }}</dd></div>
                        <div><dt>DNI</dt><dd>{{ $student->formatted_dni ?? 'Sin DNI' }}</dd></div>
                        <div><dt>Fecha de nacimiento</dt><dd>{{ $student->birth_date?->format('d/m/Y') ?? 'No registrado' }}</dd></div>
                        <div><dt>Teléfono</dt><dd>{{ $student->phone ?? 'No registrado' }}</dd></div>
                        <div><dt>Dirección</dt><dd>{{ $student->address ?? 'No registrado' }}</dd></div>
                    </dl>
                </section>
                @can('enrollments.view')
                    <section class="panel" aria-labelledby="matriculas">
                        <h2 id="matriculas">Matrículas</h2>
                        @if ($errors->any())
                            <div class="error" role="alert">
                                @foreach ($errors->all() as $error)
                                    <p>{{ $error }}</p>
                                @endforeach
                            </div>
                        @endif
                        <div class="tabla-contenedor">
                            <table>
                                <thead><tr><th>Año</th><th>Grado</th><th>Carrera</th><th>Jornada</th><th>Sección</th><th>Fecha de matrícula</th><th>Estado</th><th>Resultado</th>@canany(['enrollments.update', 'charges.create'])<th>Acciones</th>@endcanany</tr></thead>
                                <tbody>
                                    @forelse ($enrollments as $enrollment)
                                        <tr>
                                            <td>{{ $enrollment->academicYear->year }}</td>
                                            <td>{{ $enrollment->grade->name }}</td>
                                            <td>{{ $enrollment->career?->name ?? '—' }}</td>
                                            <td>{{ $enrollment->shift?->name ?? '—' }}</td>
                                            <td>{{ $enrollment->section?->name ?? '—' }}</td>
                                            <td>{{ $enrollment->enrolled_on->format('d/m/Y') }}</td>
                                            <td>
                                                <span class="insignia {{ $enrollment->isWithdrawn() ? 'insignia-roja' : ($enrollment->isFinished() ? 'insignia-gris' : 'insignia-verde') }}">{{ $enrollment->administrativeStatusLabel() }}</span>
                                                @if ($enrollment->withdrawn_on)
                                                    <br>Retiro: {{ $enrollment->withdrawn_on->format('d/m/Y') }}
                                                @endif
                                                @if ($enrollment->withdrawal_reason)
                                                    <br>Motivo: {{ $enrollment->withdrawal_reason }}
                                                @endif
                                            </td>
                                            <td>
                                                @if ($enrollment->isWithdrawn())
                                                    —
                                                @elseif ($enrollment->academic_result === null)
                                                    <span class="insignia insignia-gris">Pendiente</span>
                                                @else
                                                    @if (in_array($enrollment->id, $graduateIds, true))
                                                        <span class="insignia insignia-verde">{{ $enrollment->academic_result->value }} · Egresado</span>
                                                        <span class="insignia insignia-verde">Egresado</span>
                                                    @else
                                                        <span class="insignia {{ $enrollment->academic_result === \App\Enums\AcademicResult::Approved ? 'insignia-verde' : 'insignia-roja' }}">{{ $enrollment->academic_result->value }}</span>
                                                    @endif
                                                @endif
                                            </td>
                                            @canany(['enrollments.update', 'charges.create'])
                                                <td class="celda-botones celda-botones-envolver">
                                                    @can('enrollments.update')
                                                        <a class="boton boton-secundario boton-pequeno" href="{{ route('enrollments.edit', $enrollment) }}"><span class="icono icono-editar" aria-hidden="true"></span>Corregir</a>
                                                        @if ($enrollment->isCurrent())
                                                            <a class="boton boton-secundario boton-pequeno" href="{{ route('enrollments.withdraw.form', $enrollment) }}"><span class="icono icono-salir" aria-hidden="true"></span>Retirar</a>
                                                        @elseif ($enrollment->isWithdrawn())
                                                            <a class="boton boton-secundario boton-pequeno" href="{{ route('enrollments.reenter.form', $enrollment) }}"><span class="icono icono-volver" aria-hidden="true"></span>Reingresar</a>
                                                        @endif
                                                    @endcan
                                                    @if ($enrollment->isEnrolled())
                                                        @can('charges.create')
                                                            <a class="boton boton-principal boton-pequeno" href="{{ route('enrollments.charges.preview', $enrollment) }}"><span class="icono icono-mas" aria-hidden="true"></span>Generar cargos</a>
                                                        @endcan
                                                    @endif
                                                </td>
                                            @endcanany
                                        </tr>
                                    @empty
                                        <tr><td colspan="{{ auth()->user()->canAny(['enrollments.update', 'charges.create']) ? 9 : 8 }}">Sin matrículas registradas.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </section>
                @endcan
                @can('document-requests.view')
                    <section class="panel" aria-labelledby="solicitudes-documentos">
                        <h2 id="solicitudes-documentos">Solicitudes de documentos</h2>
                        <div class="tabla-contenedor">
                            <table>
                                <thead><tr><th>Fecha</th><th>Documento</th><th>Recibo</th><th>Estado</th><th class="columna-acciones">Acciones</th></tr></thead>
                                <tbody>
                                    @forelse ($documentRequests as $documentRequest)
                                        <tr>
                                            <td>{{ $documentRequest->created_at->format('d/m/Y') }}</td>
                                            <td>{{ $documentRequest->chargeConcept->name }}</td>
                                            <td>{{ $documentRequest->receipt->formatted_number }}@if ($documentRequest->receipt->isVoided()) <span class="insignia insignia-roja">Anulado</span>@endif</td>
                                            <td><span class="insignia {{ $documentRequest->status->badgeClass() }}">{{ $documentRequest->status->value }}</span></td>
                                            <td class="celda-acciones"><a class="boton boton-icono" href="{{ route('document-requests.show', $documentRequest) }}" title="Ver" aria-label="Ver"><span class="icono icono-ver" aria-hidden="true"></span><span class="solo-lectores">Ver</span></a></td>
                                        </tr>
                                    @empty
                                        <tr><td class="tabla-vacia" colspan="5">Sin solicitudes de documentos.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </section>
                @endcan
            </main>
        </div>
    </div>
</body>
</html>
