<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Retirar matrícula | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Retirar matrícula</h1>
            <p><strong>{{ $student->first_names }} {{ $student->last_names }}</strong> · DNI: {{ $student->formatted_dni ?? 'Sin DNI' }}</p>
            <p>Matrícula del {{ $enrollment->enrolled_on->format('d/m/Y') }}. El retiro no borra la matrícula: queda en el historial.</p>
            <p><a href="{{ route('students.show', $student) }}">Volver a la ficha</a></p>
            @if ($errors->any())
                <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            <form method="POST" action="{{ route('enrollments.withdraw', $enrollment) }}">
                @csrf
                @method('PATCH')
                <div class="campo">
                    <label for="withdrawn_on">Fecha de retiro</label>
                    <input id="withdrawn_on" name="withdrawn_on" type="date" value="{{ old('withdrawn_on', $today) }}" required>
                    @error('withdrawn_on')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="campo">
                    <label for="withdrawal_reason">Motivo (opcional)</label>
                    <input id="withdrawal_reason" name="withdrawal_reason" value="{{ old('withdrawal_reason') }}" maxlength="255">
                    @error('withdrawal_reason')<p class="error">{{ $message }}</p>@enderror
                </div>
                <button type="submit">Registrar retiro</button>
            </form>
            <p><a href="{{ route('students.show', $student) }}">Cancelar</a></p>
        </div>
    </main>
</body>
</html>
