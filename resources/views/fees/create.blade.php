<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crear tarifa | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Crear tarifa</h1>
            <p><a href="{{ route('fees.index') }}">Volver a tarifas</a></p>
            @if ($errors->any())
                <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            @if (count($missing) > 0)
                <div class="aviso" role="status">
                    <p>No se puede crear una tarifa todavía.</p>
                    @foreach ($missing as $message)
                        <p>{{ $message }}</p>
                    @endforeach
                </div>
            @else
                <form method="POST" action="{{ route('fees.store') }}">
                    @csrf
                    <div class="campo">
                        <label for="academic_year_id">Año académico</label>
                        <select id="academic_year_id" name="academic_year_id" required>
                            <option value="">Seleccione</option>
                            @foreach ($academicYears as $academicYear)
                                <option value="{{ $academicYear->id }}" @selected((string) old('academic_year_id') === (string) $academicYear->id)>{{ $academicYear->year }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="campo">
                        <label for="grade_id">Grado</label>
                        <select id="grade_id" name="grade_id" required>
                            <option value="">Seleccione</option>
                            @foreach ($grades as $grade)
                                <option value="{{ $grade->id }}" @selected((string) old('grade_id') === (string) $grade->id)>{{ $grade->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="campo">
                        <label for="career_id">Carrera (opcional)</label>
                        <select id="career_id" name="career_id">
                            <option value="">Sin carrera</option>
                            @foreach ($careers as $career)
                                <option value="{{ $career->id }}" @selected((string) old('career_id') === (string) $career->id)>{{ $career->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="campo">
                        <label for="charge_concept_id">Concepto de cobro</label>
                        <select id="charge_concept_id" name="charge_concept_id" required>
                            <option value="">Seleccione</option>
                            @foreach ($chargeConcepts as $chargeConcept)
                                <option value="{{ $chargeConcept->id }}" @selected((string) old('charge_concept_id') === (string) $chargeConcept->id)>{{ $chargeConcept->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="campo"><label for="amount">Monto en lempiras (máximo 2 decimales)</label><input id="amount" name="amount" type="text" inputmode="decimal" value="{{ old('amount') }}" required></div>
                    <button type="submit">Crear tarifa</button>
                </form>
            @endif
            <p><a href="{{ route('fees.index') }}">Cancelar</a></p>
        </div>
    </main>
</body>
</html>
