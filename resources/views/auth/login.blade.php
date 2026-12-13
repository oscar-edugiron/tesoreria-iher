<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
    <script src="{{ asset('js/mostrar-contrasena.js') }}" defer></script>
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta tarjeta-acceso">
            <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Iniciar sesión</h1>
            <p class="subtitulo">Ingrese sus credenciales para acceder al sistema de tesorería.</p>

            <form method="POST" action="{{ route('login') }}">
                @csrf
                <div class="campo">
                    <label class="solo-lectores" for="email">Correo electrónico</label>
                    <div class="campo-icono">
                        <span class="icono icono-correo" aria-hidden="true"></span>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="Correo electrónico" autocomplete="username" required autofocus>
                    </div>
                    @error('email')
                        <p class="error" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div class="campo">
                    <label class="solo-lectores" for="password">Contraseña</label>
                    <div class="campo-icono campo-contrasena">
                        <span class="icono icono-candado" aria-hidden="true"></span>
                        <input id="password" name="password" type="password" placeholder="Contraseña" autocomplete="current-password" required>
                        <button class="boton-ojo" type="button" data-campo="password" aria-label="Mostrar contraseña" aria-pressed="false" hidden><span class="icono" aria-hidden="true"></span></button>
                    </div>
                    @error('password')
                        <p class="error" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <button class="boton boton-principal boton-bloque" type="submit">Iniciar sesión</button>
            </form>
        </div>
    </main>
</body>
</html>
