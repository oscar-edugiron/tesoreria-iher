<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recibo n.º {{ $receipt->formatted_number }} | Tesorería IHER</title>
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
                    <a class="lateral-enlace activo" href="{{ route('receipts.index') }}" aria-current="page"><span class="icono icono-recibos" aria-hidden="true"></span>Recibos</a>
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
                <nav class="acciones no-imprimir" aria-label="Navegación del recibo">
                    <a class="boton boton-secundario" href="{{ route('receipts.index') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a recibos</a>
                    @if (! $receipt->isFinalConsumer())
                    @can('charges.view')
                        <a class="boton boton-secundario" href="{{ route('students.account', $receipt->student_id) }}"><span class="icono icono-cuenta" aria-hidden="true"></span>Estado de cuenta</a>
                    @endcan
                    @endif
                    @if (! $receipt->isVoided())
                        @can('receipts.void')
                            <a class="boton boton-peligro" href="{{ route('receipts.void.form', $receipt) }}"><span class="icono icono-anular" aria-hidden="true"></span>Anular recibo</a>
                        @endcan
                    @endif
                </nav>
                @if (session('status'))
                    <p class="exito no-imprimir" role="status">{{ session('status') }}</p>
                @endif
                @if ($errors->any())
                    <div class="error no-imprimir" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                <p class="nota-pantalla no-imprimir">Use Ctrl + P para imprimir</p>
                <section class="panel recibo-hoja recibo" aria-label="Recibo">
                    <div class="recibo-cabecera">
                        <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
                        <p class="institucion">Instituto Hondureño de Educación por Radio — Choluteca</p>
                    </div>
                    <h1>Recibo n.º {{ $receipt->formatted_number }}</h1>
                    @if ($receipt->isVoided())
                        <div class="sello-anulado" role="alert">
                            <p class="sello-titulo">ANULADO</p>
                            <p>Fecha: {{ $receipt->voided_at->format('d/m/Y H:i') }}</p>
                            <p>Anulado por: {{ $receipt->voided_by_name }}</p>
                            <p>Motivo: {{ $receipt->void_reason }}</p>
                        </div>
                    @endif
                    <dl class="ficha ficha-doble">
                        <div><dt>Fecha y hora</dt><dd>{{ $receipt->issued_at->format('d/m/Y H:i') }}</dd></div>
                        @if ($receipt->isFinalConsumer())
                            <div><dt>Cliente</dt><dd>{{ $receipt->student_name }}</dd></div>
                        @else
                            <div><dt>Estudiante</dt><dd>{{ $receipt->student_name }}</dd></div>
                            <div><dt>DNI</dt><dd>{{ $receipt->formatted_student_dni ?? 'Sin DNI' }}</dd></div>
                        @endif
                        @if ($receipt->payer_name)
                            <div><dt>Pagado por</dt><dd>{{ $receipt->payer_name }}</dd></div>
                        @endif
                    </dl>
                    <div class="tabla-contenedor">
                        <table>
                            <thead><tr><th>Descripción</th><th class="monto">Monto</th></tr></thead>
                            <tbody>
                                @foreach ($receipt->payments as $payment)
                                    <tr>
                                        <td>{{ $payment->description }}</td>
                                        <td class="monto">{{ $payment->formatted_amount }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="total-destacado"><strong>Total: {{ $receipt->formatted_total }}</strong></p>
                    <div class="recibo-pie">
                        <p>Forma de pago: {{ $receipt->payment_method->value }}</p>
                        @if ($receipt->payment_reference !== null)
                            <p>Referencia: {{ $receipt->payment_reference }}</p>
                        @endif
                        <p>Recibido por: {{ $receipt->received_by_name }}</p>
                    </div>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
