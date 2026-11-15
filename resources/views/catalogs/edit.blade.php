<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editar {{ $texts['singularLower'] }} | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Editar {{ $texts['singularLower'] }}</h1>
            <p><a href="{{ route('catalogs.index', $catalog) }}">Volver a {{ mb_strtolower($texts['plural']) }}</a></p>
            @if ($errors->any())
                <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            <form method="POST" action="{{ route('catalogs.update', [$catalog, $item->id]) }}">
                @csrf
                @method('PUT')
                <div class="campo"><label for="name">Nombre</label><input id="name" name="name" value="{{ old('name', $item->name) }}" maxlength="100" required></div>
                @if ($hasSortOrder)
                    <div class="campo"><label for="sort_order">Orden en las listas (0 a 999)</label><input id="sort_order" name="sort_order" type="number" min="0" max="999" step="1" value="{{ old('sort_order', $item->sort_order) }}" required></div>
                @endif
                <button type="submit">Guardar cambios</button>
            </form>
            <p><a href="{{ route('catalogs.index', $catalog) }}">Cancelar</a></p>
        </div>
    </main>
</body>
</html>
