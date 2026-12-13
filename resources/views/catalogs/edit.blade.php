<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editar {{ $texts['singularLower'] }} | Tesorería IHER</title>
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
                    <a class="lateral-enlace" href="{{ route('reports.index') }}"><span class="icono icono-reportes" aria-hidden="true"></span>Reportes</a>
                @endcanany
                @can('catalogs.manage')
                    <a class="lateral-enlace activo" href="{{ route('catalogs.home') }}" aria-current="page"><span class="icono icono-academico" aria-hidden="true"></span>Organización académica</a>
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
                <a class="enlace-volver" href="{{ route('catalogs.index', $catalog) }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a {{ mb_strtolower($texts['plural']) }}</a>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-academico" aria-hidden="true"></span></span>
                    <div>
                        <h1>Editar {{ $texts['singularLower'] }}</h1>
                        <p>Actualice los datos del registro.</p>
                    </div>
                </div>
                <section class="panel panel-formulario" aria-label="Datos del registro">
                    @if ($errors->any())
                        <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                    @endif
                    <form method="POST" action="{{ route('catalogs.update', [$catalog, $item->id]) }}">
                        @csrf
                        @method('PUT')
                        <div class="campo"><label for="name">Nombre</label><input id="name" name="name" value="{{ old('name', $item->name) }}" maxlength="100" required></div>
                        @if ($hasSortOrder)
                            <div class="campo"><label for="sort_order">Orden en las listas (0 a 999)</label><input id="sort_order" name="sort_order" type="number" min="0" max="999" step="1" value="{{ old('sort_order', $item->sort_order) }}" required></div>
                        @endif
                        @if ($catalog === 'grades')
                            <div class="campo">
                                <label for="next_grade_id">Grado siguiente</label>
                                <select id="next_grade_id" name="next_grade_id">
                                    <option value="">Ninguno</option>
                                    @foreach ($nextGradeOptions as $option)
                                        <option value="{{ $option->id }}" @selected((string) old('next_grade_id', $item->next_grade_id) === (string) $option->id)>{{ $option->name }}{{ $option->is_active ? '' : ' (inactivo)' }}</option>
                                    @endforeach
                                </select>
                                <p class="ayuda-campo">Grado al que pasa un estudiante aprobado en este grado.</p>
                            </div>
                            <div class="campo casilla"><input id="is_final" type="checkbox" name="is_final" value="1" @checked((bool) old('is_final', $item->is_final))><label for="is_final">Es el último grado (egresa)</label></div>
                            <p class="ayuda-campo">Un estudiante aprobado en este grado egresa. No puede tener grado siguiente.</p>
                            <div class="campo casilla"><input id="requires_career" type="checkbox" name="requires_career" value="1" @checked((bool) old('requires_career', $item->requires_career))><label for="requires_career">Exige carrera</label></div>
                            <p class="ayuda-campo">Toda matrícula de este grado debe llevar una de las carreras que se ofrecen en él. Si no se marca, las matrículas del grado no llevan carrera.</p>
                        @endif
                        @if ($catalog === 'careers')
                            @php($selectedGradeIds = array_map('intval', (array) old('grade_ids', $item->grades->pluck('id')->all())))
                            <fieldset class="campo">
                                <legend>Se ofrece en</legend>
                                @foreach ($careerGradeOptions as $option)
                                    <div class="campo casilla"><input id="grade_{{ $option->id }}" type="checkbox" name="grade_ids[]" value="{{ $option->id }}" @checked(in_array($option->id, $selectedGradeIds, true))><label for="grade_{{ $option->id }}">{{ $option->name }}{{ $option->is_active ? '' : ' (inactivo)' }}{{ $option->requires_career ? '' : ' (no exige carrera)' }}</label></div>
                                @endforeach
                                <p class="ayuda-campo">Solo pueden marcarse grados que exigen carrera.</p>
                            </fieldset>
                            <div class="campo">
                                <label for="final_grade_id">Egresa en</label>
                                <select id="final_grade_id" name="final_grade_id">
                                    <option value="">—</option>
                                    @foreach ($careerGradeOptions as $option)
                                        <option value="{{ $option->id }}" @selected((string) old('final_grade_id', $item->final_grade_id) === (string) $option->id)>{{ $option->name }}{{ $option->is_active ? '' : ' (inactivo)' }}</option>
                                    @endforeach
                                </select>
                                <p class="ayuda-campo">Grado en que termina un estudiante aprobado de esta carrera. Debe ser uno de los grados marcados arriba.</p>
                            </div>
                        @endif
                        <div class="acciones">
                            <button class="boton boton-principal" type="submit">Guardar cambios</button>
                            <a class="boton boton-secundario" href="{{ route('catalogs.index', $catalog) }}">Cancelar</a>
                        </div>
                    </form>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
