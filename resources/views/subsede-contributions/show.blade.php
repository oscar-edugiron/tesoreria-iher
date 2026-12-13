<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entrega {{ $contribution->formatted_number }} | Tesorería IHER</title>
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
                <nav class="acciones no-imprimir" aria-label="Navegación de la entrega">
                    <a class="boton boton-secundario" href="{{ route('subsede-contributions.index') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a entregas</a>
                    @if (! $contribution->isVoided())
                        @can('subsede-contributions.void')
                            <a class="boton boton-peligro" href="{{ route('subsede-contributions.void.form', $contribution) }}"><span class="icono icono-anular" aria-hidden="true"></span>Anular entrega</a>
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
                <section class="panel recibo-hoja recibo" aria-label="Comprobante de entrega de subsede">
                    <div class="recibo-cabecera">
                        <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
                        <p class="institucion">Instituto Hondureño de Educación por Radio — Choluteca</p>
                    </div>
                    <h1>Entrega de subsede n.º {{ $contribution->formatted_number }}</h1>
                    @if ($contribution->isVoided())
                        <div class="sello-anulado" role="alert">
                            <p class="sello-titulo">ANULADO</p>
                            <p>Fecha: {{ $contribution->voided_at->format('d/m/Y H:i') }}</p>
                            <p>Anulado por: {{ $contribution->voided_by_name }}</p>
                            <p>Motivo: {{ $contribution->void_reason }}</p>
                        </div>
                    @endif
                    <dl class="ficha ficha-doble">
                        <div><dt>Fecha y hora</dt><dd>{{ $contribution->received_at->format('d/m/Y H:i') }}</dd></div>
                        <div><dt>Subsede</dt><dd>{{ $contribution->subsede_name }}</dd></div>
                        <div><dt>Año académico</dt><dd>{{ $contribution->academicYear?->year }}</dd></div>
                        <div><dt>Concepto</dt><dd>{{ $contribution->concept->value }}</dd></div>
                        @if ($contribution->month_names !== [])
                            <div><dt>Meses</dt><dd>{{ implode(', ', $contribution->month_names) }}</dd></div>
                        @endif
                        <div><dt>Cantidad de estudiantes</dt><dd>{{ $contribution->students_count }}</dd></div>
                        <div><dt>Entregado por</dt><dd>{{ $contribution->delivered_by }}</dd></div>
                        <div><dt>Recibido por</dt><dd>{{ $contribution->received_by_name }}</dd></div>
                        @if ($contribution->notes !== null)
                            <div><dt>Observaciones</dt><dd>{{ $contribution->notes }}</dd></div>
                        @endif
                    </dl>
                    <p class="total-destacado"><strong>Monto entregado: {{ $contribution->formatted_amount }}</strong></p>
                    <div class="firmas">
                        <div class="firma"><p>Entregado por</p><p>{{ $contribution->delivered_by }}</p></div>
                        <div class="firma"><p>Recibido por</p><p>{{ $contribution->received_by_name }}</p></div>
                    </div>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
