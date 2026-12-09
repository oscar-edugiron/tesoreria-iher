# Manual técnico — Sistema de Tesorería IHER

**Instituto Hondureño de Educación por Radio, sede Choluteca**

Este manual explica cómo está construido el sistema y cómo funcionan sus partes fundamentales. Está pensado para quien vaya a mantenerlo o ampliarlo. Para instalarlo y usarlo, ver el [README](../README.md); para las reglas de negocio de cada módulo, ver las especificaciones en [`docs/specs`](specs).

---

## Contenido

1. [Visión general](#1-visión-general)
2. [Tecnologías](#2-tecnologías)
3. [Estructura de carpetas](#3-estructura-de-carpetas)
4. [Arquitectura y recorrido de una petición](#4-arquitectura-y-recorrido-de-una-petición)
5. [Seguridad: autenticación, roles y permisos](#5-seguridad-autenticación-roles-y-permisos)
6. [Modelo de datos](#6-modelo-de-datos)
7. [Reglas que protegen el dinero](#7-reglas-que-protegen-el-dinero)
8. [Servicios principales](#8-servicios-principales)
9. [Flujos clave paso a paso](#9-flujos-clave-paso-a-paso)
10. [Vistas y diseño](#10-vistas-y-diseño)
11. [Pruebas automáticas](#11-pruebas-automáticas)
12. [Operación: comandos, migraciones y respaldos](#12-operación-comandos-migraciones-y-respaldos)
13. [Cómo agregar una funcionalidad](#13-cómo-agregar-una-funcionalidad)

---

## 1. Visión general

El sistema registra estudiantes, sus matrículas por año académico, lo que deben (cargos), lo que pagan (recibos) y genera reportes. También gestiona el cierre de cada año académico y la promoción de los estudiantes al siguiente.

| Módulo | Qué hace |
|---|---|
| Acceso | Inicio de sesión, roles y permisos |
| Usuarios | Cuentas del personal |
| Estudiantes | Registro personal único por estudiante |
| Organización académica | Años, grados, carreras, jornadas y secciones |
| Matrículas | Inscripción de un estudiante en un año académico |
| Conceptos y tarifas | Qué se cobra y cuánto, por año, grado y carrera |
| Cargos | Lo que el estudiante debe |
| Cobros y recibos | Pagos totales o parciales con recibo numerado |
| Panel | Cifras e indicadores de inicio |
| Reportes | Ingresos, saldos pendientes, matriz por grado y recibos |
| Cierre de año | Resultados académicos, propuestas y nuevas matrículas |

Reglas institucionales que condicionan el diseño: 10 mensualidades (febrero a noviembre), sin fecha límite ni mora, pagos parciales y adelantados permitidos, tarifas distintas cada año, y cobro solo en efectivo.

---

## 2. Tecnologías

| Componente | Versión | Uso |
|---|---|---|
| PHP | 8.4 | Lenguaje del servidor |
| Laravel | 13 | Framework MVC |
| MySQL | 8 | Base de datos (el esquema usa funciones propias de MySQL 8) |
| spatie/laravel-permission | 8 | Roles y permisos |
| PHPUnit | 12 | Pruebas automáticas |
| Laravel Pint | 1 | Formato del código |
| Blade + CSS propio | — | Vistas, sin frameworks de CSS ni JavaScript |

No se usa Node, Vite ni Tailwind en las pantallas: todas cargan `public/css/administracion.css`.

---

## 3. Estructura de carpetas

Solo lo que importa para entender el sistema:

```text
app/
├── Console/Commands/CreateInitialAdministrator.php   Crea el primer administrador
├── Enums/                 Valores fijos (estado de recibo, tipo de concepto, etc.)
├── Http/
│   ├── Controllers/       Reciben la petición y devuelven la vista o redirección
│   ├── Middleware/EnsureUserIsActive.php   Expulsa a usuarios desactivados
│   └── Requests/          Validación de cada formulario (Form Requests)
├── Models/                Tablas de la base de datos (Eloquent)
├── Providers/AppServiceProvider.php   Restricciones de rutas y límite de intentos de login
├── Services/              Lógica de negocio compleja (cobros, cargos, reportes, cierre)
└── Support/Money.php      Formato de montos en lempiras
database/
├── migrations/            Estructura de la base de datos, en orden
├── factories/             Datos falsos para las pruebas
└── seeders/RolesAndPermissionsSeeder.php   Roles y permisos
docs/
├── specs/                 Especificaciones aprobadas de cada módulo (01 a 09)
├── diagramas/             Diagrama de contexto (draw.io)
└── pantallas/             Maquetas SVG para Figma
public/css/administracion.css   Único archivo de estilos
resources/views/           Vistas Blade, una carpeta por módulo
routes/web.php             Todas las rutas y su permiso
tests/
├── Feature/               Pruebas de cada módulo por HTTP
├── Unit/                  Pruebas de piezas aisladas
└── Concerns/BillingScenario.php   Ayudas compartidas para las pruebas
```

---

## 4. Arquitectura y recorrido de una petición

El sistema sigue el patrón **MVC clásico** de Laravel, sin API ni colas. Cada pantalla es una petición HTTP normal.

```mermaid
flowchart LR
    A[Navegador] --> B[routes/web.php]
    B --> C{Middleware<br/>auth + activo + can:permiso}
    C -->|sin permiso| X[403]
    C --> D[Controlador]
    D --> E[Form Request<br/>valida los datos]
    E --> F[Servicio o Modelo]
    F --> G[(MySQL)]
    D --> H[Vista Blade]
    H --> A
```

Recorrido de ejemplo, «registrar un cobro»:

1. El cajero envía el formulario a `POST /students/{student}/payments`.
2. **Ruta** (`routes/web.php`): exige sesión, usuario activo y el permiso `payments.create`.
3. **Form Request** (`StorePaymentRequest`): valida montos, forma de pago y el token del formulario.
4. **Controlador** (`PaymentController@store`): llama al servicio `PaymentRegistrar`.
5. **Servicio**: dentro de una transacción, bloquea los cargos, revalida lo pendiente, toma el número de recibo y crea el recibo con sus líneas.
6. El controlador redirige al recibo, listo para imprimir.

Reglas de reparto:

- Los **controladores** son delgados: no calculan dinero.
- La **validación** vive en los Form Requests (`app/Http/Requests`).
- La **lógica compleja** (dinero, concurrencia, reglas académicas) vive en `app/Services`.
- Las **vistas** solo muestran datos ya preparados; no hacen consultas.

---

## 5. Seguridad: autenticación, roles y permisos

### Autenticación

- `SessionController` maneja el inicio y cierre de sesión.
- El login tiene un límite de **5 intentos por minuto** por correo e IP (`AppServiceProvider`).
- El middleware `EnsureUserIsActive` revisa en cada petición que el usuario siga activo; si fue desactivado, cierra su sesión.

### Roles y permisos (Spatie)

Los permisos se definen en `database/seeders/RolesAndPermissionsSeeder.php` (hoy son 26). Hay tres roles:

| Rol | Permisos actuales |
|---|---|
| Administrador | Todos |
| Directora | Solo `dashboard.view` (pendiente de definir con la institución) |
| Cajero | Solo `dashboard.view` (pendiente de definir con la institución) |

Grupos de permisos: `users.*`, `students.*`, `catalogs.manage`, `enrollments.*`, `fees.manage`, `charges.*`, `payments.create`, `receipts.*`, `reports.*`, `academic-results.manage` y `enrollment-transition.*`.

### Dónde se autoriza

- Todas las rutas, salvo el login, están en un grupo con `auth` + `EnsureUserIsActive`.
- **Cada ruta declara su permiso** con `->middleware('can:modulo.accion')`.
- Los Form Requests devuelven `true` en `authorize()`: la autorización está solo en la ruta.
- Excepciones documentadas: la página de Reportes y el listado de propuestas aceptan varios permisos y lo comprueban en el controlador con `canAny`.
- Los parámetros de ruta que son modelos solo aceptan números (`[0-9]{1,18}`, en `AppServiceProvider`). Al agregar un modelo enlazado en rutas, hay que añadirlo ahí.

Para dar un permiso nuevo: se agrega al seeder, se protege la ruta con `can:` y se ejecuta `php artisan db:seed` (es aditivo: no borra nada).

---

## 6. Modelo de datos

### Cadena principal

```mermaid
erDiagram
    STUDENTS ||--o{ ENROLLMENTS : "se matricula"
    ACADEMIC_YEARS ||--o{ ENROLLMENTS : "en un año"
    GRADES ||--o{ ENROLLMENTS : "en un grado"
    ENROLLMENTS ||--o{ CHARGES : "genera"
    STUDENTS ||--o{ CHARGES : "debe"
    CHARGE_CONCEPTS ||--o{ CHARGES : "de un concepto"
    CHARGE_CONCEPTS ||--o{ FEES : "tiene tarifas"
    STUDENTS ||--o{ RECEIPTS : "paga"
    RECEIPTS ||--|{ PAYMENTS : "tiene líneas"
    CHARGES ||--o{ PAYMENTS : "recibe abonos"
    ENROLLMENTS ||--o| ENROLLMENT_PROPOSALS : "origen de"
```

| Tabla | Qué guarda | Detalles importantes |
|---|---|---|
| `students` | Registro personal único | DNI de 13 dígitos, único y opcional |
| `academic_years` | Años lectivos (2026, 2027…) | Columnas de cierre y reapertura de resultados |
| `grades`, `careers`, `shifts`, `sections` | Catálogos | Se desactivan, no se borran. Los grados tienen `next_grade_id` o `is_final` para la promoción |
| `enrollments` | Matrícula de un estudiante en un año | Una por estudiante y año. Estado `Matriculado` o `Retirado`. Resultado académico opcional. `previous_enrollment_id` enlaza con la del año anterior |
| `charge_concepts` | Qué se cobra | Tipo: Matrícula, Mensualidad, Libros u Otro. Solo un concepto de cada tipo salvo «Otro» |
| `fees` | Cuánto se cobra | Monto por año + grado + carrera + concepto |
| `charges` | Lo que se debe | Monto copiado de la tarifa al generarse. Se anula, no se borra |
| `receipts` | Recibos | Número correlativo único, copia del nombre y DNI del estudiante y del cajero. Estado Emitido o Anulado |
| `payments` | Líneas de un recibo | Cada línea abona a un cargo |
| `receipt_counters` | Contador de recibos | Una sola fila (id = 1), bloqueada al emitir |
| `enrollment_proposals` | Borradores de matrícula del año siguiente | Una por matrícula de origen |
| `subsedes` | Catálogo de subsedes del departamento | Nombre único; se desactivan, no se borran |
| `subsede_contributions` | Entregas de dinero de las subsedes | Número SUB correlativo, copia del nombre de la subsede y de quien recibe, `months` como texto «2,5». Estado Emitido o Anulado; no se editan ni se borran |
| `subsede_contribution_counters` | Contador de entregas de subsedes | Una sola fila (id = 1), bloqueada al registrar |

### Características de MySQL que usa el esquema

El esquema **no funciona con SQLite**, porque depende de:

- **Restricciones CHECK** con nombre (`chk_*`): por ejemplo, monto mayor que cero, estados válidos y datos de anulación completos.
- **Columnas generadas** para índices únicos que admiten nulos: `month_key` en cargos, `career_key` en tarifas y `unique_kind` en conceptos.
- Claves foráneas con **«restringir al borrar»**: no se puede borrar un dato que otro use.

---

## 7. Reglas que protegen el dinero

Estas invariantes no se deben romper al modificar el código.

1. **Nada financiero se edita ni se elimina.** Cargos, recibos y pagos se **anulan** con motivo, autor y fecha. Los modelos `Charge`, `Receipt` y `Payment` lo impiden con eventos `updating`/`deleting`, y los campos de anulación no están en `Fillable`.
2. **El saldo no se guarda; se calcula.**
   `pendiente = monto del cargo − suma de pagos en recibos con estado Emitido`.
   Lo implementan `Charge::pendingTotal()` y el scope `withPaidAmount`. Por eso anular un recibo «libera» automáticamente sus cargos.
3. **El dinero nunca se maneja con decimales flotantes.** Se usan cadenas decimales con `bcmath` (`bcadd`, `bcsub`, `bccomp`) y el cast `decimal:2`. Para mostrar: `App\Support\Money::format()` → «L 1,250.00».
4. **Los montos históricos no cambian.** Cada cargo guarda su monto al crearse; cambiar una tarifa después no lo afecta.
5. **Sin cobros dobles.** Cada formulario de cobro lleva un `submission_token` (UUID) con índice único: si se envía dos veces, devuelve el mismo recibo.
6. **Lecturas con bloqueo dentro de transacciones.** Lo pagado se lee con `lockForUpdate()` para que dos cajeros no cobren el mismo saldo a la vez.
7. **Los recibos guardan copias** del nombre y DNI del estudiante y del nombre del cajero, para que no cambien si después se edita el registro.

---

## 8. Servicios principales

Están en `app/Services`. Cada uno concentra una parte de la lógica de negocio.

| Servicio | Responsabilidad |
|---|---|
| `EnrollmentChargeGenerator` | Genera los cargos de una matrícula (matrícula, libros y 10 mensualidades) con las tarifas de su año, grado y carrera |
| `PaymentRegistrar` | Registra un cobro completo y emite el recibo |
| `SubsedeContributionRegistrar` | Registra una entrega de una subsede y le asigna el número SUB |
| `AccountStatement` | Arma el estado de cuenta de un estudiante |
| `DashboardSummary` | Cifras y gráficos del panel |
| `FinancialReports` | Los seis reportes financieros |
| `AcademicYearClosing` | Resultados académicos, resumen, cierre y reapertura del año |
| `EnrollmentTransition` | Propuestas de matrícula y su confirmación |

### `EnrollmentChargeGenerator`

- `plan($enrollment)`: calcula qué cargos se crearían **sin escribir nada**. Lo usa la vista previa.
- `generate($enrollment, $user)`: crea los cargos que faltan dentro de una transacción con la matrícula bloqueada.
- Es **idempotente**: si ya existen, no los duplica. El índice único (matrícula + concepto + mes) lo garantiza incluso con dos usuarios a la vez.
- Si falta alguna tarifa, no crea nada y explica cuál falta.

### `PaymentRegistrar::register()`

Ver el flujo detallado en la sección 9.2.

### `SubsedeContributionRegistrar::register()`

Una sola transacción: bloquea la subsede (debe estar activa), devuelve la entrega existente si el `submission_token` ya se usó, valida meses, monto y año, bloquea la fila de `subsede_contribution_counters`, suma 1 y guarda la entrega con copia del nombre de la subsede y de quien recibe. No toca cargos, pagos ni recibos de estudiantes.

### `FinancialReports`

- **Ingreso = suma de las líneas de pago (`payments.amount`) de recibos Emitidos**, por fecha del recibo. Nunca se suman montos de cargos como ingreso.
- Una línea de pago corresponde a un solo cargo y un solo concepto, así que agrupar por concepto no duplica dinero.
- Las entregas Emitidas de subsedes (`subsede_contributions`, por `received_at`) suman aparte en los reportes de ingresos y en el panel; `total` es el total general y `receiptsTotal` / `subsedeTotal` lo separan. El reporte «Aportes por subsede» es `subsedeContributions()`.
- Los reportes de saldos usan la misma regla de pendiente que el estado de cuenta, y filtran por **año académico**, no por fecha de pago.

### `AcademicYearClosing` y `EnrollmentTransition`

- El resultado académico (`Aprobado`, `Reprobado` o vacío) se guarda en la matrícula.
- El estado que se muestra se **calcula**: Vigente (sin resultado), Finalizada (con resultado) o Retirada.
- Preparar propuestas es repetible y no duplica (índice único por matrícula de origen).
- Confirmar crea la matrícula nueva **sin crear cargos**, con reintento ante interbloqueos y control de propuestas desactualizadas.

---

## 9. Flujos clave paso a paso

### 9.1 Matricular y generar cargos

```mermaid
flowchart TD
    A[Registrar estudiante] --> B[Matricular en un año, grado y carrera]
    B --> C[Generar cargos: vista previa]
    C -->|¿hay tarifas?| D{plan}
    D -->|falta tarifa| E[Mensaje: falta la tarifa de X]
    D -->|completo| F[generate: crea matrícula, libros y 10 mensualidades]
```

Archivos: `StudentController`, `EnrollmentController`, `ChargeController`, `EnrollmentChargeGenerator`.

### 9.2 Registrar un cobro

Todo ocurre dentro de **una transacción** (`DB::transaction`, con 3 reintentos):

1. Rechaza si no se eligió ningún cargo.
2. **Bloquea los cargos** elegidos en orden de id (`lockForUpdate`), para evitar interbloqueos.
3. Si el `submission_token` ya existe, devuelve el recibo ya emitido (doble clic).
4. Comprueba que los cargos sean del estudiante y no estén anulados.
5. Vuelve a leer lo pagado **con bloqueo** y valida que cada monto no supere lo pendiente.
6. **Bloquea la fila única de `receipt_counters`**, suma 1 y obtiene el número de recibo.
7. Crea el recibo (con copia de nombres) y una línea de pago por cada cargo.

Archivos: `PaymentController`, `StorePaymentRequest`, `PaymentRegistrar`, `ReceiptController`.

### 9.3 Anular un recibo o un cargo

- Solo con los permisos `receipts.void` o `charges.void` (hoy solo el Administrador).
- **Recibo:** pasa a estado `Anulado` con motivo, autor y fecha. Sus pagos dejan de contar y los cargos vuelven a quedar pendientes.
- **Cargo:** solo se puede anular si no tiene pagos vigentes.
- Nada se borra.

### 9.4 Cierre del año académico

```mermaid
flowchart TD
    A[Registrar resultados<br/>uno a uno o en bloque] --> B[Resumen del año]
    B --> C[Preparar propuestas hacia un año posterior]
    C --> D[Revisar y corregir propuestas]
    D --> E[Confirmar: crea matrículas nuevas sin cargos]
    E --> F[Cerrar resultados del año]
    F -.-> G[Generar cargos del año nuevo<br/>con sus tarifas]
```

Reglas de las propuestas:

| Matrícula de origen | Propuesta automática |
|---|---|
| Aprobado, grado con siguiente | Al grado siguiente configurado |
| Aprobado, grado final | Ninguna (egresa) |
| Reprobado | Al mismo grado |
| Retirado, pendiente o grado sin regla | Ninguna (se puede crear a mano) |

Las deudas del año cerrado se quedan en su matrícula y se pueden seguir cobrando.

---

## 10. Vistas y diseño

Regla obligatoria del proyecto: **sin layouts compartidos.**

- Cada archivo `.blade.php` tiene su documento HTML completo (`<!DOCTYPE html>`, `<head>`, `<body>`).
- Prohibido usar `@extends`, `@section`, `@yield`, `@include` para estructura compartida y componentes visuales.
- El **menú lateral está repetido en cada vista**: un cambio en el menú se aplica en todas. Cada vista marca exactamente un enlace como activo (`lateral-enlace activo`), y lo comprueban las pruebas.
- Sin JavaScript: los gráficos del panel y los reportes son SVG generados en el servidor.
- La impresión (recibos, reportes) usa estilos `@media print` y el diálogo del navegador para guardar como PDF.
- Un único archivo de estilos: `public/css/administracion.css`, con variables de color institucionales (amarillo `#fdb913`, negro, grises).
- Las vistas no hacen consultas ni cálculos de dinero: reciben todo preparado del controlador.

---

## 11. Pruebas automáticas

El proyecto se desarrolla con **TDD**: primero se escribe la prueba, se ve fallar y luego se implementa. Hay más de 1,000 pruebas.

- Usan una base **MySQL aislada**: `tesoreria_iher_test` (configurada en `phpunit.xml`).
- `tests/TestCase.php` **se niega a ejecutar** si la base no termina en `_test`, para proteger la base de trabajo.
- Cada prueba parte de una base limpia (`LazilyRefreshDatabase`).
- Casi todas son pruebas de Feature que recorren el sistema por HTTP.
- `tests/Concerns/BillingScenario.php` ofrece ayudas: `administrator()`, `userWith([...permisos])` y `billingScenario()` (una matrícula con conceptos y tarifas listos).

```bash
php artisan test --compact                                   # toda la suite
php artisan test --compact tests/Feature/PaymentRegistrarTest.php
php artisan test --compact --filter=nombre_de_la_prueba
vendor/bin/pint --dirty --format agent                        # formato del código
```

Hay pruebas específicas de concurrencia (`PaymentRegistrarHardeningTest`, con dos conexiones reales), de inmutabilidad de modelos (`ModelImmutabilityTest`) y de las copias guardadas en los recibos (`ReceiptSnapshotTest`).

---

## 12. Operación: comandos, migraciones y respaldos

| Comando | Para qué |
|---|---|
| `php artisan migrate` | Aplica las migraciones pendientes |
| `php artisan db:seed` | Crea o completa roles y permisos (aditivo) |
| `php artisan iher:create-initial-admin` | Crea el primer Administrador (interactivo) |
| `php artisan permission:cache-reset` | Limpia la caché de permisos tras cambiarlos |
| `php artisan serve` | Servidor local en `http://localhost:8000` |

Reglas de operación sobre la base de trabajo:

- **Nunca** usar `migrate:fresh` ni `migrate:reset`: borran todos los datos.
- Antes de migrar, **respaldar** con `mysqldump` (los respaldos van en `storage/app/backups`, que no se sube a git) y revisar con `php artisan migrate --pretend`.
- Las migraciones nuevas deben ser **aditivas**: agregar columnas o tablas, no borrar datos.
- El archivo `.env` (contraseñas y clave de la aplicación) no se sube al repositorio.

Problema conocido del entorno: si `php artisan` falla por versión, el PATH tiene un PHP antiguo. Hay que usar PHP 8.4 (en Laragon: *Menú → PHP → Versión*).

---

## 13. Cómo agregar una funcionalidad

El método del proyecto (**SDD + TDD**):

1. **Especificación:** escribir o actualizar el documento del módulo en `docs/specs`, con reglas, permisos y criterios de aceptación, y aprobarlo.
2. **Pruebas primero:** crear la prueba (`php artisan make:test --phpunit NombreTest`) y verla fallar.
3. **Base de datos:** si hace falta, crear una migración aditiva (`php artisan make:migration`).
4. **Permiso:** agregarlo al seeder y proteger la ruta con `can:`.
5. **Código:**
   - ruta en `routes/web.php`;
   - Form Request para validar;
   - controlador delgado;
   - lógica en un servicio si toca dinero o reglas complejas;
   - vista Blade completa, copiando el menú lateral de una vista existente.
6. **Verificar:** ejecutar las pruebas del módulo, luego la suite completa, y `vendor/bin/pint --dirty --format agent`.
7. **Aplicar en la base de trabajo:** respaldo, `migrate --pretend`, `migrate` y `db:seed` si hay permisos nuevos.

Antes de tocar algo financiero, revisar la sección 7: esas reglas son las que mantienen correctos los saldos y los recibos.
