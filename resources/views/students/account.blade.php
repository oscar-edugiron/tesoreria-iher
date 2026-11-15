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
            @if ($rows->isEmpty())
                <p>No hay cargos registrados.</p>
            @else
                <div class="tabla-contenedor">
                    <table>
                        <thead><tr><th>Descripción</th><th>Concepto</th><th>Año</th><th>Monto</th>@can('charges.void')<th>Acciones</th>@endcan</tr></thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr data-charge="{{ $row['charge']->id }}">
                                    <td>{{ $row['charge']->description }}</td>
                                    <td>{{ $row['charge']->chargeConcept->name }}</td>
                                    <td>{{ $row['year'] ?? '—' }}</td>
                                    <td>{{ $row['charge']->formatted_amount }}</td>
                                    @can('charges.void')
                                        <td><a href="{{ route('charges.void.form', $row['charge']) }}">Anular</a></td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <p><strong>Total cargado: {{ $formattedTotal }}</strong></p>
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
