<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Anular cargo | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Anular cargo</h1>
            <p><strong>{{ $student->first_names }} {{ $student->last_names }}</strong> · DNI: {{ $student->formatted_dni ?? 'Sin DNI' }}</p>
            <p><a href="{{ route('students.account', $student) }}">Volver al estado de cuenta</a></p>
            <dl class="ficha">
                <dt>Descripción</dt><dd>{{ $charge->description }}</dd>
                <dt>Concepto</dt><dd>{{ $charge->chargeConcept->name }}</dd>
                <dt>Monto</dt><dd>{{ $charge->formatted_amount }}</dd>
            </dl>
            <p class="aviso">Anular no borra el cargo: queda registrado, deja de contar en el estado de cuenta y no puede reactivarse.</p>
            @if ($errors->any())
                <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            <form method="POST" action="{{ route('charges.void', $charge) }}">
                @csrf
                @method('PATCH')
                <div class="campo">
                    <label for="void_reason">Motivo de la anulación</label>
                    <input id="void_reason" name="void_reason" type="text" value="{{ old('void_reason') }}" maxlength="255" required>
                </div>
                <button type="submit">Anular cargo</button>
            </form>
            <p><a href="{{ route('students.account', $student) }}">Cancelar</a></p>
        </div>
    </main>
</body>
</html>
