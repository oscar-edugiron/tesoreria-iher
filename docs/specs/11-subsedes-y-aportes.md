# Subsedes y aportes

> **Estado: DISEÑO APROBADO.** Pedido por la directora del IHER en la visita del 8 de diciembre de 2026; diseño aprobado por el responsable del proyecto el mismo día. Las preguntas S1–S4 siguen pendientes y se implementan con los supuestos indicados.

## Objetivo

Registrar el dinero que traen a la sede de Choluteca los tesoreros de las subsedes del departamento (por ejemplo, El Triunfo): matrícula y libros de sus estudiantes, y aportes de mensualidad que dependen de la cantidad de estudiantes y no de las tarifas de la sede.

## Alcance

- Catálogo de subsedes.
- Registro de entregas con comprobante imprimible y numeración propia.
- Anulación de entregas.
- Inclusión en los reportes de ingresos y en el panel, en una línea aparte.
- Reporte por subsede.

Quedan fuera:

- Registrar a los estudiantes de las subsedes uno por uno (supuesto S1).
- Tarifas o cargos para subsedes: los montos se escriben en cada entrega.

## Modelo de datos

### `subsedes`

| Campo | Tipo | Regla |
|---|---|---|
| `name` | texto (100), único | Por ejemplo, «El Triunfo» |
| `municipality` | texto (100), opcional | |
| `treasurer_name` | texto (150), opcional | Tesorero o encargado habitual |
| `phone` | texto (20), opcional | |
| `is_active` | booleano | Se desactiva, no se borra |

### `subsede_contributions` (entregas)

| Campo | Tipo | Regla |
|---|---|---|
| `number` | entero, único | Correlativo propio, se muestra «SUB-000001» |
| `subsede_id` | FK | Subsede activa al registrar |
| `subsede_name` | texto | Copia del nombre al registrar |
| `academic_year_id` | FK | Año al que corresponde el aporte |
| `concept` | texto | `Matrícula`, `Libros` o `Aporte de mensualidad` (enum) |
| `months` | texto | Meses cubiertos (febrero a noviembre, números 2–11 separados por coma). Obligatorio solo para «Aporte de mensualidad»; vacío en los demás |
| `students_count` | entero > 0 | Cantidad de estudiantes que cubre |
| `amount` | decimal(10,2) > 0 | Monto total entregado |
| `delivered_by` | texto (150) | Quién entrega el dinero |
| `received_at` | fecha y hora | Momento del registro |
| `received_by`, `received_by_name` | FK y copia | Quién recibe |
| `notes` | texto (255), opcional | |
| `status` | `Emitido` o `Anulado` | |
| `voided_at`, `voided_by`, `voided_by_name`, `void_reason` | | Anulación, como en los recibos |
| `submission_token` | UUID único | Evita registrar dos veces la misma entrega |

Correlativo: una fila propia en una tabla de contadores (`subsede_contribution_counters`, fila única id = 1), bloqueada al registrar, igual que el contador de recibos.

Restricciones CHECK: monto y cantidad positivos; concepto válido; estado válido; datos de anulación completos solo si está anulada.

Las entregas no se editan ni se eliminan: se anulan con motivo (guardas en el modelo, como en `Receipt`).

## Pantallas

- **Subsedes** (en Organización académica o en el menú, según permisos): listado, crear, editar, activar y desactivar.
- **Aportes de subsedes:** listado de entregas con filtros por subsede, año, concepto, estado y fechas, con totales; botón «Registrar entrega».
- **Registrar entrega:** subsede, año académico, concepto, meses (casillas febrero a noviembre, solo para aporte de mensualidad), cantidad de estudiantes, monto, quién entrega, observaciones.
- **Comprobante:** imprimible, con encabezado del IHER, número SUB, datos de la entrega y firmas de quien entrega y quien recibe.
- **Anular entrega:** motivo obligatorio.

## Reportes y panel

- Las entregas **Emitidas** suman en «Ingresos diarios», «Ingresos por período» y «Ingresos por concepto», en una sección o línea aparte «Aportes de subsedes», y en el total general. Las anuladas no suman y se listan aparte en el reporte diario.
- El panel suma las entregas en «Cobrado hoy» y «Cobrado este mes», y el gráfico de ingresos por mes las incluye. El saldo pendiente no cambia (las subsedes no tienen cargos).
- Reporte nuevo **«Aportes por subsede»**: por año académico, una fila por subsede con totales por concepto y los meses cubiertos por los aportes de mensualidad; versión imprimible.

## Permisos

| Permiso | Uso |
|---|---|
| `subsedes.manage` | Catálogo de subsedes |
| `subsede-contributions.view` | Ver entregas, comprobantes y el reporte por subsede |
| `subsede-contributions.create` | Registrar entregas |
| `subsede-contributions.void` | Anular entregas |

Solo el Administrador los recibe por ahora.

## Supuestos provisionales

| N.º | Supuesto |
|---|---|
| S1 | Se registra una entrega por subsede y concepto, no estudiante por estudiante. |
| S2 | El comprobante de subsede tiene numeración propia, separada de los recibos de estudiantes. |
| S3 | La forma de pago es efectivo. |
| S4 | Una entrega cubre un solo concepto; si traen matrícula y aporte, se registran dos entregas. |

## Subsedes institucionales precargadas (13 de diciembre de 2026)

La encargada de tesorería entregó la lista de subsedes oficiales. Para no crearlas a mano, `Database\Seeders\SubsedesSeeder` las registra y `DatabaseSeeder` lo llama, de modo que `php artisan db:seed` (o `php artisan db:seed --class=SubsedesSeeder` solo para ellas) las carga en una instalación nueva junto con los roles y permisos. No usa datos de prueba.

Subsedes (17 nombres únicos, escritos como los entregó la institución): Aguacate de Linaca, Agua Fría, San Ramón, El Triunfo, Las Lajas, El Peñon, Matapalos, Concepción de María, Altamira, San Juan, San Benito Viejo, Orocuina, Cuatro Esquinas, Trapiche, La Joya, El Cedrito, El Tejar.

Reglas:

- Solo se guarda el nombre y quedan activas. Municipio, tesorero y teléfono quedan vacíos: la lista no los trae y no se inventan.
- Idempotente: si ya existe una subsede con ese nombre (la comparación sigue el cotejamiento de MySQL, sin distinguir mayúsculas ni acentos), no se crea otra ni se modifica la existente, aunque esté desactivada o tenga otros datos.
- Nunca elimina ni desactiva subsedes que no estén en la lista, ni toca entregas, estudiantes, matrículas, cargos, pagos, recibos ni tarifas.
- Las subsedes no se relacionan con estudiantes ni matrículas (supuesto S1). Aparecen donde ya se eligen: el formulario de entregas (solo activas), el filtro del listado de entregas y el reporte de aportes por subsede, siempre leídas de la base.

Pendientes de confirmar con tesorería:

- **S5.** «Cuatro Esquinas» aparece dos veces en la lista. Se registra una sola hasta saber si son dos subsedes distintas y cómo distinguirlas.
- **S6.** «El Peñon» se escribe tal como vino; confirmar si es «El Peñón».

## Criterios de aceptación

1. Se registra una entrega con todos sus datos y recibe el siguiente número SUB.
2. Un doble envío no crea dos entregas.
3. «Aporte de mensualidad» exige al menos un mes entre febrero y noviembre; los otros conceptos no admiten meses.
4. Una subsede inactiva no aparece para registrar.
5. Anular exige motivo y permiso; la entrega anulada no suma en ningún ingreso.
6. Las entregas emitidas suman en los reportes de ingresos y en el panel, en línea aparte, y el total general cuadra.
7. El reporte por subsede muestra totales correctos y meses cubiertos.
8. Sin permiso, 403 en cada ruta.
9. No cambia ningún cargo, pago o recibo de estudiantes.

## Decisiones de implementación

- Los permisos y las rutas siguen la tabla de permisos; la página de inicio `/subsedes` admite `subsedes.manage` o `subsede-contributions.view` y sus tarjetas se muestran según el permiso.
- `months` es `NULL` salvo en «Aporte de mensualidad», donde se guarda ordenado y sin repetir (por ejemplo «2,5»); una CHECK lo valida. Los meses repetidos que lleguen del formulario se normalizan, no se rechazan.
- El estado reutiliza el enum `ReceiptStatus` (`Emitido` / `Anulado`). La anulación reutiliza `VoidReceiptRequest` (motivo obligatorio, máximo 255).
- El listado de entregas pagina de 50 en 50 y sus totales (cantidad y monto emitido y anulado) cubren todo lo filtrado; no tiene versión imprimible.
- En «Ingresos diarios» el filtro de cajero (o la restricción al propio usuario) también se aplica a las entregas por `received_by`. Las entregas anuladas del día son las registradas ese día y anuladas después; no hay lista de «anuladas de días anteriores» para subsedes.
- En los reportes, `total` es el total general (recibos más entregas); `receiptsTotal` y `subsedeTotal` los separan. En «Ingresos por período» el desglose agrega una línea «Aportes de subsedes» y en «Ingresos por concepto» una fila «Subsedes · Matrícula», «Subsedes · Libros» y «Subsedes · Aporte de mensualidad» (solo las que tienen dinero). El conteo «Pagos» del reporte por concepto incluye las entregas.
- «Aportes por subsede»: lista las subsedes con al menos una entrega emitida en el año (no las que no tienen entregas), con el nombre copiado en la entrega más reciente, y los meses cubiertos son la unión de los meses de todos sus aportes de mensualidad. Sin año en la URL usa el año por defecto de los reportes.
- La impresión de ese reporte exige además `reports.export`. El menú «Reportes» no se amplía: quien solo tenga `subsede-contributions.view` entra al reporte desde el módulo Subsedes o por su dirección.
- **Cuadre del reporte diario.** `byCashier` suma también las entregas emitidas del día por `received_by`, con el nombre copiado en la entrega, y `byMethod` las suma como «Efectivo» (supuesto S3); así los subtotales por cajero y por forma de pago suman el total general (recibos más entregas). Las columnas de conteo se titulan «Recibos y entregas» y los subtotales se muestran aunque el día solo tenga entregas. Los enlaces a la entrega en ese reporte solo aparecen con `subsede-contributions.view`; sin él se muestra el número sin enlace. El filtro de cajero de `FinancialReports::cashiers()` incluye a quien solo ha recibido entregas.
- La concurrencia se cubre con el bloqueo `FOR UPDATE` de la fila del contador (verificado en prueba) y la restricción única del token; no hay prueba con dos conexiones reales como la de los cobros.
