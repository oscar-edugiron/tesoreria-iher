# Gestión de estudiantes: datos personales (Fase 3A)

> **Estado: IMPLEMENTACIÓN PROVISIONAL.** Las preguntas P1–P5 de la sección «Decisiones pendientes» siguen sin respuesta de la directora. Los puntos marcados como pendientes se implementan según la sección «Supuestos provisionales» y deben revisarse cuando lleguen las respuestas.

## Supuestos provisionales

Por decisión del responsable del proyecto, la implementación avanza sin esperar las respuestas, con los supuestos más conservadores y fáciles de cambiar. Cada uno se revisará cuando responda la directora.

| Pregunta | Supuesto provisional | Cómo se cambia después |
|---|---|---|
| P1 | Solo nombres y apellidos son obligatorios. Fecha de nacimiento, teléfono y dirección son opcionales. No hay datos de encargado. | Volver obligatorio un campo o añadir columnas con una migración nueva. |
| P2 | El DNI es opcional y único cuando existe. No hay código interno de estudiante. | Añadir el código o volver obligatorio el DNI. |
| P3 | Un posible duplicado (mismos nombres, apellidos y fecha de nacimiento) solo genera una advertencia que exige confirmación explícita; no bloquea. | Cambiar la regla en el Form Request. |
| P4 | **Decidida el 13 dic 2026:** Administrador, Directora y Cajero reciben todos los permisos (spec 02). | Asignar permisos en `RolesAndPermissionsSeeder`. |
| P5 | Todos los datos pueden corregirse con `students.update`. No se registra quién hizo cada corrección. | Añadir `created_by` / `updated_by` o una bitácora. |

## Objetivo y alcance

Registrar, buscar, consultar y corregir los datos personales de los estudiantes del IHER (aproximadamente 2,600), para que cada persona tenga un único registro que más adelante sirva de base a sus matrículas, pagos y recibos.

Quedan fuera de esta entrega:

- Grados, carreras, secciones, jornadas, años académicos, matrículas, retiros y reingresos (Fase 3B).
- Pagos, recibos y estados de cuenta.
- Eliminación o archivo de estudiantes.
- Importación o migración de registros históricos desde carpetas o Excel.

## Principios confirmados

1. Cada estudiante tiene **un solo registro personal permanente**, aunque estudie en varios años o regrese después de mucho tiempo. Las matrículas de la Fase 3B harán referencia a este registro; no lo duplicarán.
2. La tabla de estudiantes guarda **solo datos personales**. El estado académico (activo, retirado, reingreso), el grado y la carrera pertenecen a las matrículas.
3. No se eliminan estudiantes. Esta entrega no incluye ninguna ruta de eliminación.
4. Las operaciones requieren autenticación, una cuenta activa y el permiso de Spatie correspondiente; la validación se realiza en el servidor.
5. Las vistas son documentos HTML completos e independientes, con protección CSRF y sin layouts, includes ni componentes visuales compartidos. Pueden compartir `public/css/administracion.css`.

## Modelo de datos propuesto

Tabla `students`. **Propuesta preliminar, no aprobada.**

| Campo | Tipo propuesto | Obligatorio | Observaciones |
|---|---|---|---|
| `id` | entero autoincremental | sí | Clave interna. |
| `dni` | texto de 13 caracteres, único | pendiente (P2) | Se guarda solo con dígitos (`0601199001234`) y se muestra con guiones (`0601-1990-01234`). La unicidad admite varios estudiantes sin DNI. |
| `first_names` | texto, hasta 100 | sí | Nombres. |
| `last_names` | texto, hasta 100 | sí | Apellidos. |
| `birth_date` | fecha | pendiente (P1) | No puede ser una fecha futura. |
| `phone` | texto, hasta 20 | pendiente (P1) | |
| `address` | texto, hasta 255 | pendiente (P1) | |
| `created_at`, `updated_at` | fecha y hora | sí | En hora de Honduras. |

Índices: único en `dni` e índice compuesto en (`last_names`, `first_names`) para la búsqueda y el orden del listado.

Campos que podrían añadirse según P1, P2 y P5: datos de un encargado o tutor, correo electrónico, sexo, lugar de residencia, un código interno de estudiante, y `created_by` / `updated_by` para saber qué usuario registró o corrigió la ficha.

## Roles y permisos propuestos

> Desde el 13 de diciembre de 2026 los tres roles tienen todos los permisos (spec 02); la tabla refleja la decisión original.

| Permiso | Administrador | Directora | Cajero |
|---|---|---|---|
| `students.view` | sí | pendiente (P4) | pendiente (P4) |
| `students.create` | sí | pendiente (P4) | pendiente (P4) |
| `students.update` | sí | pendiente (P4) | pendiente (P4) |

Los permisos se añaden en `RolesAndPermissionsSeeder`, que debe seguir siendo repetible sin crear duplicados. Las cuentas existentes conservan sus roles.

## Criterios de aceptación

1. Un usuario con `students.view` puede ver el listado de estudiantes, paginado de 20 en 20 y ordenado por apellidos y nombres.
2. Puede buscar por nombre, apellido o DNI. La búsqueda acepta coincidencias parciales, y el DNI se encuentra se escriba con o sin guiones. Si no hay resultados, se muestra un mensaje claro.
3. Puede consultar la ficha completa de un estudiante.
4. Un usuario con `students.create` puede registrar un estudiante. Los datos se validan en el servidor y los errores se muestran en español junto al formulario, conservando lo ya escrito.
5. El DNI, cuando se proporciona, debe tener 13 dígitos después de quitar los guiones y no puede repetirse. Un DNI ya registrado se rechaza con un mensaje que identifica que el estudiante ya existe.
6. El tratamiento de posibles duplicados sin DNI se define según P3. Propuesta inicial: si coinciden nombres, apellidos y fecha de nacimiento, el sistema advierte y pide una confirmación explícita, sin bloquear el registro.
7. Un usuario con `students.update` puede corregir los datos de un estudiante con las mismas validaciones; el DNI del propio estudiante no cuenta como duplicado.
8. Sin el permiso correspondiente, la respuesta es 403. Una persona no autenticada es redirigida al inicio de sesión.
9. No existe ninguna forma de eliminar un estudiante desde la aplicación.
10. El panel muestra el enlace a estudiantes solo a quien tenga `students.view`.
11. Las pruebas se ejecutan exclusivamente en `tesoreria_iher_test`.

## Tareas

Cada tarea sigue TDD: escribir las pruebas, comprobar que fallan, implementar lo mínimo y volver a ejecutar la suite completa.

1. Pruebas de los nuevos permisos y del seeder; agregar los permisos.
2. Migración de `students`, modelo `Student` y su factory.
3. Pruebas de listado y búsqueda; implementar rutas, controlador y vista.
4. Pruebas de registro, validación y DNI duplicado; implementar con un Form Request.
5. Pruebas de consulta y edición; implementar.
6. Enlace condicional desde el panel.
7. Ejecutar la suite completa y Pint. Aplicar la migración a `tesoreria_iher` solo con autorización, mediante `php artisan migrate` (nunca `migrate:fresh` ni `migrate:reset`), y ejecutar el seeder de roles para registrar los permisos nuevos.

## Decisiones pendientes

Preguntas para la directora del IHER:

- **P1. Datos personales.** ¿Qué datos se piden hoy en la ficha física del estudiante? ¿Cuáles son obligatorios? ¿Se necesita un encargado o tutor, por ejemplo para menores de edad?
- **P2. Estudiantes sin DNI.** ¿Hay estudiantes que no tienen DNI o no lo presentan, y aproximadamente cuántos? ¿Cómo se les identifica hoy (partida de nacimiento, número de expediente, otro)? Según la respuesta, el DNI será opcional o se añadirá un código interno de estudiante.
- **P3. Duplicados y reingresos.** Cuando un estudiante regresa años después, ¿cómo se comprueba hoy que es la misma persona? ¿Se debe bloquear un registro que parece duplicado o solo advertir? Hoy el sistema no advierte cuando coinciden nombres y apellidos pero solo uno de los dos registros tiene fecha de nacimiento: ¿debe advertir también en ese caso?
- **P4. Roles autorizados.** ¿Quién registra estudiantes nuevos y quién corrige sus datos: la Directora, el Cajero o ambos? ¿El Cajero debe poder consultar estudiantes para cobrar aunque no los registre?
- **P5. Corrección de datos.** ¿Cualquier dato puede corregirse, o el DNI y el nombre requieren autorización especial? ¿Se necesita saber quién hizo cada corrección y cuándo?
