<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registrar otro cobro | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Registrar otro cobro</h1>
            <p><strong>{{ $student->first_names }} {{ $student->last_names }}</strong> · DNI: {{ $student->formatted_dni ?? 'Sin DNI' }}</p>
            <p><a href="{{ route('students.account', $student) }}">Volver al estado de cuenta</a></p>
            @if ($errors->any())
                <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            @if ($chargeConcepts->isEmpty())
                <div class="aviso" role="status">
                    <p>No hay conceptos de cobro activos de tipo Otro.</p>
                    <p>Pida que se cree uno antes de registrar el cobro.</p>
                </div>
            @else
                <form method="POST" action="{{ route('students.charges.store', $student) }}">
                    @csrf
                    <input type="hidden" name="submission_token" value="{{ $submissionToken }}">
                    <div class="campo">
                        <label for="charge_concept_id">Concepto de cobro</label>
                        <select id="charge_concept_id" name="charge_concept_id" required>
                            <option value="">Seleccione</option>
                            @foreach ($chargeConcepts as $chargeConcept)
                                <option value="{{ $chargeConcept->id }}" @selected((string) old('charge_concept_id') === (string) $chargeConcept->id)>{{ $chargeConcept->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="campo">
                        <label for="description">Descripción</label>
                        <input id="description" name="description" type="text" value="{{ old('description') }}" maxlength="255" required>
                    </div>
                    <div class="campo">
                        <label for="amount">Monto en lempiras (máximo 2 decimales)</label>
                        <input id="amount" name="amount" type="text" inputmode="decimal" value="{{ old('amount') }}" required>
                    </div>
                    <button type="submit">Registrar cobro</button>
                </form>
            @endif
            <p><a href="{{ route('students.account', $student) }}">Cancelar</a></p>
        </div>
    </main>
</body>
</html>
