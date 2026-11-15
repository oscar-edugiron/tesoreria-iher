<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editar tarifa | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Editar tarifa</h1>
            <p><a href="{{ route('fees.index') }}">Volver a tarifas</a></p>
            @if ($errors->any())
                <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            <dl class="ficha">
                <dt>Año académico</dt><dd>{{ $fee->academicYear->year }}</dd>
                <dt>Grado</dt><dd>{{ $fee->grade->name }}</dd>
                <dt>Carrera</dt><dd>{{ $fee->career?->name ?? 'Sin carrera' }}</dd>
                <dt>Concepto de cobro</dt><dd>{{ $fee->chargeConcept->name }}</dd>
            </dl>
            <p>Solo se puede corregir el monto.</p>
            <form method="POST" action="{{ route('fees.update', $fee) }}">
                @csrf
                @method('PUT')
                <div class="campo"><label for="amount">Monto en lempiras (máximo 2 decimales)</label><input id="amount" name="amount" type="text" inputmode="decimal" value="{{ old('amount', $fee->amount) }}" required></div>
                <button type="submit">Guardar cambios</button>
            </form>
            <p><a href="{{ route('fees.index') }}">Cancelar</a></p>
        </div>
    </main>
</body>
</html>
