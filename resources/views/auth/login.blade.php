<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Iniciar sesión</h1>
            <p>Ingrese sus credenciales para acceder al sistema de tesorería.</p>

            <form method="POST" action="{{ route('login') }}">
                @csrf
                <div class="campo">
                    <label for="email">Correo electrónico</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
                    @error('email')
                        <p class="error" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div class="campo">
                    <label for="password">Contraseña</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required>
                    @error('password')
                        <p class="error" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit">Iniciar sesión</button>
            </form>
        </div>
    </main>
</body>
</html>
