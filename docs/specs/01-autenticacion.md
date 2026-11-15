# Autenticación del personal

## Objetivo y alcance

Permitir que el personal con una cuenta existente inicie y cierre sesión para acceder a una página administrativa protegida. Esta primera entrega no contempla creación de usuarios, recuperación de contraseñas ni roles o permisos.

## Criterios de aceptación

1. Una persona no autenticada puede consultar el formulario de inicio de sesión.
2. Un usuario existente puede ingresar con su correo electrónico y contraseña correctos y acceder a la página administrativa.
3. Un correo inexistente o una contraseña incorrecta no autentican al usuario y producen el mismo mensaje de error, sin conservar la contraseña introducida.
4. El correo electrónico y la contraseña son obligatorios; el correo debe tener un formato válido.
5. Una persona no autenticada que solicite la página administrativa es redirigida al inicio de sesión. Tras identificarse, puede volver a la página solicitada.
6. Un usuario autenticado puede cerrar sesión; después debe autenticarse nuevamente para acceder a la página protegida.
7. El acceso aplica protección contra intentos reiterados y los formularios utilizan protección CSRF.
8. Las vistas son documentos HTML completos e independientes, sin layouts ni componentes compartidos.

## Tareas y pruebas

1. Crear pruebas de características para el formulario, credenciales válidas e inválidas, validaciones, acceso protegido y cierre de sesión.
2. Comprobar que las pruebas nuevas fallen antes de implementar.
3. Implementar rutas, controlador y vistas usando la autenticación y las sesiones de Laravel.
4. Probar el límite de intentos y verificar que los mensajes no permitan distinguir cuentas existentes.
5. Ejecutar las pruebas en la base MySQL aislada `tesoreria_iher_test` y dar formato al código PHP. Las pruebas se niegan a ejecutarse en una base cuyo nombre no termine en `_test`.

## Pendientes

- Confirmar cómo se crearán y administrarán las cuentas iniciales.
- Definir roles y permisos concretos antes de integrar la autorización por perfiles.
- Confirmar el proceso de recuperación o cambio de contraseñas.
