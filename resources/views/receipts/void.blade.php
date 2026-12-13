<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Anular recibo | Tesorería IHER</title>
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
                <a class="enlace-volver" href="{{ route('receipts.show', $receipt) }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver al recibo</a>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-anular" aria-hidden="true"></span></span>
                    <div>
                        <h1>Anular recibo</h1>
                        <p>Confirme los datos antes de anular.</p>
                    </div>
                </div>
                <section class="panel panel-formulario" aria-label="Datos del recibo">
                    <dl class="ficha">
                        <dt>Recibo n.º</dt><dd>{{ $receipt->formatted_number }}</dd>
                        <dt>Fecha y hora</dt><dd>{{ $receipt->issued_at->format('d/m/Y H:i') }}</dd>
                        <dt>{{ $receipt->isFinalConsumer() ? 'Cliente' : 'Estudiante' }}</dt><dd>{{ $receipt->student_name }}</dd>
                        <dt>Total</dt><dd>{{ $receipt->formatted_total }}</dd>
                        <dt>Forma de pago</dt><dd>{{ $receipt->payment_method->value }}</dd>
                    </dl>
                    <p class="aviso">@if ($receipt->isFinalConsumer())Al anular, los cargos de esta venta también se anulan con el mismo motivo. El número no se reutiliza.@else Al anular, los cargos de este recibo volverán a quedar pendientes. El número no se reutiliza.@endif</p>
                    @if ($errors->any())
                        <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                    @endif
                    <form method="POST" action="{{ route('receipts.void', $receipt) }}">
                        @csrf
                        @method('PATCH')
                        <div class="campo">
                            <label for="void_reason">Motivo de la anulación</label>
                            <input id="void_reason" name="void_reason" type="text" value="{{ old('void_reason') }}" maxlength="255" required>
                        </div>
                        <div class="acciones">
                            <button class="boton boton-peligro" type="submit">Anular recibo</button>
                            <a class="boton boton-secundario" href="{{ route('receipts.show', $receipt) }}">Cancelar</a>
                        </div>
                    </form>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
