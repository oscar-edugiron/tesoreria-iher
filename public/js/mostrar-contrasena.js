/*
 * Ojito para ver u ocultar una contraseña. Única excepción a la regla de no
 * usar JavaScript en las pantallas (decisión del responsable del proyecto,
 * 13 dic 2026). Sin JavaScript el botón queda oculto y el campo funciona igual.
 */
document.querySelectorAll('.boton-ojo[data-campo]').forEach(function (boton) {
    var campo = document.getElementById(boton.dataset.campo);

    if (!campo) {
        return;
    }

    boton.hidden = false;
    boton.addEventListener('click', function () {
        var mostrar = campo.type === 'password';

        campo.type = mostrar ? 'text' : 'password';
        boton.setAttribute('aria-pressed', mostrar ? 'true' : 'false');
        boton.setAttribute('aria-label', mostrar ? 'Ocultar contraseña' : 'Mostrar contraseña');
        boton.classList.toggle('visible', mostrar);
        campo.focus();
    });
});
