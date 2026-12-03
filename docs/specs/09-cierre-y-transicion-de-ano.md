# Cierre del año académico y transición al siguiente

> **Estado: DISEÑO APROBADO, IMPLEMENTACIÓN PROVISIONAL.** El responsable del proyecto aprobó el diseño el 2 de diciembre de 2026. Las preguntas D1–D10 siguen sin respuesta de la directora: se implementa según la sección «Supuestos provisionales».

## Objetivo y alcance

Registrar el resultado académico de cada matrícula de un año y preparar, revisar y confirmar las matrículas del año siguiente, sin perder historial ni tocar las obligaciones financieras.

Quedan fuera:

- Calificaciones y notas: el sistema no las calcula. La institución entrega y valida el resultado.
- Generar cargos del año nuevo. Se sigue haciendo con «Generar cargos» de cada matrícula.
- Trasladar, condonar o mover deudas entre años.
- Importar resultados desde Excel.

## Principios

1. Un estudiante tiene un único registro personal. Las matrículas siguen separadas por año (único por estudiante y año).
2. Nada se elimina: ni matrículas, ni propuestas, ni resultados (se corrigen con autor y fecha).
3. El cierre académico **no modifica** cargos, pagos, recibos ni tarifas de ningún año. Las deudas se quedan en su matrícula, se ven en el estado de cuenta y se pueden cobrar después del cierre.
4. El grado siguiente no se deduce del orden numérico. Se configura por grado.
5. Ningún retirado, reprobado sin regla, pendiente o grado sin regla se matricula solo: toda matrícula nueva sale de una propuesta revisada y confirmada por alguien con permiso.
6. Repetir cualquier paso no duplica propuestas, matrículas ni cargos.

## Modelo de datos (migraciones aditivas)

### `grades`: cómo se avanza

| Campo | Tipo | Regla |
|---|---|---|
| `next_grade_id` | FK a `grades`, opcional | Grado al que pasa un aprobado. No puede ser el mismo grado. |
| `is_final` | booleano, falso por defecto | Último grado: un aprobado ahí egresa. |

Restricción: un grado no puede tener `next_grade_id` y `is_final` a la vez (CHECK). Un grado sin ninguno de los dos queda «sin regla».

### `enrollments`: resultado y origen

| Campo | Tipo | Regla |
|---|---|---|
| `academic_result` | texto opcional: `Aprobado` o `Reprobado` | Vacío = pendiente. |
| `result_recorded_at` | fecha y hora, opcional | Se llena junto con el resultado. |
| `result_recorded_by` | FK a `users`, opcional | |
| `result_notes` | texto (255), opcional | Observación, por ejemplo «materias pendientes». |
| `previous_enrollment_id` | FK a `enrollments`, opcional, único | Matrícula del año anterior de la que salió esta. |

Restricciones (CHECK):
- `academic_result` solo puede tener los dos valores o ser nulo;
- un resultado exige `result_recorded_at` y `result_recorded_by`;
- una matrícula `Retirado` no tiene resultado.

Retirar una matrícula con resultado exige borrar antes el resultado, con un mensaje claro.

«Egresado» no se guarda: es una matrícula Aprobada en un grado con `is_final`.

### `academic_years`: cierre de resultados

| Campo | Tipo |
|---|---|
| `results_closed_at` | fecha y hora, opcional |
| `results_closed_by` | FK a `users`, opcional |

Reabrir guarda la última reapertura: `results_reopened_at`, `results_reopened_by` y `results_reopen_reason`.

### `enrollment_proposals` (tabla nueva)

| Campo | Tipo | Regla |
|---|---|---|
| `id` | | |
| `source_enrollment_id` | FK a `enrollments`, **único** | Una propuesta por matrícula de origen. |
| `student_id` | FK | Copia del estudiante de origen. |
| `target_academic_year_id` | FK a `academic_years` | Año nuevo. |
| `grade_id` | FK, opcional | Obligatorio si la decisión es `Matricular`. |
| `career_id`, `shift_id`, `section_id` | FK, opcionales | |
| `decision` | `Matricular` o `No continúa` | |
| `status` | `Propuesta`, `Confirmada` o `Descartada` | |
| `created_enrollment_id` | FK a `enrollments`, opcional, único | Matrícula creada o ya existente que se enlazó. |
| `notes` | texto (255), opcional | |
| `manually_set` | booleano, por omisión falso | Verdadero si la propuesta se creó o se corrigió a mano. |
| `created_by`, `updated_by`, `confirmed_by` | FK a `users` | |
| `confirmed_at` | fecha y hora, opcional | |
| marcas de tiempo | | |

Todas las FK con «restringir al borrar».

Una propuesta `Confirmada` no se edita. Una `Descartada` se puede volver a `Propuesta`.

## Flujo

1. **Elegir el año** que se finaliza (sección nueva «Cierre de año» en el menú).
2. **Registrar resultados:** tabla de matrículas del año, filtrable por grado y sección, con cada estudiante, su grado, carrera, sección y estado. Para cada matrícula `Matriculado` se elige Aprobado, Reprobado o Pendiente y una observación opcional. Se guarda por lotes (la página o el grado filtrado). Las matrículas retiradas se listan sin edición. Con el año abierto, una acción en bloque marca como Aprobado a los pendientes del filtro actual: todo el año, un grado o un grado y sección (ver «Decisiones de implementación»).
3. **Resumen:** aprobados que avanzan, egresados, reprobados, retirados, pendientes y matrículas en grados sin regla, con totales por grado.
4. **Preparar propuestas** hacia un año destino que exista y sea posterior al año que se cierra:

| Situación de la matrícula de origen | Propuesta |
|---|---|
| Aprobado, grado con `next_grade_id` | `Matricular` en el grado siguiente, con la misma carrera, jornada y sección |
| Aprobado, grado final | Ninguna (egresa) |
| Reprobado | `Matricular` en el mismo grado, con la misma carrera, jornada y sección |
| Retirado | Ninguna. Se puede crear a mano una propuesta. |
| Pendiente | Ninguna hasta que tenga resultado |
| Grado sin regla | Ninguna, con aviso en el resumen |
| El estudiante ya tiene matrícula en el año destino | Ninguna, contado como «ya matriculado» |

   Se puede ejecutar varias veces: solo crea las propuestas que faltan y nunca modifica las existentes.
5. **Revisar y corregir:** listado de propuestas con filtros y saldo pendiente de años anteriores del estudiante (informativo). Cada propuesta `Propuesta` se edita: grado, carrera, jornada, sección, decisión y nota. Desde una matrícula retirada, Aprobada en grado final o en grado sin regla, se puede crear una propuesta a mano.
6. **Confirmar**, una por una o por selección: por cada propuesta `Propuesta` con decisión `Matricular`, en una transacción con bloqueo de la propuesta:
   - si el estudiante ya tiene matrícula en el año destino, no se crea otra: se enlaza en `created_enrollment_id` y la propuesta queda `Confirmada` con la nota «ya estaba matriculado»;
   - si no, se crea la matrícula (estado `Matriculado`, fecha de matrícula = fecha de confirmación, editable en el formulario de confirmación, sin ser futura) con `previous_enrollment_id`;
   - el grado, la carrera, la jornada y la sección deben estar activos, igual que al matricular a mano;
   - **no se crea ningún cargo.**

   Las propuestas con decisión `No continúa` pasan a `Confirmada` sin crear nada. El resultado del lote dice cuántas se crearon, cuántas se enlazaron y cuáles fallaron, y por qué.
7. **Cerrar resultados del año:**
   - Lo permite aunque haya pendientes, mostrando cuántos.
   - Ya cerrado, no se pueden registrar ni cambiar resultados de ese año.
   - Reabrir exige permiso y un motivo.
   - Cerrar no afecta propuestas, cobros ni anulaciones.

## Permisos

| Permiso | Uso |
|---|---|
| `academic-results.manage` | Registrar y corregir resultados, ver el resumen, cerrar y reabrir resultados del año, configurar el grado siguiente o final |
| `enrollment-transition.prepare` | Preparar, crear a mano, editar y descartar propuestas |
| `enrollment-transition.confirm` | Confirmar propuestas (crea matrículas) |

Solo el Administrador los recibe por ahora. La configuración del grado siguiente o final está en el formulario de grados (Organización académica) y exige `catalogs.manage`.

## Supuestos provisionales

| N.º | Supuesto |
|---|---|
| D1 | El grado siguiente y el final se configuran en el sistema. Si al avanzar cambia la carrera, se corrige en la propuesta. |
| D2 | Un reprobado repite el mismo grado, sin límite de veces. |
| D3 | «Aprobado con materias pendientes» se registra como Aprobado con observación. El cobro de materias retrasadas es un «otro cobro». |
| D4 | Una deuda de años anteriores no impide matricularse; solo se muestra. |
| D5 | La institución entrega los resultados y el Administrador los registra por grado y sección. |
| D6 | El Administrador cierra los resultados; reabrir exige motivo. |
| D7 | Las matrículas creadas llevan la fecha de confirmación, editable al confirmar. |
| D8 | Al avanzar se conservan la carrera, la jornada y la sección; se corrigen en la propuesta. |
| D9 | Un grado por estudiante y año (ya lo exige la matrícula única por año). |
| D10 | Sí, se permite confirmar hacia un año académico desactivado. |

## Preguntas para la directora

- **D1.** ¿Cuál es el grado siguiente de cada grado y cuál es el último? ¿En qué grado se elige la carrera?
- **D2.** ¿Un reprobado siempre repite el mismo grado? ¿Hay un límite de veces?
- **D3.** ¿Existe «aprobado con materias pendientes»? ¿Avanza de grado?
- **D4.** ¿Una deuda del año anterior impide matricularse en el siguiente?
- **D5.** ¿Quién entrega los resultados, en qué formato y en qué fecha?
- **D6.** ¿Cuándo se considera cerrado el año y quién autoriza reabrirlo?
- **D7.** ¿Qué fecha de matrícula llevan las matrículas del año nuevo?
- **D8.** ¿Un estudiante conserva su jornada y sección al avanzar?
- **D9.** ¿Hay estudiantes que adelanten más de un grado en un año?
- **D10.** ¿Se puede confirmar hacia un año académico desactivado?

## Decisiones de implementación

- **Paginación de resultados.** La tabla de resultados se pagina de 100 en 100 matrículas conservando los filtros de grado y sección, en el orden grado, sección y apellidos. PHP descarta en silencio las variables que pasan de `max_input_vars` (1000 por omisión; cada fila envía dos), de modo que un formulario sin paginar perdería filas sin avisar. El formulario envía además `row_count`, el número de matrículas «Matriculado» editables de la página; si `row_count` falta o no coincide con las filas recibidas, se rechaza todo el lote con «No se recibieron todos los resultados del formulario. Vuelva a intentarlo con menos filas.» y no se guarda nada.
- **Aprobar pendientes en bloque.** Con casi todos los estudiantes aprobando, la pantalla de resultados ofrece, con el año abierto, `POST /cierre-de-ano/{año}/resultados/aprobar-pendientes` (permiso `academic-results.manage`, casilla de confirmación obligatoria). Con un solo UPDATE bajo el bloqueo del año, marca como `Aprobado` únicamente las matrículas del año (del grado y la sección enviados, si se envían; si no, de todos los grados) que están `Matriculado` y sin resultado, con la fecha y el autor de la acción y sin tocar las observaciones. Nunca modifica las que ya tienen resultado (Aprobado o Reprobado), las retiradas ni las de otro grado, sección o año; un año cerrado se rechaza con el mismo mensaje del registro normal. Los reprobados se corrigen después a mano. No toca cargos, pagos, recibos ni tarifas.
- **Listado de propuestas.** También se pagina de 100 en 100 con sus filtros. El saldo informativo de años anteriores solo consulta los cargos de los estudiantes de la página, y las casillas de confirmación por lote actúan sobre la página visible.
- **Propuesta desactualizada.** Al confirmar, dentro de la transacción y con la propuesta y la matrícula de origen bloqueadas, se comprueba que el origen siga respaldándola. En las propuestas automáticas falla sin crear nada si el origen está «Retirado», si ya no tiene resultado o si el resultado actual no corresponde al grado propuesto (Aprobado: el grado siguiente configurado; Reprobado: el mismo grado). Las propuestas creadas o corregidas a mano (`manually_set`) no se comparan con el origen, porque son una decisión deliberada que puede apartarse de la regla; por ejemplo, un estudiante retirado que regresa al año siguiente. Guardar una edición marca la propuesta como hecha a mano.
- **Propuesta manual.** Admite cualquier matrícula del año de origen que no tenga propuesta, esté matriculada, retirada o sin resultado.
- **Año destino.** Confirmar no exige que el año destino esté activo (pregunta D10, con el supuesto «Sí, se permite»).
- **Concurrencia.** Ante un interbloqueo al confirmar, esa propuesta se reintenta hasta 3 veces; si persiste, se cuenta como fallida con «Conflicto de concurrencia; intente de nuevo.» y el lote continúa.
- **Origen y resultado inmutables.** No se puede cambiar el año ni el grado de una matrícula con resultado académico, o que sea origen o resultado de una propuesta.
- **Estado administrativo derivado.** La matrícula no guarda «Vigente» ni «Finalizada»: se calculan a partir de `status` y `academic_result` (`Enrollment::isCurrent()`, `isFinished()`, `administrativeStatusLabel()` y `scopeCurrent()`). «Vigente» es Matriculado sin resultado; «Finalizada», Matriculado con resultado confirmado (Aprobado o Reprobado); «Retirada», `status` Retirado. La ficha del estudiante muestra el estado y el resultado de cada matrícula (Pendiente si está vigente, «—» si está retirada) y solo ofrece «Retirar» a las vigentes; «Generar cargos» sigue disponible para vigentes y finalizadas. El listado de estudiantes y sus cifras de matriculados usan `current()`. Los conteos por año del panel, los reportes y el cierre de año siguen contando `status = Matriculado` del año, con o sin resultado.
- **Advertencia de fecha al confirmar.** Si la fecha de matrícula enviada no cae dentro del año calendario igual al año académico destino de las matrículas creadas, el resultado del lote añade «La fecha de matrícula DD/MM/AAAA no está dentro del año académico AAAA.». Es un aviso: no bloquea la confirmación y se muestra junto al mensaje de éxito.

## Criterios de aceptación

1. Se registra Aprobado, Reprobado o pendiente con autor y fecha; un retirado no acepta resultado; retirar una matrícula con resultado exige quitarlo antes.
2. El resumen cuenta correctamente aprobados que avanzan, egresados, reprobados, retirados, pendientes y sin regla.
3. Un aprobado en un grado con siguiente recibe propuesta al grado configurado, aunque no sea el siguiente por `sort_order`.
4. Un aprobado en grado final no recibe propuesta y cuenta como egresado.
5. Un reprobado recibe propuesta al mismo grado.
6. Retirados, pendientes y grados sin regla no reciben propuesta automática.
7. Preparar dos veces no duplica propuestas ni modifica las corregidas.
8. Confirmar crea una matrícula con `previous_enrollment_id`. Confirmar dos veces, o en dos peticiones simultáneas, no crea dos matrículas. Si el estudiante ya tenía matrícula en el año destino, se enlaza y no se duplica.
9. Confirmar no crea cargos. «Generar cargos» después usa las tarifas del año nuevo, y los cargos del año anterior no cambian.
10. Los cargos, pagos, recibos y saldos del año cerrado son idénticos antes y después de todo el proceso, y se puede cobrar una deuda vieja después del cierre.
11. Con los resultados cerrados, registrar o cambiar resultados da error; reabrir exige permiso y motivo.
12. Un estudiante que regresa tras varios años se matricula con su mismo registro y sus matrículas antiguas no cambian.
13. Sin el permiso correspondiente, cada acción responde 403.
14. Las funcionalidades existentes siguen funcionando.
