# Reportes financieros (Fase 6A)

> **Estado: DISEÑO APROBADO.** El responsable del proyecto aprobó el plan el 17 de noviembre de 2026 con las opciones recomendadas: PDF desde el navegador, «otros cobros» visibles en los reportes por grado, columnas Matrícula / Feb–Nov / Libros / Otros y permisos nuevos solo para el Administrador. El documento original del requerimiento RF-12 no está en el repositorio; el reporte 4 se ajustará si la matriz manual del IHER tiene otras columnas.

## Objetivo y alcance

Que la institución consulte e imprima sus ingresos, sus saldos pendientes y el historial de recibos, con cifras que cuadren con los estados de cuenta y con el panel.

Quedan fuera:

- Cierres de caja (Fase 6B, especificación 08).
- Exportación a Excel y generación de archivos PDF en el servidor.
- Cambios en el registro de cobros, recibos, cargos o tarifas.

## Principios financieros

1. **Ingreso = dinero recibido.** Se suman las líneas `payments.amount` de los recibos con estado `Emitido`. Nunca se suman montos de cargos como ingreso.
2. **Sin doble conteo.** Cada línea de pago abona a un solo cargo y cada cargo tiene un solo concepto. La suma por concepto de un período siempre es igual a la suma de `receipts.total` de los recibos emitidos del período.
3. **Recibos anulados:** no suman en ningún ingreso ni en lo pagado, pero siguen apareciendo, marcados, en las listas de recibos.
4. **Pendiente** = monto del cargo vigente − lo pagado en recibos emitidos (`Charge::scopeWithPaidAmount` y `pendingTotal()`), la misma lógica del estado de cuenta. Los cargos anulados no cuentan.
5. **Importes históricos:** se usan los montos guardados en cada cargo y en cada pago; cambiar una tarifa no altera ningún reporte.
6. **Dos tipos de filtro que no se mezclan:**
   - Reportes de ingresos (1, 2, 3 y 6): por fecha de emisión del recibo (`receipts.issued_at`), en la zona horaria de la aplicación (America/Tegucigalpa).
   - Reportes de saldos (4 y 5): por año académico de la matrícula del cargo.
7. **Sin mora:** no se usa la palabra «mora», «vencido» ni se calculan intereses.
8. **Montos** como cadenas decimales con bcmath y mostrados con `App\Support\Money::format`. Nada de flotantes para dinero.
9. Los nombres de concepto que se muestran son los actuales; si un concepto se renombra, su dinero sigue agrupado en el mismo concepto.

## Permisos

| Permiso | Uso |
|---|---|
| `reports.view` | Entrar al módulo y ver los reportes 4 y 5 |
| `reports.income` | Ver los reportes 1, 2 y 3 |
| `reports.export` | Abrir las versiones imprimibles de los reportes |
| `reports.filter-cashier` | Filtrar por cualquier cajero en el reporte 1 y en el 6. Sin él, el filtro no aparece y el reporte 1 muestra solo lo cobrado por el propio usuario. |
| `receipts.view` (existente) | Reporte 6, que es el listado de recibos ampliado |

Los cuatro permisos nuevos se agregan al seeder y solo el Administrador los recibe. La anulación de recibos y cargos sigue siendo exclusiva del Administrador.

Excepción: la ruta `reports.index` no lleva `can:` porque admite tres permisos distintos; el controlador autoriza con `canAny` (`reports.view`, `reports.income` o `receipts.view`).

## Reportes

### 1. Ingresos diarios

- **Filtros:** fecha (por defecto hoy; no puede ser futura) y cajero (si tiene `reports.filter-cashier`).
- **Muestra:** fecha, total cobrado, cantidad de recibos válidos, tabla de recibos emitidos (número, hora, estudiante, conceptos pagados, forma de pago, cajero, total), subtotal por cajero y por forma de pago, y aparte la lista de recibos anulados de ese día (con motivo y quién anuló), que no suma.
- Un recibo emitido un día y anulado después deja de sumar en su día de emisión.
- Decisión: además de la lista de recibos emitidos ese día que fueron anulados, hay una segunda lista, «Recibos de días anteriores anulados en esta fecha» (emitidos antes del día y anulados en él, con fecha de emisión, anulado por y motivo); tampoco suma y respeta el filtro de cajero (por quien recibió el cobro).

### 2. Ingresos por período

- **Filtros:** fecha inicial y final, obligatorias, con final ≥ inicial y un máximo de 366 días. Por defecto, el mes actual.
- **Muestra:** total recaudado, cantidad de recibos y cantidad de líneas de pago, desglose por concepto, resumen por día (o por mes si el período supera 62 días) y un gráfico SVG generado en el servidor, como el del panel.

### 3. Ingresos por concepto

- **Filtros:** fecha inicial y final, con las mismas reglas que el reporte 2.
- **Muestra:** una fila por concepto que haya recibido dinero en el período, con los conceptos sacados de la base de datos y agrupados por tipo (Matrícula, Mensualidad, Libros, Otro). Para cada uno: monto, cantidad de pagos y porcentaje del total. Las mensualidades llevan además el detalle por mes. Al pie va el total, que debe ser igual al del reporte 2.

### 4. General por grado y sección (RF-12)

- **Filtros:** año académico y grado, obligatorios; sección, carrera y jornada, opcionales.
- **Filas:** cada matrícula del año que cumple los filtros, ordenadas por apellidos y nombres. Las retiradas también aparecen, marcadas «Retirado».
- **Columnas:**
  - estudiante y DNI;
  - Matrícula;
  - una por mes de febrero a noviembre;
  - Libros;
  - Otros;
  - total pagado y total pendiente.
- **Celdas:**
  - En Matrícula, los meses y Libros se usan los cargos vigentes de esa matrícula. Cada celda muestra lo pagado y un estado: «Pagado», «Parcial», «Pendiente» o «—» si no hay cargo.
  - En «Otros» va la suma de los cargos de tipo Otro del estudiante. Incluye los que están ligados a esa matrícula y los que no tienen matrícula, que se muestran solo en el año académico más reciente del estudiante, para no repetirlos en varios años.
- **Pie:** totales por columna y totales generales.
- Pensado para imprimirse en horizontal.

### 5. Estudiantes con saldo pendiente

- **Filtros:** año académico y grado (obligatorio el año); sección y carrera, opcionales.
- **Muestra:** solo estudiantes con algún cargo pendiente.
  - Por cargo: estudiante, año, grado, sección, concepto o descripción, monto original, abonado y saldo.
  - Subtotal por estudiante, con enlace a su estado de cuenta.
  - Total general.
- Los «otros cobros» sin matrícula del estudiante aparecen en una sección final, «Sin matrícula asociada», para los estudiantes de la página mostrada.
- Decisión: en pantalla se pagina por estudiante (30 por página, `?page=`); las tarjetas y el total general se calculan sobre todos los estudiantes que cumplen los filtros. La versión imprimible incluye hasta 500 estudiantes y, si hay más, avisa que se debe filtrar por grado para imprimir el resto; sus totales son siempre los de todos. Cada estudiante muestra su año académico.

### 6. Recibos emitidos y anulados

Se amplía el listado existente de recibos, sin crear otro.

- **Filtros nuevos** (además de la búsqueda actual):
  - fecha inicial y final;
  - estado: todos, emitidos o anulados;
  - cajero, con `reports.filter-cashier`.
- **Totales al pie** según los filtros: cantidad y total de emitidos, y cantidad y total de anulados. El ingreso neto es el total emitido.
- Cada recibo anulado muestra quién lo anuló, cuándo y por qué.
- **Versión imprimible:** solo con `reports.export`.

## Versión imprimible (PDF)

Cada reporte tiene un botón «Imprimir / Guardar PDF» que abre su versión imprimible, una ruta aparte protegida con `reports.export`. Desde el navegador se imprime o se guarda como PDF; no se instala ninguna librería.

La versión imprimible lleva:

- encabezado institucional (logo, Instituto Hondureño de Educación por Radio, sede Choluteca);
- nombre del reporte, período o año y filtros aplicados;
- las tablas con sus totales;
- fecha y hora de generación y nombre del usuario que lo generó.

El reporte 4 se imprime en horizontal y repite los encabezados de la tabla en cada página.

En la versión imprimible del reporte 4 las celdas son compactas: solo el monto pagado (sin «L») y una letra de estado con color (P = Pagado, A = Parcial, gris 0.00 = pendiente sin abono, — = sin cargo), con una leyenda sobre la tabla; el DNI va bajo el nombre y no hay columna N.º.

## Interfaz

- **Menú:** un enlace nuevo «Reportes» en el menú lateral de todas las vistas internas, visible con `reports.view`, `reports.income` o `receipts.view`. Lleva a una página con una tarjeta por reporte permitido.
- **Estilo:** el mismo de la aplicación: filtros en un panel, tablas limpias, estados vacíos («No hay recibos en esta fecha.») y errores de validación claros. Vistas HTML completas, sin layouts ni JavaScript, y sin consultas ni cálculos en las vistas.

## Criterios de aceptación

1. Un recibo de L 1,000.00 que paga L 500.00 de matrícula y L 500.00 de febrero suma L 1,000.00 en el reporte 1 y en el 2, y L 500.00 en cada concepto del reporte 3.
2. Un recibo anulado no suma en los reportes 1, 2 y 3 ni en lo pagado de los reportes 4 y 5, pero aparece en la lista de anulados del reporte 1 y en el reporte 6.
3. Un pago parcial se refleja como «Parcial» en el reporte 4 y reduce solo lo abonado en el reporte 5.
4. Un cargo anulado no aparece como pendiente ni en el total.
5. Los recibos emitidos a las 00:00:00 y a las 23:59:59 cuentan en su día y no en el siguiente.
6. Filtrar el reporte 4 o el 5 por año académico no depende de la fecha en que se pagó.
7. El total del reporte 1 para hoy es igual a la tarjeta «Cobrado hoy» del panel; el total por concepto del reporte 3 es igual al total del reporte 2; el pendiente de un estudiante en el reporte 5 es igual al de su estado de cuenta (cargos ligados a matrículas del año).
8. Cambiar el monto de una tarifa después de generar cargos no cambia ningún reporte.
9. Sin el permiso correspondiente, la ruta responde 403 y no se muestra ningún monto; sin `reports.filter-cashier` no aparece el filtro de cajero.
10. Fechas inválidas, invertidas, futuras (reporte 1) o con un período mayor a 366 días muestran un error de validación, sin error 500.
11. Sin datos, cada reporte muestra un estado vacío.
12. La versión imprimible lleva encabezado, filtros, fecha de generación y nombre del usuario, y no contiene JavaScript.
13. Las funcionalidades existentes siguen funcionando: la suite completa en verde.
