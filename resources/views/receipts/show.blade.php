<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recibo n.º {{ $receipt->formatted_number }} | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta tarjeta-ancha recibo">
            <nav class="no-imprimir" aria-label="Navegación del recibo">
                <a href="{{ route('receipts.index') }}">Volver a recibos</a>
                @can('charges.view')
                    · <a href="{{ route('students.account', $receipt->student_id) }}">Estado de cuenta</a>
                @endcan
                @if (! $receipt->isVoided())
                    @can('receipts.void')
                        · <a href="{{ route('receipts.void.form', $receipt) }}">Anular recibo</a>
                    @endcan
                @endif
            </nav>
            @if (session('status'))
                <p class="exito no-imprimir" role="status">{{ session('status') }}</p>
            @endif
            @if ($errors->any())
                <div class="error no-imprimir" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            <p class="nota-pantalla no-imprimir">Use Ctrl + P para imprimir</p>
            <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
            <p class="institucion">Instituto Hondureño de Educación por Radio — Choluteca</p>
            <h1>Recibo n.º {{ $receipt->formatted_number }}</h1>
            @if ($receipt->isVoided())
                <div class="sello-anulado" role="alert">
                    <p class="sello-titulo">ANULADO</p>
                    <p>Fecha: {{ $receipt->voided_at->format('d/m/Y H:i') }}</p>
                    <p>Anulado por: {{ $receipt->voided_by_name }}</p>
                    <p>Motivo: {{ $receipt->void_reason }}</p>
                </div>
            @endif
            <dl class="ficha">
                <dt>Fecha y hora</dt><dd>{{ $receipt->issued_at->format('d/m/Y H:i') }}</dd>
                <dt>Estudiante</dt><dd>{{ $receipt->student_name }}</dd>
                <dt>DNI</dt><dd>{{ $receipt->formatted_student_dni ?? 'Sin DNI' }}</dd>
            </dl>
            <div class="tabla-contenedor">
                <table>
                    <thead><tr><th>Descripción</th><th>Monto</th></tr></thead>
                    <tbody>
                        @foreach ($receipt->payments as $payment)
                            <tr>
                                <td>{{ $payment->description }}</td>
                                <td>{{ $payment->formatted_amount }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p><strong>Total: {{ $receipt->formatted_total }}</strong></p>
            <p>Forma de pago: {{ $receipt->payment_method->value }}</p>
            @if ($receipt->payment_reference !== null)
                <p>Referencia: {{ $receipt->payment_reference }}</p>
            @endif
            <p>Recibido por: {{ $receipt->received_by_name }}</p>
        </div>
    </main>
</body>
</html>
