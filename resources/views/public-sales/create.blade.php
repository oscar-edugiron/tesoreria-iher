<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Venta a consumidor final | Tesorería IHER</title>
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
                    <a class="lateral-enlace activo" href="{{ route('public-sales.create') }}" aria-current="page"><span class="icono icono-cobrar" aria-hidden="true"></span>Venta al público</a>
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
                @can('receipts.view')
                    <a class="enlace-volver" href="{{ route('receipts.index') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a recibos</a>
                @endcan
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-recibos" aria-hidden="true"></span></span>
                    <div>
                        <h1>Venta a consumidor final</h1>
                        <p>Venta de productos a personas que no son estudiantes. El precio sale del concepto; el total se ve en el recibo.</p>
                    </div>
                </div>
                @if ($errors->any())
                    <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                @if ($concepts->isEmpty())
                    <p class="aviso">No hay conceptos con precio de venta al público. Registre uno de tipo Otro en «Conceptos de cobro».</p>
                @else
                    <section class="panel" aria-label="Precios de venta al público">
                        <div class="tabla-contenedor">
                            <table>
                                <thead><tr><th>Concepto</th><th class="monto">Precio unitario</th></tr></thead>
                                <tbody>
                                    @foreach ($concepts as $concept)
                                        <tr><td>{{ $concept['name'] }}</td><td class="monto">{{ $concept['price'] }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>
                    <form method="POST" action="{{ route('public-sales.store') }}">
                        @csrf
                        <input type="hidden" name="submission_token" value="{{ old('submission_token', $submissionToken) }}">
                        @php
                            $oldLines = old('lines');
                            $lineCount = min($maxLines, max(1, (int) session('sale_line_count', 1), is_array($oldLines) ? count($oldLines) : 0));
                        @endphp
                        <section class="panel" aria-label="Líneas de la venta">
                            <div class="tabla-contenedor">
                                <table>
                                    <thead><tr><th>Concepto</th><th class="monto">Cantidad</th></tr></thead>
                                    <tbody>
                                        @for ($index = 0; $index < $lineCount; $index++)
                                            <tr>
                                                <td>
                                                    <select name="lines[{{ $index }}][charge_concept_id]" aria-label="Concepto de la línea {{ $index + 1 }}">
                                                        <option value="">Seleccione</option>
                                                        @foreach ($concepts as $concept)
                                                            <option value="{{ $concept['id'] }}" @selected((string) old('lines.'.$index.'.charge_concept_id') === (string) $concept['id'])>{{ $concept['name'] }} — {{ $concept['price'] }}</option>
                                                        @endforeach
                                                    </select>
                                                </td>
                                                <td class="monto"><input type="text" inputmode="numeric" name="lines[{{ $index }}][quantity]" value="{{ old('lines.'.$index.'.quantity') }}" maxlength="3" aria-label="Cantidad de la línea {{ $index + 1 }}"></td>
                                            </tr>
                                        @endfor
                                    </tbody>
                                </table>
                            </div>
                        </section>
                        <section class="panel" aria-label="Comprador y forma de pago">
                            <div class="campo">
                                <label for="buyer_name">Nombre del comprador (opcional; sin nombre el recibo dice «Consumidor final»)</label>
                                <input id="buyer_name" name="buyer_name" type="text" value="{{ old('buyer_name') }}" maxlength="255">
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
                            <div class="acciones">
                                <button class="boton boton-principal" type="submit"><span class="icono icono-cobrar" aria-hidden="true"></span>Registrar venta</button>
                                @if ($lineCount < $maxLines)
                                    {{-- Va después de «Registrar venta» para que Enter en un campo registre la venta. --}}
                                    <button class="boton boton-secundario" type="submit" formaction="{{ route('public-sales.add-line') }}" formnovalidate><span class="icono icono-mas" aria-hidden="true"></span>Agregar otro producto</button>
                                @endif
                                <a class="boton boton-secundario" href="{{ route('receipts.index') }}">Cancelar</a>
                            </div>
                        </section>
                    </form>
                @endif
            </main>
        </div>
    </div>
</body>
</html>
