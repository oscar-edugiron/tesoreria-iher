<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>General por grado y sección | Tesorería IHER</title>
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
                    <a class="lateral-enlace" href="{{ route('subsedes.home') }}"><span class="icono icono-subsedes" aria-hidden="true"></span>Subsedes</a>
                @endcanany
                @canany(['reports.view', 'reports.income', 'receipts.view'])
                    <a class="lateral-enlace activo" href="{{ route('reports.index') }}" aria-current="page"><span class="icono icono-reportes" aria-hidden="true"></span>Reportes</a>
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
                <a class="enlace-volver" href="{{ route('reports.index') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a reportes</a>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-reportes" aria-hidden="true"></span></span>
                    <div>
                        <h1>General por grado y sección</h1>
                        <p>Lo pagado y el estado de cada cobro de los estudiantes matriculados de un grado.</p>
                    </div>
                </div>
                @if ($errors->any())
                    <div class="error" role="alert">
                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif
                <section class="panel" aria-label="Filtros del reporte">
                    <form class="filtros-reporte" method="GET" action="{{ route('reports.grade') }}">
                        <div class="filtro">
                            <label for="academic_year_id">Año académico</label>
                            <select id="academic_year_id" name="academic_year_id">
                                @foreach ($options['years'] as $option)
                                    <option value="{{ $option['id'] }}" @selected($filters['year'] === $option['id'])>{{ $option['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="filtro">
                            <label for="grade_id">Grado</label>
                            <select id="grade_id" name="grade_id">
                                <option value="">Seleccione un grado</option>
                                @foreach ($options['grades'] as $option)
                                    <option value="{{ $option['id'] }}" @selected($filters['grade'] === $option['id'])>{{ $option['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="filtro">
                            <label for="section_id">Sección</label>
                            <select id="section_id" name="section_id">
                                <option value="">Todas</option>
                                @foreach ($options['sections'] as $option)
                                    <option value="{{ $option['id'] }}" @selected($filters['section'] === $option['id'])>{{ $option['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="filtro">
                            <label for="career_id">Carrera</label>
                            <select id="career_id" name="career_id">
                                <option value="">Todas</option>
                                @foreach ($options['careers'] as $option)
                                    <option value="{{ $option['id'] }}" @selected($filters['career'] === $option['id'])>{{ $option['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="filtro">
                            <label for="shift_id">Jornada</label>
                            <select id="shift_id" name="shift_id">
                                <option value="">Todas</option>
                                @foreach ($options['shifts'] as $option)
                                    <option value="{{ $option['id'] }}" @selected($filters['shift'] === $option['id'])>{{ $option['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button class="boton boton-secundario" type="submit"><span class="icono icono-filtro" aria-hidden="true"></span>Ver reporte</button>
                    </form>
                </section>
                @if ($filters['year'] === null)
                    <section class="panel" aria-label="Sin años académicos">
                        <p class="grafico-vacio">No hay años académicos registrados.</p>
                    </section>
                @elseif ($report === null)
                    <p class="aviso">Seleccione un grado.</p>
                @else
                    @if ($canExport)
                        <div class="reporte-acciones">
                            <a class="boton boton-secundario" href="{{ route('reports.grade.print', array_filter(['academic_year_id' => $filters['year'], 'grade_id' => $filters['grade'], 'section_id' => $filters['section'], 'career_id' => $filters['career'], 'shift_id' => $filters['shift']])) }}"><span class="icono icono-imprimir" aria-hidden="true"></span>Imprimir / Guardar PDF</a>
                        </div>
                    @endif
                    <div class="tablero-cifras">
                        <div class="tarjeta-cifra tarjeta-cifra-amarilla">
                            <span class="tarjeta-cifra-numero">{{ \App\Support\Money::format($report['totals']['paid']) }}</span>
                            <span class="tarjeta-cifra-etiqueta">Total pagado</span>
                            <span class="tarjeta-cifra-detalle">{{ $filters['gradeName'] }} · Año {{ $filters['yearLabel'] }}</span>
                        </div>
                        <div class="tarjeta-cifra tarjeta-cifra-oscura">
                            <span class="tarjeta-cifra-numero">{{ \App\Support\Money::format($report['totals']['pending']) }}</span>
                            <span class="tarjeta-cifra-etiqueta">Total pendiente</span>
                        </div>
                    </div>
                    <section class="panel" aria-labelledby="titulo-matriz">
                        <h2 id="titulo-matriz">{{ $filters['gradeName'] }} · Año {{ $filters['yearLabel'] }}</h2>
                        @if ($report['rows'] === [])
                            <p class="grafico-vacio">No hay estudiantes matriculados con estos filtros.</p>
                        @else
                            <div class="tabla-contenedor">
                                <table class="tabla-reporte tabla-matriz">
                                    <thead>
                                        <tr>
                                            <th>N.º</th><th class="col-estudiante">Estudiante</th><th>DNI</th><th>Matrícula</th>
                                            @foreach ($months as $name)
                                                <th title="{{ ucfirst($name) }}">{{ mb_substr(ucfirst($name), 0, 3) }}</th>
                                            @endforeach
                                            <th>Libros</th><th>Otros</th><th class="monto">Total pagado</th><th class="monto">Total pendiente</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($report['rows'] as $row)
                                            <tr>
                                                <td>{{ $row['number'] }}</td>
                                                <td class="col-estudiante">
                                                    {{ $row['name'] }}
                                                    @if ($row['withdrawn'])
                                                        <span class="insignia insignia-roja">Retirado</span>
                                                    @endif
                                                    @if ($row['section'])
                                                        <span class="celda-detalle">Sección {{ $row['section'] }}</span>
                                                    @endif
                                                </td>
                                                <td>{{ $row['dni'] ?? '—' }}</td>
                                                @foreach (array_merge([$row['enrollment']], array_values($row['months']), [$row['books']]) as $cell)
                                                    <td class="celda-matriz">
                                                        @if ($cell === null)
                                                            —
                                                        @else
                                                            <span class="celda-monto">{{ \App\Support\Money::format($cell['paid']) }}</span>
                                                            <span class="insignia {{ match ($cell['status']) { 'Pagado' => 'insignia-verde', 'Parcial' => 'insignia-amarilla', default => 'insignia-gris' } }}">{{ $cell['status'] }}</span>
                                                        @endif
                                                    </td>
                                                @endforeach
                                                <td class="celda-matriz">
                                                    @if ($row['other'] === null)
                                                        —
                                                    @else
                                                        <span class="celda-monto">{{ \App\Support\Money::format($row['other']['paid']) }}</span>
                                                        @if ($row['other']['pending'] !== '0.00')
                                                            <span class="celda-detalle">Pendiente {{ \App\Support\Money::format($row['other']['pending']) }}</span>
                                                        @endif
                                                    @endif
                                                </td>
                                                <td class="monto">{{ \App\Support\Money::format($row['paid']) }}</td>
                                                <td class="monto">{{ \App\Support\Money::format($row['pending']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <th colspan="3">Total pagado</th>
                                            <td class="monto">{{ \App\Support\Money::format($report['totals']['enrollment']) }}</td>
                                            @foreach ($report['totals']['months'] as $amount)
                                                <td class="monto">{{ \App\Support\Money::format($amount) }}</td>
                                            @endforeach
                                            <td class="monto">{{ \App\Support\Money::format($report['totals']['books']) }}</td>
                                            <td class="monto">{{ \App\Support\Money::format($report['totals']['other']) }}</td>
                                            <td class="monto">{{ \App\Support\Money::format($report['totals']['paid']) }}</td>
                                            <td class="monto">{{ \App\Support\Money::format($report['totals']['pending']) }}</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        @endif
                    </section>
                @endif
            </main>
        </div>
    </div>
</body>
</html>
