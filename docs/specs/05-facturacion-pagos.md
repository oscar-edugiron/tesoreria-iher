# Tarifas, cobros, pagos y recibos (Fase 4)

> **Estado: DISEÑO APROBADO CON CAMBIOS, IMPLEMENTACIÓN PROVISIONAL.** El 15 de noviembre de 2026 el responsable del proyecto respondió las preguntas R2, R3, R4 y R6 (ver «Decisiones tomadas»). Las demás (R1, R7–R11) siguen sin respuesta de la directora y se implementan según «Supuestos provisionales».

## Objetivo y alcance

Registrar lo que cada estudiante debe pagar, cobrarlo y emitir un recibo, de modo que en cualquier momento pueda consultarse qué ha pagado y qué tiene pendiente.

La fase se divide en tres partes que se aprueban e implementan por separado:

- **4A. Conceptos y tarifas:** qué se cobra y cuánto cuesta cada año.
- **4B. Cargos y estado de cuenta:** lo que debe cada estudiante.
- **4C. Cobro y recibos:** registrar un pago y emitir su recibo.

Quedan fuera de esta fase:

- Reportes de ingresos y cierres de caja (Fase 6).
- Importación de pagos y deudas históricas (R8).
- Descuentos y becas, hasta que se confirme si existen (R10).

## Decisiones tomadas

Respuestas del responsable del proyecto (15 de noviembre de 2026):

- **R2.** Las mensualidades también pueden pagarse en cuotas, en casos específicos. Por tanto, cualquier cargo admite pagos parciales.
- **R3.** Un recibo puede anularse, pero solo lo hace el Administrador.
- **R4.** Por ahora la numeración de recibos es propia del sistema y empieza en 1. La institución aún no confirma si usará otro esquema.
- **R6.** Una inscripción tardía genera sus cargos igual que cualquier matrícula.

La forma concreta de la anulación (motivo obligatorio, qué queda registrado, efecto sobre los cargos) es una propuesta de diseño de este documento, no una regla dictada por la institución.

## Reglas confirmadas por la institución

1. Cada estudiante tiene 10 mensualidades, de febrero a noviembre, según sus obligaciones académicas.
2. No hay fecha límite general para pagar una mensualidad y **no se cobra mora**.
3. El estudiante elige qué mensualidad paga: no es obligatorio pagar primero las más antiguas y puede pagar por adelantado.
4. Matrícula y libros normalmente se pagan completos; en casos excepcionales se permiten pagos en partes.
5. Los precios pueden cambiar cada año. Los estudiantes del mismo grado y carrera pagan las mismas tarifas.
6. Existen otros cobros: uniformes, certificaciones, constancias, reposiciones, materias retrasadas y otros. El cobro por materias retrasadas puede variar.
7. TES y TESA son el mismo concepto (Trabajo Educativo Social) y no deben duplicarse.

## Principios de diseño

1. **El dinero se guarda como decimal exacto** (`decimal(10,2)`, lempiras) y se calcula sin coma flotante.
2. **Nada financiero se elimina ni se sobrescribe.** Un cargo, un pago o un recibo quedan para siempre; las correcciones se hacen con registros nuevos.
3. **Un recibo emitido no se modifica.** Guarda una copia del nombre del estudiante, los conceptos y los montos tal como eran al emitirse, para que cambios posteriores en catálogos o tarifas no alteren recibos antiguos. La única operación posible sobre un recibo es anularlo: el recibo se conserva completo, marcado como anulado, con quién, cuándo y por qué. Su número no se reutiliza.
4. **El saldo se calcula, no se guarda:** lo pendiente de un cargo es su monto menos la suma de sus pagos en recibos no anulados.
5. Toda operación de cobro ocurre dentro de una transacción con bloqueo, para que dos cajas no cobren dos veces lo mismo. Lo ya pagado de un cargo se lee siempre con bloqueo.
   - Un doble clic o el reenvío de un formulario no registra dos veces el mismo cobro ni el mismo «otro cobro».
   - El recibo también guarda copia del nombre de quien cobró y de quien lo anuló.
   - Una matrícula con cargos vigentes no puede cambiar de año, grado ni carrera: primero se anulan sus cargos.
   - Los modelos rechazan por sí mismos la edición o el borrado de recibos, pagos y cargos; solo admiten la anulación.
6. Vistas HTML completas e independientes, permisos de Spatie, validación en el servidor y pruebas en `tesoreria_iher_test`.

## Modelo de datos propuesto

### 4A. Conceptos y tarifas

`charge_concepts` — catálogo de conceptos de cobro:

| Campo | Tipo | Observaciones |
|---|---|---|
| `id` | entero | |
| `name` | texto(100), único | Matrícula, Mensualidad, Libros, Uniforme, Constancia, TES… |
| `kind` | texto: `Matrícula`, `Mensualidad`, `Libros`, `Otro` | Define el comportamiento: solo `Mensualidad` se cobra por mes. Solo puede existir un concepto de cada tipo distinto de `Otro`. |
| `is_active` | booleano | Se desactiva, no se elimina. |

El tipo de un concepto no puede cambiarse después de crearlo.

`fees` — tarifa de un concepto para un año, grado y carrera:

| Campo | Tipo | Observaciones |
|---|---|---|
| `id` | entero | |
| `academic_year_id`, `grade_id` | referencias | Obligatorias. |
| `career_id` | referencia, opcional | Vacía en los grados sin carrera. |
| `charge_concept_id` | referencia | |
| `amount` | decimal(10,2), mayor que 0 | Para `Mensualidad` es el valor de **un** mes. |
| `is_active` | booleano | Una tarifa registrada por error se desactiva; no se elimina. |

Única por (año, grado, carrera, concepto), también cuando la carrera está vacía. De una tarifa solo pueden corregirse el monto y el estado; la combinación no cambia. Cambiar una tarifa no modifica los cargos ya generados.

### 4B. Cargos

`charges` — algo que un estudiante debe:

| Campo | Tipo | Observaciones |
|---|---|---|
| `id` | entero | |
| `student_id` | referencia | |
| `enrollment_id` | referencia, opcional | Presente en matrícula, mensualidades y libros. |
| `charge_concept_id` | referencia | |
| `month` | entero 2–11, opcional | Solo en mensualidades. |
| `description` | texto(255) | Por ejemplo «Mensualidad de marzo 2027». |
| `amount` | decimal(10,2), mayor que 0 | Copiado de la tarifa al generarse, o escrito a mano en «otros cobros». |
| `created_by` | referencia a `users` | Quién lo registró. |
| `voided_at`, `voided_by`, `void_reason` | fecha y hora, referencia a `users`, texto(255) | Vacíos salvo que el cargo esté anulado. |

Único por (matrícula, concepto, mes), también cuando el mes está vacío, para que no se generen dos veces la misma mensualidad, matrícula o libros.

**Anulación de cargos (propuesta de diseño).** Como ningún cargo se elimina ni se edita, un cargo registrado por error (por ejemplo, un «otro cobro» con el monto equivocado) se anula: se conserva con quién, cuándo y por qué, deja de contar en el saldo y no vuelve a generarse. Solo puede anularse un cargo sin pagos vigentes, y solo con el permiso `charges.void`.

**Qué se genera desde una matrícula.** Matrícula, libros y las 10 mensualidades. Se exige la tarifa activa de cada uno de esos tres tipos cuyo concepto exista y esté activo; si la institución no ha creado, por ejemplo, el concepto de libros, ese cargo no se exige ni se genera. No se generan cargos para una matrícula retirada.

### 4C. Recibos y pagos

`receipts` — un recibo emitido:

| Campo | Tipo | Observaciones |
|---|---|---|
| `id` | entero | |
| `number` | entero, único | Numeración correlativa sin saltos (R4). |
| `student_id` | referencia | |
| `student_name`, `student_dni` | texto | Copia al momento de emitir. |
| `issued_at` | fecha y hora | Hora de Honduras. |
| `total` | decimal(10,2) | Suma de sus líneas. |
| `payment_method` | texto | R5. |
| `payment_reference` | texto(100), opcional | Número de comprobante del banco, si aplica. |
| `received_by` | referencia a `users` | Quién cobró. |
| `status` | texto: `Emitido` o `Anulado` | |
| `voided_at`, `voided_by`, `void_reason` | fecha y hora, referencia a `users`, texto(255) | Obligatorios si el estado es `Anulado`; vacíos si es `Emitido`. |

`payments` — cada línea de un recibo, aplicada a un cargo:

| Campo | Tipo | Observaciones |
|---|---|---|
| `id` | entero | |
| `receipt_id`, `charge_id` | referencias | |
| `description` | texto(255) | Copia de la descripción del cargo. |
| `amount` | decimal(10,2), mayor que 0 | No puede superar lo pendiente del cargo. |

Todas las referencias usan «restringir al borrar».

## Roles y permisos propuestos

> Desde el 13 de diciembre de 2026 los tres roles tienen todos los permisos (spec 02); la tabla refleja la decisión original.

| Permiso | Para qué | Administrador | Directora | Cajero |
|---|---|---|---|---|
| `fees.manage` | Conceptos y tarifas | sí | pendiente (R11) | no |
| `charges.view` | Ver estado de cuenta | sí | pendiente (R11) | pendiente (R11) |
| `charges.create` | Generar cargos y registrar otros cobros | sí | pendiente (R11) | pendiente (R11) |
| `charges.void` | Anular un cargo sin pagos | sí | no | no |
| `payments.create` | Cobrar y emitir recibos | sí | pendiente (R11) | pendiente (R11) |
| `receipts.view` | Consultar y reimprimir recibos | sí | pendiente (R11) | pendiente (R11) |
| `receipts.void` | Anular un recibo | sí | no | no |

## Criterios de aceptación

### 4A. Conceptos y tarifas

1. Con `fees.manage` se pueden crear, editar, desactivar y reactivar conceptos de cobro; no se eliminan.
2. Se puede registrar la tarifa de un concepto para un año, grado y carrera; no se admite una segunda tarifa para la misma combinación ni montos de cero o negativos.
3. Editar una tarifa no cambia cargos ya generados.

### 4B. Cargos y estado de cuenta

4. Desde una matrícula se pueden generar sus cargos: matrícula, libros y las 10 mensualidades, con los montos de las tarifas de su año, grado y carrera. Si falta alguna tarifa, se informa cuál y no se genera nada a medias.
5. Generar cargos dos veces para la misma matrícula no los duplica.
6. Se puede registrar un «otro cobro» a un estudiante con concepto, descripción y monto escrito a mano.
7. La ficha del estudiante muestra su estado de cuenta: cada cargo con su monto, lo pagado y lo pendiente, y el total pendiente.
8. No se calcula mora ni se marca ningún cargo como «vencido».

### 4C. Cobro y recibos

9. Con `payments.create` se seleccionan uno o varios cargos pendientes de un estudiante, en cualquier orden, y se indica cuánto se paga de cada uno.
10. Cualquier cargo, incluidas las mensualidades, admite pago en partes. El formulario propone pagar lo pendiente completo y permite escribir un monto menor.
11. Ningún pago puede superar lo pendiente del cargo ni ser de cero. Si dos cajas cobran el mismo cargo a la vez, la segunda recibe un error y no se cobra de más.
12. Al confirmar se emite un recibo con número correlativo desde 1, sin saltos, fecha y hora, estudiante, líneas, total, forma de pago y quién cobró.
13. El recibo se muestra en una página imprimible y puede volver a consultarse; su contenido nunca cambia.
14. Con `receipts.void` (solo Administrador) se puede anular un recibo emitido, indicando un motivo obligatorio. El recibo se conserva y se muestra como «ANULADO» con quién lo anuló, cuándo y por qué; sus pagos dejan de contar y los cargos vuelven a quedar pendientes. Un recibo anulado no puede anularse de nuevo ni reactivarse, y su número no se reutiliza.
15. No existe ninguna forma de editar ni eliminar un recibo, un pago o un cargo desde la aplicación.

## Tareas

Cada parte sigue TDD, con implementación por etapas, revisión de código y aprobación antes de pasar a la siguiente.

1. 4A: permisos, tablas, modelos, pantallas de conceptos y tarifas.
2. 4B: tabla de cargos, generación desde la matrícula, otros cobros y estado de cuenta.
3. 4C: cobro con bloqueo, numeración de recibos, vista imprimible.
4. Revisión de código de toda la fase, suite completa y Pint.
5. Respaldo y `php artisan migrate` en `tesoreria_iher` solo con autorización.

## Supuestos provisionales

| Pregunta | Supuesto si no hay respuesta |
|---|---|
| R1 | Los conceptos y las tarifas empiezan vacíos; la institución los registra. No se inventa ningún monto. |
| R5 | La única forma de pago es Efectivo (decisión del responsable del proyecto, 16 de noviembre de 2026), con un campo opcional de referencia. La restricción CHECK de la tabla `receipts` aún admite los valores antiguos (Depósito bancario y Transferencia) y no se modifica. |
| R7 | Retirar una matrícula no borra ni modifica sus cargos: siguen pendientes hasta que se decida la regla. |
| R8 | No se registran deudas de años anteriores al uso del sistema. |
| R9 | TES es un concepto de tipo `Otro`, con monto escrito a mano en cada cobro. |
| R10 | No hay descuentos ni becas. |
| R11 | Solo el Administrador recibe los permisos nuevos. |

## Decisiones pendientes

Preguntas para la directora del IHER:

- **R1. Conceptos y tarifas.** ¿Cuál es la lista completa de conceptos que se cobran y sus montos actuales por grado y carrera?
- **R3. Anulación (detalle).** Ya se decidió que solo el Administrador anula. Falta confirmar qué debe quedar registrado y si se necesita una autorización adicional.
- **R4. Recibos.** Por ahora la numeración es propia y empieza en 1. Falta confirmar si se usará un talonario preimpreso, qué datos debe llevar el recibo, cuántas copias se entregan y si tiene requisitos fiscales.
- **R5. Formas de pago.** El responsable del proyecto decidió el 16 de noviembre de 2026 que solo se cobra en efectivo. Falta confirmar con la directora si se anota algún número de comprobante en la referencia opcional.
- **R7. Retiros.** Cuando un estudiante se retira, ¿qué pasa con sus mensualidades pendientes?
- **R8. Deudas históricas.** ¿Deben registrarse en el sistema deudas de años anteriores? ¿Con qué criterio?
- **R9. TES.** ¿Cuánto se cobra por TES, a quiénes y en qué momento?
- **R10. Descuentos y becas.** ¿Existen becas, descuentos o exoneraciones? ¿Cómo se autorizan?
- **R11. Roles.** ¿Quién define las tarifas, quién cobra y quién puede consultar los recibos?
