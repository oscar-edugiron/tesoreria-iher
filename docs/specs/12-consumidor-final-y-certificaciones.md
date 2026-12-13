# Consumidor final y certificaciones de exestudiantes

> **Estado: DISEÑO APROBADO.** Pedido por la encargada de tesorería; especificación aprobada por el responsable del proyecto el 13 de diciembre de 2026. Las preguntas F1–F4 siguen pendientes y se implementan con los supuestos indicados. El 13 de diciembre de 2026 el usuario pidió tres ajustes, marcados en el texto como «Ajuste 1», «Ajuste 2» y «Ajuste 3»: separar productos de certificaciones, una sola fila en la venta con «Agregar otro producto» y entregar de una vez al registrar.

## Objetivo

Cobrar dos tipos de ingreso que no corresponden a una matrícula actual, con el mismo recibo, numeración, anulación y reportes que los cobros a estudiantes:

- **Consumidor final:** venta de uniformes u otros productos a personas que no son estudiantes, sin crearles un registro de estudiante.
- **Certificaciones:** documentos que piden exestudiantes, incluso de 2003, que no están en el sistema, sin matrículas ni deudas retroactivas.

## Alcance

Queda dentro:

- Precio de venta al público en los conceptos de cobro de tipo `Otro`.
- Venta a consumidor final con una o varias líneas y recibo.
- Solicitudes de documentos con su cobro, sus datos declarados y su estado de verificación.

Queda fuera:

- Factura fiscal (pregunta F1).
- Emitir el documento académico. El sistema solo registra la solicitud, el cobro y el estado.
- Inventario de uniformes.
- Matrículas, historiales académicos o mensualidades de años anteriores.

## Principios

1. **Un solo sistema financiero.** Todo ingreso es un recibo de `receipts`, con la numeración de `receipt_counters`, cuyas líneas (`payments`) abonan a cargos (`charges`).
2. **Ningún estudiante ni matrícula ficticios.** El consumidor final no tiene registro de persona. El exestudiante es una persona real del registro `students`, sin matrículas, salvo que existan de verdad.
3. **Pagar no es verificar.** El cobro de una certificación no confirma los estudios declarados.
4. **Se anula, no se borra.** Las solicitudes, los cargos y los recibos guardan quién y cuándo, y se anulan con motivo.
5. **Precios configurados.** El precio sale del concepto, nunca del formulario. El sistema no trae precios ni conceptos precargados: los registra la institución (F2).

## Modelo de datos (migraciones aditivas)

### `charge_concepts`

| Columna nueva | Tipo | Regla |
|---|---|---|
| `public_price` | decimal(10,2), nulo | Precio de venta al público. Solo en conceptos de tipo `Otro`; mayor que cero (CHECK). |
| `public_use` | varchar(30), nulo | **Ajuste 1.** Dónde se cobra el concepto: `Venta al público` o `Certificaciones` (enum `ChargeConceptPublicUse`). CHECK: `public_price` y `public_use` son ambos nulos o ambos con valor, y el uso es uno de los dos valores. |

Un concepto se puede **vender** cuando es de tipo `Otro`, está activo, tiene `public_price` y su uso es `Venta al público`. Se puede **cobrar como documento** cuando cumple lo mismo con uso `Certificaciones`. Un producto no sale en certificaciones y una certificación no sale en ventas; el servidor lo rechaza aunque se manipule el formulario.

La migración del ajuste rellena los conceptos que ya tenían precio: si el nombre contiene «certific» o «constancia» pasan a `Certificaciones`; el resto, a `Venta al público`. «Conceptos de cobro» tiene el campo «Se cobra en» junto al precio: obligatorio si hay precio, prohibido si no lo hay, y al quitar el precio se quita también el uso. El índice muestra el uso junto al precio.

### `charges`

- `student_id` pasa a admitir nulo. CHECK: si `student_id` es nulo, `enrollment_id` también lo es.
- Columnas nuevas, ambas nulas o ambas con valor:
  - `quantity`: entero de 1 a 999;
  - `unit_price`: decimal(10,2), mayor que cero.
- CHECK: cuando hay cantidad, `amount = quantity × unit_price`.
- Los cargos existentes no cambian: su `student_id` sigue lleno y las columnas nuevas quedan nulas.

### `receipts`

- `student_id` pasa a admitir nulo. Nulo significa venta a consumidor final.
- `student_name` sigue guardando el nombre impreso: «Consumidor final», o el nombre del comprador si lo da.
- Columna nueva `payer_name` (varchar 255, nula): quién pagó, cuando no es la persona del recibo.
- Los recibos existentes no cambian.

### `document_requests` (tabla nueva)

| Columna | Tipo | Regla |
|---|---|---|
| `id` | bigint | |
| `student_id` | FK `students`, obligatoria | Beneficiario del documento |
| `charge_concept_id` | FK `charge_concepts` | Tipo de documento |
| `charge_id` | FK `charges`, única | Cargo del cobro |
| `receipt_id` | FK `receipts` | Recibo del cobro |
| `declared_year` | smallint, nulo | Año que la persona dice haber estudiado (1950 al año actual) |
| `declared_grade` | varchar 100, nulo | Grado declarado, texto libre |
| `declared_career` | varchar 150, nulo | Carrera declarada, texto libre |
| `notes` | varchar 500, nulo | Observaciones |
| `payer_name` | varchar 255, nulo | Pagador, si es otra persona |
| `payer_dni` | varchar 13, nulo | DNI del pagador, opcional |
| `status` | varchar 30 | `Pendiente de verificación`, `Verificada`, `Rechazada`, `Entregada` |
| `verified_enrollment_id` | FK `enrollments`, nula | Matrícula real del mismo estudiante que respalda la verificación |
| `created_by` | FK `users` | Quién registró la solicitud |
| `verified_at`, `verified_by` | nulos | Al verificar o rechazar |
| `rejection_reason` | varchar 255, nulo | Obligatorio al rechazar |
| `delivered_at`, `delivered_by` | nulos | Al entregar |
| `timestamps` | | |

El grado y la carrera declarados son texto libre y no claves del catálogo: describen lo que dice la persona, no un dato académico verificado.

## Flujos

### Venta a consumidor final

Pantalla «Venta a consumidor final», con permiso `sales.create`:

1. Hasta 10 líneas, cada una con concepto vendible y cantidad. El precio unitario se muestra a partir del concepto. **Ajuste 2:** la pantalla muestra una sola fila y el botón «Agregar otro producto» (`POST /ventas/agregar-linea`, permiso `sales.create`) recarga el formulario con una fila más, sin JavaScript, conservando lo elegido y el token del formulario. No registra ni valida nada; el botón desaparece al llegar a 10 filas. Las filas vacías se ignoran al registrar.
2. Nombre del comprador, opcional. Sin él, el recibo dice «Consumidor final».
3. Forma de pago (hoy solo Efectivo) y referencia opcional.
4. Al guardar, en una transacción y con el `submission_token` del formulario:
   - se toma el precio vigente del concepto bajo bloqueo;
   - se crea un cargo sin estudiante ni matrícula por línea, con descripción «Concepto × cantidad»;
   - se toma el correlativo y se emite el recibo con un pago por cargo.
5. Un doble envío devuelve el recibo ya emitido. Un concepto inactivo o sin precio rechaza todo el envío.
6. Se redirige al recibo, en el formato actual.

### Solicitud de certificación

Pantalla «Certificaciones», con `document-requests.view` para el listado y `document-requests.create` para registrar:

1. **Buscar** por DNI o nombre en `students`. Salen estudiantes actuales, anteriores o solicitantes previos, con sus matrículas reales si las tienen.
2. **Elegir** uno de los encontrados o **crear la persona** con nombres, apellidos, DNI opcional (único, como hoy) y teléfono opcional. Si ya hay otra persona con los mismos nombres y apellidos, se muestran y hay que marcar «Es una persona diferente» para crearla.
3. **Datos de la solicitud:**
   - tipo de documento: concepto con `public_price` y uso `Certificaciones`;
   - año, grado y carrera declarados, y observaciones;
   - pagador, si es otro;
   - forma de pago;
   - **Ajuste 3:** casilla opcional «Ya verifiqué los antecedentes; entregar ahora», visible solo con `document-requests.verify`.
4. **Un solo envío,** en una transacción con `submission_token`, crea:
   - la persona, si es nueva;
   - el cargo sin matrícula a nombre de la persona, al precio del concepto;
   - el recibo con su pago;
   - la solicitud en estado `Pendiente de verificación`.

   El recibo lleva el nombre y DNI de la persona y, si lo hay, «Pagado por: …».

   **Ajuste 3:** si la casilla va marcada, en la misma transacción y después del cobro la solicitud queda Verificada y luego Entregada, con `verified_by`/`delivered_by` del usuario actual y estado final `Entregada`. Usa las mismas reglas de verificar y entregar (el cargo ya está pagado). Si llega marcada y el usuario no tiene `document-requests.verify`, se rechaza con error de validación y no se registra nada. El doble envío con el mismo token devuelve la solicitud ya registrada. El mensaje de éxito es «Solicitud registrada, verificada y entregada. Recibo n.º X.». Sin la casilla, la solicitud queda Pendiente de verificación.
5. **Listado** de solicitudes con búsqueda y filtro por estado. La ficha muestra datos declarados, recibo y estado.
6. **Cambios de estado,** con `document-requests.verify`:
   - **Verificar:** solo desde Pendiente. Puede enlazar una matrícula real del mismo estudiante.
   - **Rechazar:** solo desde Pendiente, con motivo.
   - **Entregar:** solo desde Verificada y con el cobro al día: si el cargo de la solicitud tiene saldo pendiente (por ejemplo, el recibo se anuló), se rechaza con «No se puede entregar: el cobro del documento está pendiente.». El saldo se lee con bloqueo dentro de la transacción. Si la persona paga el cargo después desde su cobro de estudiante, ya se puede entregar. Verificar y rechazar no exigen el pago.

   Ningún cambio de estado toca cargos, pagos ni recibos.
7. La ficha del estudiante muestra sus solicitudes.

## Anulación

- **Recibo de consumidor final:** al anularlo se anulan en la misma transacción sus cargos, con el mismo motivo y autor. Así no quedan deudas sin dueño.
- **Recibo de certificación:** se anula como cualquier recibo y el cargo vuelve a quedar pendiente a nombre de la persona. Se puede anular el cargo con el flujo actual. Mientras el cargo siga pendiente no se puede entregar el documento (la ficha oculta «Marcar como entregada» y muestra el motivo) y la ficha muestra lo pagado y lo pendiente del cargo, no solo el estado del recibo original. En el panel, ese cargo cuenta como saldo pendiente de la persona (tiene estudiante); las ventas a consumidor final anuladas no, porque sus cargos quedan anulados. Si la solicitud seguía Pendiente, se puede rechazar con motivo (F3).

## Reportes y panel

- **Suman sin cambios** porque leen recibos emitidos: el ingreso diario, los ingresos por período y por concepto, el listado de recibos y su impresión, y «Cobrado hoy» y «Cobrado este mes».
- **El listado de recibos** muestra «Consumidor final» o el nombre guardado, y en esos recibos no ofrece «Estado de cuenta».
- **Los informes por estudiante** (saldos pendientes, matriz por grado y estado de cuenta) excluyen los cargos sin estudiante. Las certificaciones aparecen en el estado de cuenta de la persona como cargo sin matrícula, igual que los «otros cobros».
- **El cierre de caja** (spec 08, aún sin implementar) sumará los recibos emitidos del día, ventas y certificaciones incluidas.

## Permisos

| Permiso | Uso |
|---|---|
| `sales.create` | Registrar ventas a consumidor final |
| `document-requests.view` | Ver solicitudes de documentos |
| `document-requests.create` | Registrar solicitudes con su cobro y crear la persona si no existe |
| `document-requests.verify` | Verificar, rechazar y entregar, y marcar «entregar ahora» al registrar |

Configurar `public_price` exige el permiso actual de conceptos de cobro, y anular, `receipts.void`. Por ahora solo los recibe el Administrador.

## Supuestos provisionales y preguntas

| Clave | Pregunta | Supuesto mientras no haya respuesta |
|---|---|---|
| F1 | ¿Las ventas al público requieren factura fiscal autorizada por el SAR (con CAI) o basta el recibo institucional? | Se emite el recibo institucional actual. |
| F2 | ¿Cuáles son los conceptos y precios de uniformes y documentos? | Los registra la institución en «Conceptos de cobro»; el sistema no trae ninguno. |
| F3 | ¿Se reembolsa una certificación rechazada? | Solo anulando el recibo, como hoy. |
| F4 | ¿Un estudiante actual que compra un uniforme usa «otros cobros» a su nombre? | Sí. Consumidor final es solo para externos. |

## Criterios de aceptación

1. Una venta de 2 camisas a L 250.00 emite un recibo con «Consumidor final», total L 500.00, un cargo con cantidad 2 y precio 250.00, sin crear estudiante ni matrícula.
2. El precio enviado en el formulario se ignora; un concepto sin precio, inactivo o que no sea de tipo `Otro` no se puede vender.
3. El doble envío de una venta o solicitud no crea dos recibos.
4. Una certificación para una persona sin registro crea la persona, el cargo sin matrícula, el recibo y la solicitud Pendiente.
5. Buscar por DNI encuentra a un estudiante existente y la solicitud usa su registro; un DNI repetido nunca crea otra persona.
6. Con los mismos nombres y apellidos, crear otra persona exige confirmar que es diferente.
7. Una solicitud solo se entrega si está Verificada; verificar, rechazar y entregar no cambian el dinero.
8. Solo se enlaza como respaldo una matrícula del mismo estudiante.
9. Anular una venta anula sus cargos; anular el recibo de una certificación deja su cargo pendiente.
10. Los reportes diario, de período y de concepto, y el panel, incluyen ventas y certificaciones; los saldos pendientes y la matriz por grado no muestran cargos sin estudiante.
11. Sin el permiso correspondiente, cada acción responde 403. Desde el 13 dic 2026 los tres roles tienen todos los permisos (spec 02).
12. Una certificación no aparece ni se puede vender en ventas; un producto no aparece ni se acepta en certificaciones (ajuste 1).
13. El formulario de conceptos exige «Se cobra en» con precio y lo rechaza sin precio (ajuste 1).
14. La venta muestra una fila; «Agregar otro producto» agrega una conservando lo elegido, hasta 10, sin registrar nada y solo con `sales.create` (ajuste 2).
15. Con la casilla «entregar ahora» y `document-requests.verify`, la solicitud queda Entregada con el usuario como verificador y entregador; sin el permiso se rechaza y no se crea nada; sin casilla queda Pendiente; el doble envío no duplica (ajuste 3).
16. Los cobros a estudiantes y todas las pruebas existentes siguen igual.
