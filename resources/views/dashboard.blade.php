<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Panel | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <div class="app">
        <aside class="lateral no-imprimir">
            <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
            <nav aria-label="Navegación principal">
                @can('dashboard.view')
                    <a class="lateral-enlace activo" href="{{ route('dashboard') }}" aria-current="page"><span class="icono icono-inicio" aria-hidden="true"></span>Inicio</a>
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
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-inicio" aria-hidden="true"></span></span>
                    <div>
                        <h1>Panel de tesorería</h1>
                        <p>Bienvenido, {{ auth()->user()->name }}.</p>
                    </div>
                    @if ($hasModules && $years !== [])
                        <form class="selector-anio" method="GET" action="{{ route('dashboard') }}">
                            <label for="year">Año</label>
                            <select id="year" name="year">
                                @foreach ($years as $option)
                                    <option value="{{ $option }}" @selected($option === $year)>{{ $option }}</option>
                                @endforeach
                            </select>
                            <button class="boton boton-secundario" type="submit">Ver</button>
                        </form>
                    @endif
                </div>
                @if (session('status'))
                    <p class="exito" role="status">{{ session('status') }}</p>
                @endif
                @if (! $hasModules)
                    <p class="aviso">Tu usuario aún no tiene módulos asignados. Pide al administrador que te dé acceso.</p>
                @else
                    <div class="tablero-cifras">
                        @if ($students !== null)
                            <div class="tarjeta-cifra tarjeta-cifra-amarilla">
                                <a class="tarjeta-cifra-enlace" href="{{ route('students.index') }}"><span class="icono icono-flecha-arriba" aria-hidden="true"></span><span class="solo-lectores">Ver estudiantes</span></a>
                                <span class="tarjeta-cifra-numero">{{ $students['enrolled'] }}</span>
                                <span class="tarjeta-cifra-etiqueta">Estudiantes matriculados</span>
                                <span class="tarjeta-cifra-detalle">Año {{ $year }}</span>
                            </div>
                        @endif
                        @if ($money !== null)
                            <div class="tarjeta-cifra tarjeta-cifra-amarilla">
                                <a class="tarjeta-cifra-enlace" href="{{ route('receipts.index') }}"><span class="icono icono-flecha-arriba" aria-hidden="true"></span><span class="solo-lectores">Ver recibos</span></a>
                                <span class="tarjeta-cifra-numero">{{ $money['today'] }}</span>
                                <span class="tarjeta-cifra-etiqueta">Cobrado hoy</span>
                            </div>
                            <div class="tarjeta-cifra tarjeta-cifra-amarilla">
                                <a class="tarjeta-cifra-enlace" href="{{ route('receipts.index') }}"><span class="icono icono-flecha-arriba" aria-hidden="true"></span><span class="solo-lectores">Ver recibos</span></a>
                                <span class="tarjeta-cifra-numero">{{ $money['month'] }}</span>
                                <span class="tarjeta-cifra-etiqueta">Cobrado este mes</span>
                            </div>
                            <div class="tarjeta-cifra tarjeta-cifra-oscura">
                                <a class="tarjeta-cifra-enlace" href="{{ route('receipts.index') }}"><span class="icono icono-flecha-arriba" aria-hidden="true"></span><span class="solo-lectores">Ver recibos</span></a>
                                <span class="tarjeta-cifra-numero">{{ $money['balance'] }}</span>
                                <span class="tarjeta-cifra-etiqueta">Saldo pendiente</span>
                            </div>
                        @endif
                    </div>

                    @if ($year === null)
                        <p class="aviso">Aún no hay años académicos registrados.</p>
                    @endif

                    @if ($money !== null && $money['charges'] !== null)
                        <div class="tablero-rejilla">
                            <section class="panel grafico" aria-labelledby="titulo-cargos">
                                <h2 id="titulo-cargos">Cargos del año {{ $year }}</h2>
                                <div class="grafico-anillo-contenedor">
                                    <div class="grafico-anillo">
                                        <svg viewBox="0 0 120 120" role="img" aria-label="Cargos del año {{ $year }}: {{ $money['charges']['percent'] }}% pagado. Pagado {{ $money['charges']['paid'] }}, pendiente {{ $money['charges']['pending'] }}.">
                                            <circle class="anillo-pista" cx="60" cy="60" r="48" pathLength="100" fill="none" stroke-width="14" stroke-dasharray="{{ $money['charges']['ring']['trackDash'] }}" transform="rotate(-90 60 60)"></circle>
                                            <circle class="anillo-pagado" cx="60" cy="60" r="48" pathLength="100" fill="none" stroke-width="14" stroke-dasharray="{{ $money['charges']['ring']['paidDash'] }}" transform="rotate(-90 60 60)"></circle>
                                        </svg>
                                        <span class="grafico-anillo-centro">
                                            <span class="grafico-anillo-etiqueta">Total</span>
                                            <span class="grafico-anillo-monto">{{ $money['charges']['total'] }}</span>
                                        </span>
                                    </div>
                                    <ul class="grafico-leyenda">
                                        <li><span class="leyenda-punto leyenda-pagado" aria-hidden="true"></span><span>Pagado ({{ $money['charges']['percent'] }}%)</span><strong class="monto">{{ $money['charges']['paid'] }}</strong></li>
                                        <li><span class="leyenda-punto leyenda-pendiente" aria-hidden="true"></span><span>Pendiente</span><strong class="monto">{{ $money['charges']['pending'] }}</strong></li>
                                    </ul>
                                </div>
                                <table class="solo-lectores">
                                    <caption>Cargos del año {{ $year }}</caption>
                                    <thead><tr><th scope="col">Concepto</th><th scope="col">Monto</th></tr></thead>
                                    <tbody>
                                        <tr><th scope="row">Total</th><td>{{ $money['charges']['total'] }}</td></tr>
                                        <tr><th scope="row">Pagado</th><td>{{ $money['charges']['paid'] }}</td></tr>
                                        <tr><th scope="row">Pendiente</th><td>{{ $money['charges']['pending'] }}</td></tr>
                                    </tbody>
                                </table>
                            </section>

                            <section class="panel grafico" aria-labelledby="titulo-ingresos">
                                <h2 id="titulo-ingresos">Ingresos por mes {{ $year }}</h2>
                                @php($chart = $money['income']['chart'])
                                <svg class="grafico-lineas" viewBox="0 0 {{ $chart['width'] }} {{ $chart['height'] }}" role="img" aria-label="Ingresos por mes de {{ $year }}, de enero a diciembre.">
                                    @foreach ($chart['guides'] as $guide)
                                        <line class="grafico-guia" x1="96" x2="616" y1="{{ $guide['y'] }}" y2="{{ $guide['y'] }}"></line>
                                        <text class="grafico-texto" x="88" y="{{ $guide['textY'] }}" text-anchor="end">{{ $guide['label'] }}</text>
                                    @endforeach
                                    <polygon class="grafico-area" points="{{ $chart['area'] }}"></polygon>
                                    <polyline class="grafico-linea" fill="none" points="{{ $chart['points'] }}"></polyline>
                                    @foreach ($chart['dots'] as $dot)
                                        <circle class="grafico-punto" cx="{{ $dot['x'] }}" cy="{{ $dot['y'] }}" r="3.5"></circle>
                                    @endforeach
                                    @foreach ($chart['labels'] as $label)
                                        <text class="grafico-texto" x="{{ $label['x'] }}" y="276" text-anchor="middle">{{ $label['text'] }}</text>
                                    @endforeach
                                </svg>
                                <table class="solo-lectores">
                                    <caption>Ingresos por mes {{ $year }}</caption>
                                    <thead><tr><th scope="col">Mes</th><th scope="col">Monto</th></tr></thead>
                                    <tbody>
                                        @foreach ($money['income']['rows'] as $row)
                                            <tr><th scope="row">{{ $row['month'] }}</th><td>{{ $row['amount'] }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </section>
                        </div>
                    @endif

                    @if ($students !== null || $money !== null)
                        <div class="tablero-rejilla">
                            @if ($students !== null)
                                <section class="panel grafico" aria-labelledby="titulo-grados">
                                    <h2 id="titulo-grados">Matriculados por grado</h2>
                                    @if ($students['grades'] === [])
                                        <p class="grafico-vacio">Aún no hay estudiantes matriculados en {{ $year }}.</p>
                                    @else
                                        <ul class="grafico-barras">
                                            @foreach ($students['grades'] as $grade)
                                                <li>
                                                    <span class="grafico-barras-nombre">{{ $grade['name'] }}</span>
                                                    <span class="grafico-barras-pista" aria-hidden="true"><span class="grafico-barras-relleno" style="width: {{ $grade['width'] }}%"></span></span>
                                                    <strong class="grafico-barras-cantidad">{{ $grade['count'] }}</strong>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </section>
                            @endif

                            @if ($money !== null)
                                <section class="panel grafico" aria-labelledby="titulo-recibos">
                                    <h2 id="titulo-recibos">Últimos recibos</h2>
                                    @if ($money['receipts'] === [])
                                        <p class="grafico-vacio">Aún no hay recibos.</p>
                                    @else
                                        <ul class="actividad">
                                            @foreach ($money['receipts'] as $receipt)
                                                <li>
                                                    <a class="actividad-enlace" href="{{ $receipt['url'] }}">
                                                        <span class="actividad-icono"><span class="icono icono-recibos" aria-hidden="true"></span></span>
                                                        <span class="actividad-texto">
                                                            <span class="actividad-titulo">Recibo N.º {{ $receipt['number'] }} · {{ $receipt['student'] }}</span>
                                                            <span class="actividad-fecha">{{ $receipt['date'] }}</span>
                                                        </span>
                                                        <span class="actividad-monto">
                                                            <strong class="monto">{{ $receipt['total'] }}</strong>
                                                            <span class="insignia {{ $receipt['voided'] ? 'insignia-roja' : 'insignia-verde' }}">{{ $receipt['status'] }}</span>
                                                        </span>
                                                    </a>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </section>
                            @endif
                        </div>
                    @endif
                @endif
            </main>
        </div>
    </div>
</body>
</html>
