<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Solicitud de documento | Tesorería IHER</title>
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
                        <h1>{{ $documentRequest->chargeConcept->name }}</h1>
                        <p>{{ $documentRequest->student->first_names }} {{ $documentRequest->student->last_names }} · <span class="insignia {{ $documentRequest->status->badgeClass() }}">{{ $documentRequest->status->value }}</span></p>
                    </div>
                </div>
                @if (session('status'))
                    <p class="exito" role="status">{{ session('status') }}</p>
                @endif
                @if ($errors->any())
                    <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                <div class="acciones">
                    @can('receipts.view')
                        <a class="boton boton-secundario" href="{{ route('receipts.show', $documentRequest->receipt) }}"><span class="icono icono-recibos" aria-hidden="true"></span>Ver recibo n.º {{ $documentRequest->receipt->formatted_number }}</a>
                    @endcan
                    @can('students.view')
                        <a class="boton boton-secundario" href="{{ route('students.show', $documentRequest->student) }}"><span class="icono icono-estudiantes" aria-hidden="true"></span>Ficha de la persona</a>
                    @endcan
                    @can('charges.view')
                        <a class="boton boton-secundario" href="{{ route('students.account', $documentRequest->student) }}"><span class="icono icono-cuenta" aria-hidden="true"></span>Estado de cuenta</a>
                    @endcan
                </div>
                <section class="panel" aria-labelledby="persona">
                    <h2 id="persona">Persona</h2>
                    <dl class="ficha ficha-doble">
                        <div><dt>Nombres</dt><dd>{{ $documentRequest->student->first_names }}</dd></div>
                        <div><dt>Apellidos</dt><dd>{{ $documentRequest->student->last_names }}</dd></div>
                        <div><dt>DNI</dt><dd>{{ $documentRequest->student->formatted_dni ?? 'Sin DNI' }}</dd></div>
                        <div><dt>Teléfono</dt><dd>{{ $documentRequest->student->phone ?? 'No registrado' }}</dd></div>
                    </dl>
                </section>
                <section class="panel" aria-labelledby="datos-declarados">
                    <h2 id="datos-declarados">Datos declarados (declarado, sin verificar)</h2>
                    <dl class="ficha ficha-doble">
                        <div><dt>Año que dice haber estudiado</dt><dd>{{ $documentRequest->declared_year ?? 'No indicado' }}</dd></div>
                        <div><dt>Grado declarado</dt><dd>{{ $documentRequest->declared_grade ?? 'No indicado' }}</dd></div>
                        <div><dt>Carrera declarada</dt><dd>{{ $documentRequest->declared_career ?? 'No indicada' }}</dd></div>
                        <div><dt>Observaciones</dt><dd>{{ $documentRequest->notes ?? 'Sin observaciones' }}</dd></div>
                        <div><dt>Pagado por</dt><dd>{{ $documentRequest->payer_name ?? 'La misma persona' }}</dd></div>
                        <div><dt>DNI del pagador</dt><dd>{{ $documentRequest->payer_dni ?? 'No indicado' }}</dd></div>
                    </dl>
                </section>
                <section class="panel" aria-labelledby="cobro">
                    <h2 id="cobro">Cobro</h2>
                    <dl class="ficha ficha-doble">
                        <div><dt>Recibo</dt><dd>n.º {{ $documentRequest->receipt->formatted_number }}@if ($documentRequest->receipt->isVoided()) <span class="insignia insignia-roja">Anulado</span>@else <span class="insignia insignia-verde">Emitido</span>@endif</dd></div>
                        <div><dt>Monto</dt><dd>{{ $documentRequest->receipt->formatted_total }}</dd></div>
                        <div><dt>Fecha</dt><dd>{{ $documentRequest->receipt->issued_at->format('d/m/Y H:i') }}</dd></div>
                        <div><dt>Registrada por</dt><dd>{{ $documentRequest->creator->name }}</dd></div>
                        <div><dt>Saldo del cargo</dt><dd>Pagado: {{ \App\Support\Money::format($charge->paidTotal()) }} · Pendiente: {{ \App\Support\Money::format($charge->pendingTotal()) }}</dd></div>
                    </dl>
                    @if ($documentRequest->receipt->isVoided())
                        <p class="aviso">El recibo está anulado ({{ $documentRequest->receipt->void_reason }}): el cargo quedó pendiente a nombre de la persona. La solicitud no se anula sola; puede rechazarla con motivo.</p>
                    @endif
                    <p class="aviso">Pagar no verifica los estudios declarados.</p>
                </section>
                <section class="panel" aria-labelledby="verificacion">
                    <h2 id="verificacion">Verificación</h2>
                    <dl class="ficha ficha-doble">
                        <div><dt>Estado</dt><dd><span class="insignia {{ $documentRequest->status->badgeClass() }}">{{ $documentRequest->status->value }}</span></dd></div>
                        @if ($documentRequest->verified_at)
                            <div><dt>{{ $documentRequest->status === \App\Enums\DocumentRequestStatus::Rejected ? 'Rechazada el' : 'Verificada el' }}</dt><dd>{{ $documentRequest->verified_at->format('d/m/Y H:i') }} · {{ $documentRequest->verifier?->name }}</dd></div>
                        @endif
                        @if ($documentRequest->rejection_reason)
                            <div><dt>Motivo del rechazo</dt><dd>{{ $documentRequest->rejection_reason }}</dd></div>
                        @endif
                        @if ($documentRequest->verifiedEnrollment)
                            <div><dt>Matrícula de respaldo</dt><dd>{{ $documentRequest->verifiedEnrollment->academicYear->year }} · {{ $documentRequest->verifiedEnrollment->grade->name }}</dd></div>
                        @endif
                        @if ($documentRequest->delivered_at)
                            <div><dt>Entregada el</dt><dd>{{ $documentRequest->delivered_at->format('d/m/Y H:i') }} · {{ $documentRequest->deliverer?->name }}</dd></div>
                        @endif
                    </dl>
                    @can('document-requests.verify')
                        @if ($documentRequest->status === \App\Enums\DocumentRequestStatus::PendingVerification)
                            <form method="POST" action="{{ route('document-requests.verify', $documentRequest) }}">
                                @csrf
                                @method('PATCH')
                                <div class="campo">
                                    <label for="enrollment_id">Matrícula de respaldo (opcional)</label>
                                    <select id="enrollment_id" name="enrollment_id">
                                        <option value="">Sin matrícula de respaldo</option>
                                        @foreach ($enrollments as $enrollment)
                                            <option value="{{ $enrollment->id }}" @selected((string) old('enrollment_id') === (string) $enrollment->id)>{{ $enrollment->academicYear->year }} · {{ $enrollment->grade->name }}{{ $enrollment->career ? ' · '.$enrollment->career->name : '' }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="acciones">
                                    <button class="boton boton-principal" type="submit"><span class="icono icono-ok" aria-hidden="true"></span>Verificar solicitud</button>
                                </div>
                            </form>
                            <form method="POST" action="{{ route('document-requests.reject', $documentRequest) }}">
                                @csrf
                                @method('PATCH')
                                <div class="campo">
                                    <label for="rejection_reason">Motivo del rechazo</label>
                                    <input id="rejection_reason" name="rejection_reason" type="text" value="{{ old('rejection_reason') }}" maxlength="255" required>
                                </div>
                                <div class="acciones">
                                    <button class="boton boton-peligro" type="submit"><span class="icono icono-anular" aria-hidden="true"></span>Rechazar solicitud</button>
                                </div>
                            </form>
                        @elseif ($documentRequest->status === \App\Enums\DocumentRequestStatus::Verified)
                            @if (bccomp($charge->pendingTotal(), '0', 2) > 0)
                                <p class="aviso">No se puede entregar: el cobro del documento está pendiente.</p>
                            @else
                                <form method="POST" action="{{ route('document-requests.deliver', $documentRequest) }}">
                                    @csrf
                                    @method('PATCH')
                                    <div class="acciones">
                                        <button class="boton boton-principal" type="submit"><span class="icono icono-ok" aria-hidden="true"></span>Marcar como entregada</button>
                                    </div>
                                </form>
                            @endif
                        @endif
                    @endcan
                </section>
            </main>
        </div>
    </div>
</body>
</html>
