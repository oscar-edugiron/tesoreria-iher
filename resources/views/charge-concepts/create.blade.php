<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crear concepto de cobro | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Crear concepto de cobro</h1>
            <p><a href="{{ route('charge-concepts.index') }}">Volver a conceptos de cobro</a></p>
            @if ($errors->any())
                <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            <form method="POST" action="{{ route('charge-concepts.store') }}">
                @csrf
                <div class="campo"><label for="name">Nombre</label><input id="name" name="name" type="text" maxlength="100" value="{{ old('name') }}" required></div>
                <div class="campo">
                    <label for="kind">Tipo (no se puede cambiar después)</label>
                    <select id="kind" name="kind" required>
                        <option value="">Seleccione</option>
                        @foreach ($kinds as $kind)
                            <option value="{{ $kind->value }}" @selected(old('kind') === $kind->value)>{{ $kind->value }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit">Crear concepto de cobro</button>
            </form>
            <p><a href="{{ route('charge-concepts.index') }}">Cancelar</a></p>
        </div>
    </main>
</body>
</html>
