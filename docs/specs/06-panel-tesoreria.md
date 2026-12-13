# Panel de tesorería

> **Estado: DISEÑO APROBADO.** El responsable del proyecto aprobó el plan el 16 de noviembre de 2026.

## Objetivo y alcance

Que la página de inicio (`/panel`) muestre de un vistazo el estado de la tesorería: cuántos estudiantes hay matriculados, cuánto se ha cobrado y cuánto falta por cobrar. Sustituye a las tarjetas de acceso a los módulos, que duplicaban el menú lateral.

Quedan fuera de esta entrega:

- Cierre de caja y reportes exportables o imprimibles (Fase 6).
- Permisos de Cajero y Directora: desde el 13 de diciembre de 2026 tienen todos los permisos, igual que el Administrador (spec 02).
- Gastos, asistencia y cualquier dato que el sistema no registra.

## Principios

1. El panel solo lee; no crea ni modifica nada. No hay tablas ni migraciones nuevas.
2. Cada bloque se muestra solo a quien tiene el permiso del módulo de donde salen sus datos.
3. Los **recibos anulados** y los **cargos anulados** no cuentan en ninguna cifra.
4. No existe el concepto de «vencido»: no hay fecha límite ni mora. Solo se habla de «pendiente».
5. Sin JavaScript ni librerías: los gráficos son SVG generado en el servidor. Cada gráfico tiene una tabla equivalente solo para lectores de pantalla.
6. Vista HTML completa e independiente, sin layouts, como el resto del sistema.

## Año mostrado

- Por defecto, el año académico cuyo número coincide con el año calendario actual. Si no existe, el año académico más reciente. Si no hay ningún año registrado, los bloques que dependen del año muestran un aviso.
- Un selector con botón «Ver» envía `?year=` (el número del año, por ejemplo `2027`). Un valor que no corresponde a un año registrado se ignora y se usa el año por defecto.

## Bloques

| Bloque | Qué muestra | Permiso |
|---|---|---|
| Tarjeta «Estudiantes matriculados» | Matrículas en estado `Matriculado` del año mostrado. | `students.view` |
| Tarjeta «Cobrado hoy» | Suma de `total` de los recibos emitidos cuya fecha (`issued_at`) es hoy. | `receipts.view` |
| Tarjeta «Cobrado este mes» | Lo mismo, para el mes calendario actual. | `receipts.view` |
| Tarjeta «Saldo pendiente» | Monto de todos los cargos vigentes de todos los años menos lo pagado en recibos emitidos. | `receipts.view` |
| Anillo «Cargos del año» | De los cargos vigentes ligados a matrículas del año mostrado: pagado frente a pendiente, con el total al centro y el porcentaje pagado. | `receipts.view` |
| Gráfico «Ingresos por mes» | Suma de los recibos emitidos en cada mes (enero a diciembre) del año calendario igual al año mostrado. | `receipts.view` |
| Barras «Matriculados por grado» | Matrículas en estado `Matriculado` del año mostrado, agrupadas por grado y ordenadas por `sort_order`. | `students.view` |
| Lista «Últimos recibos» | Los 5 recibos más recientes: número, estudiante, fecha, total y estado (los anulados aparecen marcados). Cada uno enlaza a su recibo. | `receipts.view` |

Notas:

- Las tarjetas «Cobrado hoy», «Cobrado este mes» y «Saldo pendiente» no dependen del año mostrado.
- Los «otros cobros» no están ligados a una matrícula: cuentan en «Saldo pendiente», pero no en el anillo del año.
- Un usuario que solo tiene `dashboard.view` ve el saludo y un aviso de que no tiene módulos asignados.
- Los montos se suman como cadenas decimales (`bcmath`) y se muestran con `App\Support\Money::format`.

## Criterios de aceptación

1. `/panel` sigue exigiendo sesión y el permiso `dashboard.view`.
2. Con `receipts.view`, las cifras de cobrado cuentan solo recibos emitidos; un recibo anulado no suma en hoy, en el mes, en el gráfico ni en lo pagado.
3. Un cargo anulado no suma en el saldo pendiente ni en el anillo.
4. Un pago parcial reduce el pendiente solo en lo pagado.
5. Las cifras del año cambian al elegir otro año y no mezclan matrículas ni recibos de años distintos.
6. Las matrículas retiradas no cuentan como matriculados.
7. Sin `receipts.view` no aparece ninguna cifra de dinero ni la lista de recibos; sin `students.view` no aparecen las cifras de estudiantes.
8. Con la base vacía, el panel carga sin errores y muestra ceros o avisos.
9. `?year=` con un valor inválido o inexistente no produce error.
10. El panel conserva el menú lateral con «Inicio» marcado como página actual.
