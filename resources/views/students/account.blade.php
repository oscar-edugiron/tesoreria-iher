<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Estado de cuenta | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta tarjeta-ancha">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Estado de cuenta</h1>
            <p><strong>{{ $student->first_names }} {{ $student->last_names }}</strong> · DNI: {{ $student->formatted_dni ?? 'Sin DNI' }}</p>
            <p><a href="{{ route('students.show', $student) }}">Volver a la ficha</a></p>
            @if (session('status'))
                <p class="exito" role="status">{{ session('status') }}</p>
            @endif
            @if ($errors->any())
                <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            @can('charges.create')
                <p><a href="{{ route('students.charges.create', $student) }}">Registrar otro cobro</a></p>
            @endcan
            @can('payments.create')
                <p><a href="{{ route('students.payments.create', $student) }}">Cobrar</a></p>
            @endcan
            @if ($rows->isEmpty())
                <p>No hay cargos registrados.</p>
            @else
                <div class="tabla-contenedor">
                    <table>
                        <thead><tr><th>Descripción</th><th>Concepto</th><th>Año</th><th>Monto</th><th>Pagado</th><th>Pendiente</th>@can('charges.void')<th>Acciones</th>@endcan</tr></thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr data-charge="{{ $row['charge']->id }}">
                                    <td>{{ $row['charge']->description }}</td>
                                    <td>{{ $row['charge']->chargeConcept->name }}</td>
                                    <td>{{ $row['year'] ?? '—' }}</td>
                                    <td>{{ $row['charge']->formatted_amount }}</td>
                                    <td>{{ $row['formattedPaid'] }}</td>
                                    <td>{{ $row['formattedPending'] }}</td>
                                    @can('charges.void')
                                        <td>@if ($row['canVoid'])<a href="{{ route('charges.void.form', $row['charge']) }}">Anular</a>@endif</td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <p><strong>Total cargado: {{ $formattedTotal }}</strong></p>
            <p><strong>Total pagado: {{ $formattedPaidTotal }}</strong></p>
            <p><strong>Total pendiente: {{ $formattedPendingTotal }}</strong></p>
            @can('receipts.view')
                <h2>Recibos</h2>
                @if ($receipts->isEmpty())
                    <p>Sin recibos.</p>
                @else
                    <div class="tabla-contenedor">
                        <table>
                            <thead><tr><th>Número</th><th>Fecha</th><th>Total</th><th>Forma de pago</th><th>Estado</th><th>Acciones</th></tr></thead>
                            <tbody>
                                @foreach ($receipts as $receipt)
                                    <tr>
                                        <td>{{ $receipt->formatted_number }}</td>
                                        <td>{{ $receipt->issued_at->format('d/m/Y H:i') }}</td>
                                        <td>{{ $receipt->formatted_total }}</td>
                                        <td>{{ $receipt->payment_method->value }}</td>
                                        <td>{{ $receipt->status->value }}</td>
                                        <td><a href="{{ route('receipts.show', $receipt) }}">Ver</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endcan
            @if ($voidedCharges->isNotEmpty())
                <h2>Cargos anulados</h2>
                <div class="tabla-contenedor">
                    <table>
                        <thead><tr><th>Descripción</th><th>Monto</th><th>Fecha</th><th>Anulado por</th><th>Motivo</th></tr></thead>
                        <tbody>
                            @foreach ($voidedCharges as $charge)
                                <tr>
                                    <td>{{ $charge->description }}</td>
                                    <td>{{ $charge->formatted_amount }}</td>
                                    <td>{{ $charge->voided_at->format('d/m/Y H:i') }}</td>
                                    <td>{{ $charge->voider->name }}</td>
                                    <td>{{ $charge->void_reason }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <p><a href="{{ route('students.show', $student) }}">Volver a la ficha</a></p>
        </div>
    </main>
</body>
</html>
