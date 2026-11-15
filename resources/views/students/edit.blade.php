<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editar estudiante | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Editar estudiante</h1>
            <p><a href="{{ route('students.index') }}">Volver a estudiantes</a></p>
            @if ($errors->any())
                <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            <form method="POST" action="{{ route('students.update', $student) }}">
                @csrf
                @method('PUT')
                <div class="campo"><label for="first_names">Nombres</label><input id="first_names" name="first_names" value="{{ old('first_names', $student->first_names) }}" maxlength="100" required></div>
                <div class="campo"><label for="last_names">Apellidos</label><input id="last_names" name="last_names" value="{{ old('last_names', $student->last_names) }}" maxlength="100" required></div>
                <div class="campo"><label for="dni">DNI (opcional)</label><input id="dni" name="dni" value="{{ old('dni', $student->formatted_dni) }}" maxlength="15" inputmode="numeric" placeholder="0601-1990-01234"></div>
                <div class="campo"><label for="birth_date">Fecha de nacimiento (opcional)</label><input id="birth_date" name="birth_date" type="date" value="{{ old('birth_date', $student->birth_date?->format('Y-m-d')) }}"></div>
                <div class="campo"><label for="phone">Teléfono (opcional)</label><input id="phone" name="phone" value="{{ old('phone', $student->phone) }}" maxlength="20"></div>
                <div class="campo"><label for="address">Dirección (opcional)</label><input id="address" name="address" value="{{ old('address', $student->address) }}" maxlength="255"></div>
                @if ($errors->has('confirm_duplicate') || old('confirm_duplicate'))
                    <div class="campo casilla"><input id="confirm_duplicate" name="confirm_duplicate" type="checkbox" value="1" @checked(old('confirm_duplicate'))><label for="confirm_duplicate">Confirmo que es otra persona</label></div>
                @endif
                <button type="submit">Guardar cambios</button>
            </form>
            <p><a href="{{ route('students.show', $student) }}">Cancelar</a></p>
        </div>
    </main>
</body>
</html>
