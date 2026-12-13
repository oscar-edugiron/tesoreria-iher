# Cierres de caja (Fase 6B)

> **Estado: PROPUESTA PRELIMINAR, NO IMPLEMENTAR.** Depende de reglas institucionales que la directora debe confirmar. No se crean tablas, permisos ni bloqueos hasta que se aprueben las decisiones de abajo.

## Objetivo

Controlar lo cobrado en cada jornada:

- quién cobró y cuánto;
- qué recibos incluye la jornada;
- si el efectivo entregado coincide con lo registrado;

y conservar un historial que no se pueda modificar.

## Lo que ya existe y sirve mientras tanto

El reporte 1, Ingresos diarios (especificación 07), funciona como «corte del día» sin guardar nada. Filtrado por fecha y cajero, muestra:

- el total cobrado;
- los recibos válidos y los anulados;
- el desglose por forma de pago.

Además se puede imprimir.

## Funcionalidad propuesta (sujeta a las decisiones)

1. El cajero abre el cierre de su jornada y el sistema calcula lo esperado: la suma de sus recibos emitidos en la fecha.
2. El cajero escribe el efectivo contado y, si quiere, observaciones.
3. Se guarda el cierre:
   - fecha y cajero;
   - total esperado, total contado y diferencia (sobrante o faltante);
   - cantidad de recibos;
   - fecha y hora del cierre.
4. Se imprime un comprobante de cierre para firmar.
5. Un cierre no se edita ni se elimina. Si hubo un error, se anula con motivo y autor, como los recibos.
6. Si se aprueba, la Directora lo revisa y lo marca «Aprobado», con quién y cuándo.

Tabla tentativa `cash_closings`:
- `id`, `closing_date`, `user_id`;
- `expected_total`, `counted_total`, `difference`, `receipts_count`;
- `notes`, `closed_at`;
- campos de aprobación (`approved_at`, `approved_by`);
- campos de anulación (`voided_at`, `voided_by`, `void_reason`);
- marcas de tiempo.

Restricción: un cierre vigente por cajero y fecha.

Permisos tentativos: `cash-closings.view`, `cash-closings.create`, `cash-closings.approve`, `cash-closings.void`.

> **Ventas y certificaciones (spec 12).** Las ventas a consumidor final y los cobros de certificaciones son recibos normales (`receipts`, recibos sin estudiante en el caso de consumidor final). Al sumar los recibos emitidos del día, el cierre las incluye sin tratamiento aparte.

## Decisiones pendientes

| N.º | Pregunta | Recomendación del equipo de desarrollo |
|---|---|---|
| C1 | ¿El cierre es por cajero o uno general para la institución? | Por cajero |
| C2 | ¿Diario o por turno (matutino / vespertino)? | Diario por cajero; cubre los turnos si cada turno tiene su cajero |
| C3 | ¿Quién está autorizado para hacer el cierre? | El cajero que cobró; el Administrador en su ausencia |
| C4 | ¿La Directora debe aprobarlo? | Sí, con registro de quién y cuándo |
| C5 | ¿Se registra el efectivo contado y la diferencia? | Sí: esperado, contado, diferencia y observaciones |
| C6 | ¿Qué pasa si se anula un recibo de una jornada ya cerrada? | Solo el Administrador puede anularlo; el cierre queda marcado «con anulaciones posteriores» y muestra el detalle, sin cambiar sus cifras guardadas |
| C7 | ¿Se pueden registrar cobros después de cerrar la jornada? | No, para ese cajero en esa fecha |
| C8 | ¿Qué formas de pago usa realmente el IHER? | Hoy solo Efectivo (decisión del 16 nov 2026). Si se aceptan depósitos o transferencias, el cuadre debe separar el efectivo |
| C9 | ¿A quién se entrega el dinero (banco, tesorería central) y debe constar en el comprobante? | Por confirmar |
| C10 | ¿Quién puede ver los cierres de otros cajeros? | Directora y Administrador |

## Próximos pasos

1. Llevar estas preguntas a la directora.
2. Con las respuestas, completar esta especificación y someterla a aprobación.
3. Implementar con TDD y aplicar la migración en la base principal solo con autorización y respaldo previo.
