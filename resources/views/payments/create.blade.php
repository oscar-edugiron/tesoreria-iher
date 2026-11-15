<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cobrar | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta tarjeta-ancha">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Cobrar</h1>
            <p><strong>{{ $student->first_names }} {{ $student->last_names }}</strong> · DNI: {{ $student->formatted_dni ?? 'Sin DNI' }}</p>
            @can('charges.view')
                <p><a href="{{ route('students.account', $student) }}">Volver al estado de cuenta</a></p>
            @endcan
            <p><a href="{{ route('students.show', $student) }}">Volver a la ficha</a></p>
            @if ($errors->any())
                <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            @if ($rows->isEmpty())
                <p class="aviso">El estudiante no tiene cargos pendientes.</p>
            @else
                <form method="POST" action="{{ route('students.payments.store', $student) }}">
                    @csrf
                    <input type="hidden" name="submission_token" value="{{ $submissionToken }}">
                    <div class="tabla-contenedor">
                        <table>
                            <thead><tr><th>Cobrar</th><th>Descripción</th><th>Año</th><th>Pendiente</th><th>Monto a pagar</th></tr></thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    <tr data-charge="{{ $row['charge']->id }}">
                                        <td><div class="casilla">
                                            <input id="selected_{{ $row['charge']->id }}" type="checkbox" name="lines[{{ $row['charge']->id }}][selected]" value="1" @checked(old('lines.'.$row['charge']->id.'.selected'))>
                                            <label for="selected_{{ $row['charge']->id }}">Marcar</label></div>
                                        </td>
                                        <td>{{ $row['charge']->description }}</td>
                                        <td>{{ $row['year'] ?? '—' }}</td>
                                        <td>{{ $row['formattedPending'] }}</td>
                                        <td>
                                            <input type="text" inputmode="decimal" name="lines[{{ $row['charge']->id }}][amount]" value="{{ old('lines.'.$row['charge']->id.'.amount', $row['pending']) }}" aria-label="Monto a pagar de {{ $row['charge']->description }}">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="campo">
                        <label for="payment_method">Forma de pago</label>
                        <select id="payment_method" name="payment_method" required>
                            <option value="">Seleccione</option>
                            @foreach ($paymentMethods as $method)
                                <option value="{{ $method->value }}" @selected(old('payment_method') === $method->value)>{{ $method->value }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="campo">
                        <label for="payment_reference">Referencia (opcional)</label>
                        <input id="payment_reference" name="payment_reference" type="text" value="{{ old('payment_reference') }}" maxlength="100">
                    </div>
                    <button type="submit">Registrar pago</button>
                </form>
            @endif
        </div>
    </main>
</body>
</html>
