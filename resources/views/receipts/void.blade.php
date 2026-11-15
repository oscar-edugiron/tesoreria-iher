<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Anular recibo | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Anular recibo</h1>
            <p><a href="{{ route('receipts.show', $receipt) }}">Volver al recibo</a></p>
            <dl class="ficha">
                <dt>Recibo n.º</dt><dd>{{ $receipt->formatted_number }}</dd>
                <dt>Fecha y hora</dt><dd>{{ $receipt->issued_at->format('d/m/Y H:i') }}</dd>
                <dt>Estudiante</dt><dd>{{ $receipt->student_name }}</dd>
                <dt>Total</dt><dd>{{ $receipt->formatted_total }}</dd>
                <dt>Forma de pago</dt><dd>{{ $receipt->payment_method->value }}</dd>
            </dl>
            <p class="aviso">Al anular, los cargos de este recibo volverán a quedar pendientes. El número no se reutiliza.</p>
            @if ($errors->any())
                <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            <form method="POST" action="{{ route('receipts.void', $receipt) }}">
                @csrf
                @method('PATCH')
                <div class="campo">
                    <label for="void_reason">Motivo de la anulación</label>
                    <input id="void_reason" name="void_reason" type="text" value="{{ old('void_reason') }}" maxlength="255" required>
                </div>
                <button type="submit">Anular recibo</button>
            </form>
            <p><a href="{{ route('receipts.show', $receipt) }}">Cancelar</a></p>
        </div>
    </main>
</body>
</html>
