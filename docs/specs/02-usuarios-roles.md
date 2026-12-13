# Administración de usuarios, roles y permisos

## Objetivo y alcance

Administrar cuentas del personal y restringir las operaciones mediante Spatie Laravel Permission y el guard `web`. La reactivación y el cambio o recuperación de contraseñas quedan fuera de esta entrega.

## Roles y permisos

- Administrador: `dashboard.view`, `users.view`, `users.create`, `users.update` y `users.deactivate`.
- Directora y Cajero: todos los permisos del sistema, igual que el Administrador, incluida la gestión de usuarios (decisión institucional del 13 de diciembre de 2026).
- Cada cuenta creada o editada tiene exactamente un rol. Los permisos se comprueban en el servidor.
- Las cuentas existentes conservan su estado activo al migrar, pero no reciben roles automáticamente.

## Criterios de aceptación

1. Los roles y permisos iniciales se crean sin duplicados al ejecutar el seeder específico varias veces.
2. El primer administrador se crea mediante un comando interactivo que solicita y confirma la contraseña sin mostrarla ni recibirla como argumento. El comando no sustituye usuarios existentes y rechaza su ejecución si ya existe un administrador.
3. Los usuarios autorizados pueden listar, crear, editar y desactivar usuarios de acuerdo con sus permisos. Las cuentas se conservan en la base de datos.
4. El correo electrónico es único, la contraseña se almacena como hash y cada rol seleccionado pertenece a los roles disponibles. La política técnica inicial exige al menos ocho caracteres y confirmación.
5. Una cuenta desactivada no puede iniciar sesión. En su siguiente petición protegida, una sesión ya iniciada se invalida y vuelve al formulario de acceso.
6. El usuario no puede desactivar su propia cuenta. No puede eliminarse el último administrador activo mediante desactivación o cambio de rol, aun cuando concurran solicitudes.
7. Las rutas administrativas requieren autenticación, una cuenta activa y el permiso correspondiente. La ausencia de permiso devuelve 403.
8. Las vistas son documentos HTML completos e independientes, con protección CSRF y sin layouts, includes ni componentes visuales compartidos.
9. Las pruebas se ejecutan exclusivamente en una base de datos aislada. No se ejecuta `migrate:fresh` contra MySQL de trabajo.

## Tareas

1. Escribir pruebas de roles, permisos, cuenta inicial y bloqueo de cuentas inactivas; comprobar que fallan.
2. Instalar una versión compatible de Spatie, publicar su migración y agregar el estado activo.
3. Implementar el seeder específico, el comando inicial, los permisos y el bloqueo de sesiones.
4. Escribir pruebas de administración de usuarios antes de implementar rutas, validaciones y vistas.
5. Ejecutar las pruebas aisladas, comprobar regresiones y aplicar formato PHP.

## Decisiones pendientes

- Decidido el 13 de diciembre de 2026: Directora y Cajero tienen acceso a todos los módulos, igual que el Administrador.
- Especificar reactivación de cuentas y recuperación o cambio de contraseñas.
- Confirmar con la institución si se requiere una política de contraseña más estricta que el mínimo técnico inicial.
