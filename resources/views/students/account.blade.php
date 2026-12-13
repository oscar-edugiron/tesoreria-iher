<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Estado de cuenta | Tesorería IHER</title>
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
                <a class="enlace-volver" href="{{ route('students.show', $student) }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a la ficha</a>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-cuenta" aria-hidden="true"></span></span>
                    <div>
                        <h1>{{ $student->first_names }} {{ $student->last_names }}</h1>
                        <p>Estado de cuenta · DNI: {{ $student->formatted_dni ?? 'Sin DNI' }}</p>
                    </div>
                </div>
                @if (session('status'))
                    <p class="exito" role="status">{{ session('status') }}</p>
                @endif
                @if ($errors->any())
                    <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                <div class="acciones">
                    @can('payments.create')
                        <a class="boton boton-principal" href="{{ route('students.payments.create', $student) }}"><span class="icono icono-cobrar" aria-hidden="true"></span>Cobrar</a>
                    @endcan
                    @can('charges.create')
                        <a class="boton boton-secundario" href="{{ route('students.charges.create', $student) }}"><span class="icono icono-mas" aria-hidden="true"></span>Registrar otro cobro</a>
                    @endcan
                    <a class="boton boton-secundario" href="{{ route('students.show', $student) }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a la ficha</a>
                </div>
                <div class="estadisticas">
                    <div class="estadistica">
                        <span class="estadistica-icono"><span class="icono icono-cuenta" aria-hidden="true"></span></span>
                        <div>
                            <span class="estadistica-etiqueta">Total cargado</span>
                            <span class="estadistica-numero">{{ $formattedTotal }}</span>
                        </div>
                    </div>
                    <div class="estadistica">
                        <span class="estadistica-icono estadistica-icono-verde"><span class="icono icono-ok" aria-hidden="true"></span></span>
                        <div>
                            <span class="estadistica-etiqueta">Total pagado</span>
                            <span class="estadistica-numero">{{ $formattedPaidTotal }}</span>
                        </div>
                    </div>
                    <div class="estadistica">
                        <span class="estadistica-icono estadistica-icono-gris"><span class="icono icono-reloj" aria-hidden="true"></span></span>
                        <div>
                            <span class="estadistica-etiqueta">Total pendiente</span>
                            <span class="estadistica-numero">{{ $formattedPendingTotal }}</span>
                        </div>
                    </div>
                </div>
                <section class="panel" aria-label="Cargos del estudiante">
                    @if ($rows->isEmpty())
                        <p>No hay cargos registrados.</p>
                    @else
                        <div class="tabla-contenedor">
                            <table>
                                <thead><tr><th>Descripción</th><th>Concepto</th><th>Año</th><th>Monto</th><th>Pagado</th><th>Pendiente</th>@can('charges.void')<th class="columna-acciones">Acciones</th>@endcan</tr></thead>
                                <tbody>
                                    @foreach ($rows as $row)
                                        <tr data-charge="{{ $row['charge']->id }}">
                                            <td>{{ $row['charge']->description }}</td>
                                            <td>{{ $row['charge']->chargeConcept->name }}</td>
                                            <td>{{ $row['year'] ?? '—' }}</td>
                                            <td>{{ $row['charge']->formatted_amount }}</td>
                                            <td>{{ $row['formattedPaid'] }}</td>
                                            <td>{{ $row['formattedPending'] }}</td>
                                            @can('charges.void')
                                                <td class="celda-acciones">@if ($row['canVoid'])<a class="boton boton-peligro boton-pequeno" href="{{ route('charges.void.form', $row['charge']) }}"><span class="icono icono-anular" aria-hidden="true"></span>Anular</a>@endif</td>
                                            @endcan
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
                @can('receipts.view')
                    <section class="panel" aria-labelledby="recibos">
                        <h2 id="recibos">Recibos</h2>
                        @if ($receipts->isEmpty())
                            <p>Sin recibos.</p>
                        @else
                            <div class="tabla-contenedor">
                                <table>
                                    <thead><tr><th>Número</th><th>Fecha</th><th>Total</th><th>Forma de pago</th><th>Estado</th><th class="columna-acciones">Acciones</th></tr></thead>
                                    <tbody>
                                        @foreach ($receipts as $receipt)
                                            <tr>
                                                <td>{{ $receipt->formatted_number }}</td>
                                                <td>{{ $receipt->issued_at->format('d/m/Y H:i') }}</td>
                                                <td>{{ $receipt->formatted_total }}</td>
                                                <td>{{ $receipt->payment_method->value }}</td>
                                                <td><span class="insignia {{ $receipt->isVoided() ? 'insignia-roja' : 'insignia-verde' }}">{{ $receipt->status->value }}</span></td>
                                                <td class="celda-acciones"><a class="boton boton-secundario boton-pequeno" href="{{ route('receipts.show', $receipt) }}"><span class="icono icono-ver" aria-hidden="true"></span>Ver</a></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </section>
                @endcan
                @if ($voidedCharges->isNotEmpty())
                    <section class="panel" aria-labelledby="cargos-anulados">
                        <h2 id="cargos-anulados">Cargos anulados</h2>
                        <div class="tabla-contenedor">
                            <table>
                                <thead><tr><th>Descripción</th><th>Monto</th><th>Fecha</th><th>Anulado por</th><th>Motivo</th></tr></thead>
                                <tbody>
                                    @foreach ($voidedCharges as $charge)
                                        <tr>
                                            <td>{{ $charge->description }}</td>
                                            <td>{{ $charge->formatted_amount }}</td>
                                            <td>{{ $charge->voided_at->format('d/m/Y H:i') }}</td>
                                            <td>{{ $charge->voider->name }}</td>
                                            <td>{{ $charge->void_reason }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>
                @endif
            </main>
        </div>
    </div>
</body>
</html>
