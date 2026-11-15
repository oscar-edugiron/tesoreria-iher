<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Matricular estudiante | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Matricular estudiante</h1>
            <p><strong>{{ $student->first_names }} {{ $student->last_names }}</strong> · DNI: {{ $student->formatted_dni ?? 'Sin DNI' }}</p>
            <p><a href="{{ route('students.show', $student) }}">Volver a la ficha</a></p>
            @if ($errors->any())
                <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            @if ($academicYears->isEmpty() || $grades->isEmpty())
                <div class="aviso" role="alert">
                    @if ($academicYears->isEmpty())
                        <p>No hay años académicos activos. Pida al administrador que registre o reactive uno antes de matricular.</p>
                    @endif
                    @if ($grades->isEmpty())
                        <p>No hay grados activos. Pida al administrador que registre o reactive uno antes de matricular.</p>
                    @endif
                </div>
            @else
                <form method="POST" action="{{ route('enrollments.store', $student) }}">
                    @csrf
                    <div class="campo">
                        <label for="academic_year_id">Año académico</label>
                        <select id="academic_year_id" name="academic_year_id" required>
                            <option value="">Seleccione un año</option>
                            @foreach ($academicYears as $academicYear)
                                <option value="{{ $academicYear->id }}" @selected((string) old('academic_year_id') === (string) $academicYear->id)>{{ $academicYear->year }}</option>
                            @endforeach
                        </select>
                        @error('academic_year_id')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="campo">
                        <label for="grade_id">Grado</label>
                        <select id="grade_id" name="grade_id" required>
                            <option value="">Seleccione un grado</option>
                            @foreach ($grades as $grade)
                                <option value="{{ $grade->id }}" @selected((string) old('grade_id') === (string) $grade->id)>{{ $grade->name }}</option>
                            @endforeach
                        </select>
                        @error('grade_id')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="campo">
                        <label for="career_id">Carrera (opcional)</label>
                        <select id="career_id" name="career_id">
                            <option value="">Sin carrera</option>
                            @foreach ($careers as $career)
                                <option value="{{ $career->id }}" @selected((string) old('career_id') === (string) $career->id)>{{ $career->name }}</option>
                            @endforeach
                        </select>
                        @error('career_id')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="campo">
                        <label for="shift_id">Jornada (opcional)</label>
                        <select id="shift_id" name="shift_id">
                            <option value="">Sin jornada</option>
                            @foreach ($shifts as $shift)
                                <option value="{{ $shift->id }}" @selected((string) old('shift_id') === (string) $shift->id)>{{ $shift->name }}</option>
                            @endforeach
                        </select>
                        @error('shift_id')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="campo">
                        <label for="section_id">Sección (opcional)</label>
                        <select id="section_id" name="section_id">
                            <option value="">Sin sección</option>
                            @foreach ($sections as $section)
                                <option value="{{ $section->id }}" @selected((string) old('section_id') === (string) $section->id)>{{ $section->name }}</option>
                            @endforeach
                        </select>
                        @error('section_id')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="campo">
                        <label for="enrolled_on">Fecha de matrícula</label>
                        <input id="enrolled_on" name="enrolled_on" type="date" value="{{ old('enrolled_on', $today) }}" required>
                        @error('enrolled_on')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <button type="submit">Matricular</button>
                </form>
            @endif
            <p><a href="{{ route('students.show', $student) }}">Cancelar</a></p>
        </div>
    </main>
</body>
</html>
