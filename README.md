<p align="center">
  <img src="public/img/logo-iher.webp" alt="IHER, Instituto Hondureño de Educación por Radio" width="320">
</p>

<h1 align="center">Sistema de Tesorería IHER</h1>

<p align="center">
  Aplicación web para registrar estudiantes, matrículas, cargos y pagos, y emitir recibos<br>
  en el <strong>Instituto Hondureño de Educación por Radio</strong>, sede Choluteca.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white" alt="PHP 8.4">
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white" alt="MySQL 8">
  <img src="https://img.shields.io/badge/pruebas-PHPUnit%2012-3C9CD7" alt="PHPUnit 12">
  <img src="https://img.shields.io/badge/estado-en%20desarrollo-FDB913" alt="En desarrollo">
</p>

---

## 📋 Contenido

- [Acerca del proyecto](#-acerca-del-proyecto)
- [Funcionalidades](#-funcionalidades)
- [Tecnologías](#-tecnologías)
- [Instalación](#-instalación)
- [Primeros pasos para probarlo](#-primeros-pasos-para-probarlo)
- [Pruebas automáticas](#-pruebas-automáticas)
- [Problemas frecuentes](#-problemas-frecuentes)
- [Metodología y documentación](#-metodología-y-documentación)

---

## 🎓 Acerca del proyecto

El IHER atiende a unos 2,600 estudiantes. Hasta ahora, los pagos de matrícula, mensualidades, libros y otros cobros se controlaban a mano. Este sistema, desarrollado como proyecto de vinculación universitaria, permite:

- saber en todo momento cuánto debe y cuánto ha pagado cada estudiante;
- emitir recibos numerados e imprimibles;
- conservar el historial completo, sin borrar información.

**Reglas de cobro de la institución:**

| Regla | Detalle |
|---|---|
| Mensualidades | 10 por año, de febrero a noviembre |
| Fecha límite y mora | No hay fecha límite ni recargo por mora |
| Pagos | El estudiante elige qué mes pagar; se permiten adelantos y pagos parciales |
| Tarifas | Cambian cada año; el mismo grado y la misma carrera pagan lo mismo |
| Forma de pago | Efectivo |

## ✨ Funcionalidades

| Módulo | Qué permite |
|---|---|
| 🔐 **Acceso** | Inicio de sesión, roles (Administrador, Directora, Cajero; los tres con acceso a todos los módulos) y permisos |
| 👥 **Usuarios** | Crear, editar y desactivar cuentas del personal |
| 🧑‍🎓 **Estudiantes** | Registro con DNI, búsqueda, filtros y detección de posibles duplicados |
| 🏫 **Organización académica** | Años, grados, carreras, jornadas y secciones |
| 📝 **Matrículas** | Matricular, corregir, retirar y reingresar, con historial por año |
| 🏷️ **Conceptos y tarifas** | Matrícula, Mensualidad, Libros y otros cobros, con montos por año, grado y carrera |
| 💳 **Cargos** | Generación automática desde la matrícula, otros cobros manuales y anulación con motivo |
| 🧾 **Cobros y recibos** | Pagos totales o parciales, recibo imprimible y anulación (solo el administrador) |
| 📊 **Panel de inicio** | Cobrado hoy y en el mes, saldo pendiente, gráficos de ingresos y matriculados por grado |

**Garantías del sistema:**

- Ningún recibo, cargo o pago se borra ni se modifica: lo que está mal se anula, indicando quién lo hizo y por qué.
- Un doble clic no registra dos veces el mismo cobro.
- Dos cajeros cobrando a la vez no pueden generar números de recibo repetidos.

## 🛠️ Tecnologías

- **Backend:** PHP 8.4 y Laravel 13
- **Base de datos:** MySQL 8
- **Permisos:** spatie/laravel-permission
- **Vistas:** Blade con HTML y CSS propios (`public/css/administracion.css`). No usa frameworks de CSS ni JavaScript.
- **Calidad:** PHPUnit 12 y Laravel Pint

---

## 🚀 Instalación

> [!IMPORTANT]
> El repositorio es **privado**. Para clonarlo, el dueño debe invitarte como colaborador (**Settings → Collaborators**) y tú debes aceptar la invitación que llega por correo.

### 1. Requisitos

| Herramienta | Versión | Nota |
|---|---|---|
| [Laragon](https://laragon.org/) o XAMPP | — | Incluye PHP, MySQL y Composer |
| PHP | 8.3 o superior (recomendado 8.4) | |
| MySQL | 8 | |
| Composer | 2 | |
| Git | cualquiera | |

No necesitas Node ni npm.

### 2. Clonar el proyecto

Dentro de `C:\laragon\www`, desde la terminal de Laragon:

```bash
git clone https://github.com/oscar-edugiron/tesoreria-iher.git
cd tesoreria-iher
```

### 3. Instalar dependencias y configurar el entorno

```bash
composer install
copy .env.example .env
php artisan key:generate
```

> [!NOTE]
> El archivo `.env.example` ya viene configurado para MySQL con el usuario `root` sin contraseña, como en Laragon. Si tu MySQL tiene contraseña, escríbela en `DB_PASSWORD` dentro de `.env`.

### 4. Crear la base de datos

1. En **HeidiSQL** (Laragon) o **phpMyAdmin**, crea una base de datos vacía llamada `tesoreria_iher` con el cotejamiento `utf8mb4_unicode_ci`.
2. Crea las tablas y carga los roles, los permisos, las 17 subsedes oficiales del IHER y los grados y carreras (Primero a Duodécimo; Undécimo y Duodécimo con carrera):

```bash
php artisan migrate
php artisan db:seed
```

`db:seed` no crea usuarios ni datos de prueba, y se puede repetir sin duplicar nada. Los grados y carreras solo se cargan si la base no tiene ninguno. Para cargar solo las subsedes en una base que ya tiene roles:

```bash
php artisan db:seed --class=SubsedesSeeder
```

### 5. Crear tu usuario administrador

```bash
php artisan iher:create-initial-admin
```

El comando te pedirá nombre, correo y contraseña. Con esos datos entrarás al sistema.

### 6. Iniciar el sistema

```bash
php artisan serve
```

Abre **<http://localhost:8000/login>** en el navegador. 🎉

---

## 🧭 Primeros pasos para probarlo

La base de datos empieza vacía. Sigue este orden:

1. **Organización académica:** crea un año (por ejemplo, 2026), los grados, las carreras, las jornadas y las secciones.
2. **Conceptos de cobro:** crea *Matrícula*, *Mensualidad* y *Libros*, y los conceptos de tipo *Otro* que necesites (uniformes, constancias…).
3. **Tarifas:** asigna el monto de cada concepto según año, grado y carrera.
4. **Estudiantes:** registra un estudiante y matricúlalo.
5. **Cargos:** en la ficha del estudiante, pulsa **Generar cargos**.
6. **Cobro:** pulsa **Cobrar**, elige qué pagar e imprime el recibo.
7. **Panel de inicio:** revisa las cifras actualizadas.

> [!TIP]
> Cada persona trabaja con **su propia base de datos local**. Lo que registres en tu computadora no aparece en la de tus compañeros; lo único que se comparte por GitHub es el código.

---

## 🧪 Pruebas automáticas

El proyecto tiene más de 700 pruebas. Usan una base de datos aparte, para no tocar tus datos.

1. Crea una base vacía llamada `tesoreria_iher_test`.
2. Ejecuta:

```bash
php artisan test
```

> [!WARNING]
> Las pruebas se niegan a ejecutarse sobre cualquier base cuyo nombre no termine en `_test`, para proteger la base principal.

---

## 🩺 Problemas frecuentes

<details>
<summary><strong><code>php artisan</code> falla o dice que la versión de PHP no es compatible</strong></summary>

Tu PATH tiene un PHP antiguo. En Laragon, elige PHP 8.4 en **Menú → PHP → Versión** y reinicia la terminal. Si persiste, quita la versión antigua del PATH de Windows o usa la ruta completa del `php.exe` 8.4.
</details>

<details>
<summary><strong>Error «could not find driver» o «Access denied for user»</strong></summary>

Revisa en `.env` que `DB_CONNECTION=mysql` y que el usuario y la contraseña coincidan con tu MySQL. Verifica también que MySQL esté iniciado en Laragon.
</details>

<details>
<summary><strong>Error «Base table or view not found»</strong></summary>

Faltan las tablas. Ejecuta `php artisan migrate` y luego `php artisan db:seed`.
</details>

<details>
<summary><strong>Inicio sesión y veo un aviso de que no tengo módulos asignados</strong></summary>

Por ahora solo el rol **Administrador** tiene permisos sobre los módulos. Crea tu usuario con `php artisan iher:create-initial-admin`.
</details>

---

## 📚 Metodología y documentación

El proyecto se desarrolla con dos metodologías:

- **SDD (desarrollo guiado por especificaciones):** cada módulo tiene su especificación aprobada en [`docs/specs`](docs/specs).
- **TDD (desarrollo guiado por pruebas):** primero se escriben las pruebas y luego el código.

| N.º | Especificación |
|---|---|
| 01 | [Autenticación](docs/specs/01-autenticacion.md) |
| 02 | [Usuarios y roles](docs/specs/02-usuarios-roles.md) |
| 03 | [Estudiantes](docs/specs/03-estudiantes.md) |
| 04 | [Organización académica y matrículas](docs/specs/04-organizacion-academica.md) |
| 05 | [Facturación y pagos](docs/specs/05-facturacion-pagos.md) |
| 06 | [Panel de tesorería](docs/specs/06-panel-tesoreria.md) |

**Próximamente:** reportes y cierre de caja.

---

<p align="center">
  Proyecto de vinculación universitaria · IHER Choluteca, Honduras
</p>
