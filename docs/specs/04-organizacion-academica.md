# Organización académica y matrículas (Fase 3B)

> **Estado: DISEÑO APROBADO, IMPLEMENTACIÓN PROVISIONAL.** El responsable del proyecto aprobó el diseño de tablas el 15 de noviembre de 2026. Las preguntas Q1–Q6 de la sección «Decisiones pendientes» siguen sin respuesta de la directora: se implementa según la sección «Supuestos provisionales», que debe revisarse cuando lleguen las respuestas.

## Objetivo y alcance

Registrar en qué año, grado y carrera estudia cada estudiante, conservar su historial de matrículas y permitir retiros y reingresos. Esta información será la base de las tarifas, los pagos y los estados de cuenta, porque los estudiantes del mismo grado y carrera pagan las mismas tarifas en un año dado.

Quedan fuera de esta entrega:

- Tarifas, cobros, pagos y recibos.
- Calificaciones, asistencia y materias (incluidas las materias retrasadas).
- Importación de matrículas históricas.
- Obligaciones financieras posteriores a un retiro (regla aún no confirmada).

La entrega se divide en dos partes que se implementan y aprueban por separado:

- **3B-1. Catálogos:** años académicos, grados, carreras, jornadas y secciones.
- **3B-2. Matrículas:** matricular, consultar el historial, retirar y reingresar.

## Principios confirmados

1. El registro personal del estudiante (`students`) no cambia; cada matrícula hace referencia a él.
2. Un estudiante conserva todas sus matrículas de años anteriores. Nada se elimina: los catálogos se desactivan y las matrículas se retiran.
3. Un estudiante que regresa años después usa su mismo registro personal y recibe una matrícula nueva.
4. Vistas HTML completas e independientes, permisos de Spatie, validación en el servidor y pruebas en `tesoreria_iher_test`, igual que en las fases anteriores.

## Modelo de datos propuesto

### Catálogos (3B-1)

Todos tienen `id`, `is_active` (verdadero por defecto) y marcas de tiempo. Un elemento inactivo no puede usarse en matrículas nuevas, pero las matrículas antiguas lo conservan.

| Tabla | Campos propios | Unicidad | Observaciones |
|---|---|---|---|
| `academic_years` | `year` (entero, p. ej. 2027) | `year` | Año lectivo de febrero a noviembre. |
| `grades` | `name`, `sort_order` (entero) | `name` | `sort_order` define el orden en listas. |
| `careers` | `name` | `name` | |
| `shifts` | `name` | `name` | Jornadas. |
| `sections` | `name` | `name` | Catálogo simple de nombres de sección (A, B…). |

Los catálogos empiezan **vacíos**: la institución registra sus propios grados, carreras, jornadas y secciones desde la aplicación. No se inventan valores.

### Matrículas (3B-2)

Tabla `enrollments`:

| Campo | Tipo | Obligatorio | Observaciones |
|---|---|---|---|
| `id` | entero autoincremental | sí | |
| `student_id` | referencia a `students` | sí | No se puede borrar un estudiante con matrículas. |
| `academic_year_id` | referencia a `academic_years` | sí | |
| `grade_id` | referencia a `grades` | sí | |
| `career_id` | referencia a `careers` | no | Vacío en los grados sin carrera. |
| `shift_id` | referencia a `shifts` | no | |
| `section_id` | referencia a `sections` | no | |
| `enrolled_on` | fecha | sí | Fecha de matrícula; por defecto, hoy. |
| `status` | texto: `Matriculado` o `Retirado` | sí | |
| `withdrawn_on` | fecha | no | Obligatoria si el estado es `Retirado`. |
| `withdrawal_reason` | texto, hasta 255 | no | |
| `created_at`, `updated_at` | fecha y hora | sí | |

Restricciones: único en (`student_id`, `academic_year_id`), sujeto a Q3; todas las referencias usan «restringir al borrar».

Relaciones: un estudiante tiene muchas matrículas; cada matrícula pertenece a un año, un grado y, opcionalmente, una carrera, una jornada y una sección.

## Roles y permisos propuestos

> Desde el 13 de diciembre de 2026 los tres roles tienen todos los permisos (spec 02); la tabla refleja la decisión original.

| Permiso | Para qué | Administrador | Directora | Cajero |
|---|---|---|---|---|
| `catalogs.manage` | Crear, editar y desactivar catálogos | sí | pendiente (Q5) | no |
| `enrollments.view` | Ver matrículas e historial | sí | pendiente (Q5) | pendiente (Q5) |
| `enrollments.create` | Matricular | sí | pendiente (Q5) | pendiente (Q5) |
| `enrollments.update` | Corregir, retirar y reingresar | sí | pendiente (Q5) | pendiente (Q5) |

## Criterios de aceptación

### 3B-1. Catálogos

1. Un usuario con `catalogs.manage` puede listar, crear, editar, desactivar y reactivar años, grados, carreras, jornadas y secciones.
2. Los nombres (y el año) son obligatorios y no se repiten dentro de su catálogo, sin distinguir mayúsculas.
3. Ningún catálogo tiene eliminación. Un elemento inactivo no aparece al matricular.
   - Un año académico que ya tiene matrículas no puede cambiar de número: se desactiva y se crea otro. Los nombres de grados, carreras, jornadas y secciones en uso sí pueden corregirse, para arreglar erratas.
4. Sin el permiso, la respuesta es 403; sin sesión, se redirige al inicio de sesión.

### 3B-2. Matrículas

5. Un usuario con `enrollments.create` puede matricular a un estudiante desde su ficha, eligiendo año, grado y, opcionalmente, carrera, jornada y sección entre los elementos activos.
6. Un estudiante no puede tener dos matrículas en el mismo año académico; el intento se rechaza con un mensaje claro, también si ocurre por dos envíos simultáneos.
7. La ficha del estudiante muestra su historial de matrículas, de la más reciente a la más antigua, a quien tenga `enrollments.view`.
8. Un usuario con `enrollments.update` puede corregir los datos de una matrícula, retirarla (con fecha y motivo opcional) y reingresarla. La fecha de retiro no puede ser anterior a la de matrícula ni futura.
9. Retirar o reingresar no borra la matrícula: el historial la conserva. El reingreso pide confirmación en una página propia, porque borra la fecha y el motivo del retiro (supuesto Q4).
   - La base de datos rechaza por sí misma un estado desconocido, un retiro sin fecha y una fecha de retiro anterior a la de matrícula.
10. El listado de estudiantes permite filtrar por año académico y grado.
11. No existe ninguna forma de eliminar una matrícula desde la aplicación.

## Tareas

Cada tarea sigue TDD. La parte 3B-2 no empieza hasta que 3B-1 esté aprobada y probada.

1. Permisos nuevos en `RolesAndPermissionsSeeder`, con sus pruebas.
2. 3B-1: migraciones, modelos y factories de los cinco catálogos; pantallas de administración y pruebas.
3. 3B-2: migración, modelo y factory de `enrollments`; matricular desde la ficha; historial.
4. 3B-2: corrección, retiro y reingreso.
5. Filtro por año y grado en el listado de estudiantes.
6. Suite completa, Pint y revisión de código. Respaldo y `php artisan migrate` en `tesoreria_iher` solo con autorización.

## Supuestos provisionales

| Pregunta | Supuesto si no hay respuesta |
|---|---|
| Q1 | Los catálogos empiezan vacíos y la institución los llena. |
| Q2 | Jornada y sección son opcionales en la matrícula. |
| Q3 | Una sola matrícula por estudiante y año académico. |
| Q4 | El retiro guarda fecha y motivo opcional. El reingreso en el mismo año reactiva la misma matrícula y borra la fecha de retiro; no se guarda un historial de retiros dentro del año. |
| Q5 | Solo el Administrador recibe los permisos nuevos. |
| Q6 | El año académico es un número (2027), sin períodos ni semestres. |

## Decisiones pendientes

Preguntas para la directora del IHER:

- **Q1. Grados y carreras.** ¿Qué grados y qué carreras ofrece la sede? ¿Todos los grados tienen carrera o solo los de bachillerato?
- **Q2. Jornadas y secciones.** ¿La sede organiza a los estudiantes por jornada y sección? ¿O usa otra forma de agruparlos (por ejemplo, grupos de tutoría o días de asistencia)?
- **Q3. Matrículas por año.** ¿Puede un estudiante estar matriculado en dos grados o carreras en un mismo año?
- **Q4. Retiros y reingresos.** ¿Qué se registra cuando un estudiante se retira? Si regresa el mismo año, ¿continúa con la misma matrícula o se hace una nueva?
- **Q5. Roles.** ¿Quién matricula y quién registra los retiros? ¿Quién mantiene la lista de grados y carreras?
- **Q6. Año académico.** ¿El año se divide en períodos o semestres que el sistema deba conocer? ¿Hay inscripciones tardías con reglas propias?
