<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cobrar | Tesorería IHER</title>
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
                @can('charges.view')
                    <div><a class="enlace-volver" href="{{ route('students.account', $student) }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver al estado de cuenta</a></div>
                @endcan
                <div><a class="enlace-volver" href="{{ route('students.show', $student) }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a la ficha</a></div>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-cobrar" aria-hidden="true"></span></span>
                    <div>
                        <h1>Cobrar</h1>
                        <p><strong>{{ $student->first_names }} {{ $student->last_names }}</strong> · DNI: {{ $student->formatted_dni ?? 'Sin DNI' }}</p>
                    </div>
                </div>
                @if ($errors->any())
                    <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                @if ($rows->isEmpty())
                    <p class="aviso">El estudiante no tiene cargos pendientes.</p>
                @else
                    <form method="POST" action="{{ route('students.payments.store', $student) }}">
                        @csrf
                        <input type="hidden" name="submission_token" value="{{ $submissionToken }}">
                        <section class="panel" aria-label="Cargos pendientes">
                            <div class="tabla-contenedor">
                                <table class="tabla-cobro">
                                    <thead><tr><th>Cobrar</th><th>Descripción</th><th>Año</th><th class="monto">Pendiente</th><th class="monto">Monto a pagar</th></tr></thead>
                                    <tbody>
                                        @foreach ($rows as $row)
                                            <tr data-charge="{{ $row['charge']->id }}">
                                                <td><div class="casilla">
                                                    <input id="selected_{{ $row['charge']->id }}" type="checkbox" name="lines[{{ $row['charge']->id }}][selected]" value="1" @checked(old('lines.'.$row['charge']->id.'.selected'))>
                                                    <label for="selected_{{ $row['charge']->id }}">Marcar</label></div>
                                                </td>
                                                <td>{{ $row['charge']->description }}</td>
                                                <td>{{ $row['year'] ?? '—' }}</td>
                                                <td class="monto">{{ $row['formattedPending'] }}</td>
                                                <td class="monto">
                                                    <input type="text" inputmode="decimal" name="lines[{{ $row['charge']->id }}][amount]" value="{{ old('lines.'.$row['charge']->id.'.amount', $row['pending']) }}" aria-label="Monto a pagar de {{ $row['charge']->description }}">
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </section>
                        <section class="panel" aria-label="Forma de pago">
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
                            <div class="acciones">
                                <button class="boton boton-principal" type="submit"><span class="icono icono-cobrar" aria-hidden="true"></span>Registrar pago</button>
                                <a class="boton boton-secundario" href="{{ route('students.show', $student) }}">Cancelar</a>
                            </div>
                        </section>
                    </form>
                @endif
            </main>
        </div>
    </div>
</body>
</html>
