# Carreras por grado y egreso según la carrera

> **Estado: DISEÑO APROBADO.** La directora del IHER explicó la regla en la visita del 8 de diciembre de 2026 y el responsable del proyecto aprobó este diseño el mismo día.

## Objetivo

Evitar matrículas imposibles (por ejemplo, «Octavo · BCH») y que el cierre de año sepa en qué grado egresa cada estudiante según su carrera.

## Regla institucional

| Grado | Carrera |
|---|---|
| Primero a Décimo | Ninguna |
| Undécimo | Obligatoria: BCH, BTPI o BTP en Administración de Empresas |
| Doceavo | Obligatoria: BTPI o BTP en Administración de Empresas |

| Carrera | Se ofrece en | Egresa en |
|---|---|---|
| BCH — Bachillerato en Ciencias y Humanidades | Undécimo | Undécimo |
| BTPI — Bachillerato Técnico Profesional en Informática | Undécimo y Doceavo | Doceavo |
| BTP en Administración de Empresas | Undécimo y Doceavo | Doceavo |

Para pasar a Doceavo de un bachillerato técnico hay que haber cursado su Undécimo. Quien elige BCH termina en Undécimo.

## Modelo de datos (migración aditiva)

| Cambio | Detalle |
|---|---|
| `grades.requires_career` | booleano, falso por defecto. Si es verdadero, toda matrícula de ese grado exige carrera; si es falso, no admite carrera. |
| Tabla `career_grade` | `career_id` y `grade_id` (FK, restringir al borrar), clave única por par. En qué grados se ofrece cada carrera. |
| `careers.final_grade_id` | FK opcional a `grades`. Grado en que egresa un aprobado de esa carrera. Debe ser uno de los grados en que se ofrece la carrera. |

La regla queda en datos: si la institución agrega una carrera, se configura en Organización académica sin cambiar código.

## Validación de matrículas

En toda creación o corrección de matrícula (pantalla de matricular, corregir y confirmación de propuestas):

1. Si el grado **no exige carrera**, la carrera debe quedar vacía. Mensaje: «El grado X no lleva carrera.».
2. Si el grado **exige carrera**, la carrera es obligatoria y debe ofrecerse en ese grado. Mensajes: «Seleccione la carrera para el grado X.» y «La carrera Y no se ofrece en el grado X.».
3. El formulario de matrícula muestra solo las carreras que se ofrecen en el grado elegido. Sin JavaScript, la lista completa se valida en el servidor; la vista agrupa las carreras indicando sus grados.

Las matrículas existentes que no cumplan la regla no se modifican de forma automática; el sistema las señala (ver «Datos existentes»).

## Egreso y promoción en el cierre de año

Para un aprobado, en este orden:

1. Si su carrera tiene `final_grade_id` igual a su grado → **egresa**.
2. Si no, si su grado es `is_final` → **egresa**.
3. Si no, si su grado tiene `next_grade_id` → **avanza** a ese grado:
   - si el grado siguiente exige carrera y la carrera actual se ofrece ahí, se conserva;
   - si el grado siguiente exige carrera y el estudiante no tiene una válida (por ejemplo, de Décimo a Undécimo), la propuesta se crea **sin carrera** y queda marcada «Falta elegir la carrera»;
   - si el grado siguiente no exige carrera, la propuesta va sin carrera.
4. Si no → **sin regla**.

Un reprobado repite el mismo grado con la misma carrera.

Una propuesta con decisión «Matricular» hacia un grado que exige carrera **no se puede confirmar sin carrera válida**; falla con el motivo «Falta elegir la carrera.».

El resumen del cierre muestra los egresados en total y desglosados por carrera y grado (por ejemplo, «BCH · Undécimo: 120»).

## Organización académica

- **Grados:** casilla «Exige carrera».
- **Carreras:** casillas «Se ofrece en» (grados) y lista «Egresa en» (uno de esos grados).
- Validaciones: una carrera con grados marcados debe ofrecerse solo en grados que exigen carrera; «Egresa en» debe ser uno de sus grados.

## Datos existentes

- No se cambian matrículas automáticamente.
- El listado de matrículas de un año, en el cierre, marca con un aviso las matrículas que no cumplen la regla (carrera en un grado sin carrera, o grado con carrera obligatoria sin carrera), para corregirlas a mano con «Corregir».
- Corregir la carrera de una matrícula con cargos sigue bloqueado, como hoy, porque las tarifas dependen de la carrera.

## Permisos

Sin permisos nuevos: la configuración usa `catalogs.manage` y las matrículas sus permisos actuales.

## Criterios de aceptación

1. Una matrícula de Primero a Décimo con carrera se rechaza; sin carrera se acepta.
2. Una matrícula de Undécimo sin carrera, o con una carrera que no se ofrece en Undécimo, se rechaza.
3. Una matrícula de Doceavo con BCH se rechaza.
4. Aprobado en Undécimo con BCH → egresado; con BTPI → propuesta a Doceavo con BTPI.
5. Aprobado en Doceavo con BTPI → egresado.
6. Aprobado en Décimo → propuesta a Undécimo sin carrera, marcada; confirmarla sin carrera falla; elegir BCH y confirmar crea la matrícula.
7. Reprobado en Undécimo con BTPI → propuesta al mismo grado y carrera.
8. El resumen desglosa egresados por carrera.
9. La configuración de grados y carreras valida sus reglas.
10. Ningún cargo, pago o recibo cambia.
