# Aromaluz — Jabones y velas artesanales locales

Sistema de punto de venta web para una tienda que vende jabones y velas elaborados por un grupo pequeño de artesanos del estado. Proyecto final de **Taller de Bases de Datos**: integra diseño relacional, seguridad por roles, triggers, procedimientos almacenados, una aplicación en PHP con PDO y un plan de recuperación.

![PHP](https://img.shields.io/badge/PHP-8.0%2B-777BB4?logo=php) ![MySQL](https://img.shields.io/badge/MySQL-8.0.20%2B-4479A1?logo=mysql) ![Tailwind](https://img.shields.io/badge/Tailwind-CDN-38B2AC?logo=tailwind-css)

> **Idea central:** la base de datos hace el trabajo pesado (validar, descontar stock, auditar, calcular totales); PHP solo orquesta.

## Contenido
1. [Requisitos](#requisitos) · 2. [Instalación en Laragon](#instalación-en-laragon) · 3. [Credenciales de prueba](#credenciales-de-prueba) · 4. [Estructura](#estructura) · 5. [Módulos](#módulos) · 6. [Seguridad](#seguridad-en-tres-capas) · 7. [Respaldo y recuperación](#respaldo-y-recuperación) · 8. [Guía de demostración](#guía-de-demostración) · 9. [Cobertura del enunciado](#cobertura-del-enunciado) · 10. [Problemas frecuentes](#problemas-frecuentes)

## Requisitos
| Software | Versión | Nota |
|---|---|---|
| Laragon (o XAMPP) | — | Apache + PHP + MySQL |
| PHP | 8.0+ | `pdo_mysql`, `mbstring` |
| MySQL | **8.0.20+** | Obligatorio: `CHECK` reales (8.0.16), `DEFAULT (expr)` (8.0.13), roles y `SHOW_ROUTINE` (8.0.20). **MariaDB no es compatible** (collation `utf8mb4_0900_ai_ci`, roles y `JSON_TABLE`). |
| Internet | — | Tailwind se carga por CDN (`cdn.tailwindcss.com`) |

Comprueba la versión con `SELECT VERSION();`.

## Instalación en Laragon
1. **Copia** la carpeta a `C:\laragon\www\aromaluz\`. Con *Auto virtual hosts* activo, queda en `http://aromaluz.test` (Menú → Apache → reiniciar). Si prefieres `http://localhost/aromaluz`, pon `'base_url' => '/aromaluz'` en `config/database.php`.
2. **Inicia** Laragon (*Start All*).
3. **Ejecuta los scripts como `root`**, en orden (Laragon → Terminal):
   ```bash
   cd C:\laragon\www\aromaluz
   mysql -u root --default-character-set=utf8mb4 < sql/01_schema.sql
   mysql -u root --default-character-set=utf8mb4 < sql/02_seed.sql
   mysql -u root --default-character-set=utf8mb4 < sql/03_users_roles.sql
   mysql -u root --default-character-set=utf8mb4 < sql/04_triggers.sql
   mysql -u root --default-character-set=utf8mb4 < sql/05_procedures.sql
   mysql -u root --default-character-set=utf8mb4 < sql/05b_demo_ventas.sql     # opcional: 10 ventas de ejemplo
   ```
   (Si tu `root` tiene contraseña, agrega `-p` después de `root`.) La opción `--default-character-set=utf8mb4` es importante: en Windows la terminal usa otra codificación y, sin ella, los acentos se guardan dañados (`Jab├¡n`). Los archivos deben estar en UTF-8.
4. **Genera los hashes reales** de las contraseñas de prueba:
   ```bash
   php utilities/01_generate_password.php
   ```
5. **Abre** `http://aromaluz.test` e inicia sesión.

Los scripts usan `DROP DATABASE IF EXISTS`: re-ejecutarlos reinicia todo. Pensado para desarrollo, **nunca para producción**.

## Credenciales de prueba
| Rol app | Usuario | Contraseña | Usuario MySQL | Puede |
|---|---|---|---|---|
| admin | `admin` | `admin123` | `app_admin` | Todo: catálogo, usuarios, compras, reportes, auditoría |
| vendedor | `vendedor1`, `vendedor2` | `vende123` | `app_vendedor` | Vender, cancelar ventas, clientes; ve productos sin costo |
| auditor | `auditor1` | `audit123` | `app_auditor` | Solo lectura y reportes (sin `password_hash`) |

Cuentas técnicas de MySQL (nadie inicia sesión con ellas): `app_login` (autenticación), `trigger_runner` (definer de los triggers), `backup_user` (respaldos). Sus contraseñas de laboratorio están en `sql/03_users_roles.sql` y `config/database.php`; **en producción irían en variables de entorno o un gestor de secretos**.

## Estructura
```
aromaluz/
├── .htaccess              # bloquea por URL config/, sql/, includes/, backups/…
├── index.php              # redirige a login o dashboard
├── assets/css/styles.css
├── backups/               # respaldos (.htaccess + .gitignore)
├── config/
│   ├── database.php       # perfiles de conexión por rol
│   └── mysql-backup.cnf   # credenciales de backup_user
├── includes/
│   ├── auth.php           # sesión, expiración por inactividad
│   ├── db.php             # getPDO(), conectarSegunRol(), pdoActual()
│   ├── helpers.php        # e(), CSRF, flash, errores SQL, llamar() para CALL
│   ├── header.php / footer.php
│   └── forms/             # formularios reutilizables (producto, cliente)
├── modules/
│   ├── auth/              # login y logout
│   ├── dashboard.php
│   ├── productos.php      # CRUD del catálogo principal
│   ├── clientes.php
│   ├── ventas_nueva.php   # punto de venta (sp_registrar_venta)
│   ├── ventas.php · ventas_ver.php
│   ├── compras.php · compras_nueva.php
│   ├── alertas.php · auditoria.php · usuarios.php
│   └── reportes.php       # dashboard que ejecuta los CALL
├── sql/                   # 01 a 07 (+ 05b demo)
├── utilities/01_generate_password.php
└── docs/                  # manual técnico y pruebas
```
**Por qué así (monolito modular):** cada archivo de `modules/` es una pantalla completa (lógica + vista) que reutiliza `includes/`. No hay framework, así que el flujo *formulario → PHP → SQL → MySQL* se puede seguir de punta a punta.

## Módulos
- **Autenticación:** `password_verify`, `session_regenerate_id`, bloqueo de 60 s tras 5 intentos, expiración a los 30 min.
- **Productos (CRUD):** altas, ediciones, baja lógica y eliminación (solo si nunca se vendió: la FK `RESTRICT` lo impide).
- **Punto de venta:** el carrito vive en el navegador; al cobrar, `CALL sp_registrar_venta(…)` crea venta, detalle y pago en **una transacción**, y los triggers descuentan el stock. Los precios y el stock se validan en la base, no en el navegador.
- **Compras de insumos:** se registran *pendientes* y, al marcarlas *recibidas*, un trigger suma el stock de insumos.
- **Reportes:** ventas por día, más vendidos, ventas por artesano (con utilidad) y clientes sin compras, todos con procedimientos almacenados.
- **Auditoría y alertas:** bitácora llenada por triggers; alertas de stock bajo de productos e insumos.

## Seguridad en tres capas
| Capa | Qué protege | Dónde |
|---|---|---|
| Aplicación | Login, sesión, CSRF, escape de HTML, menús por rol | `includes/`, `modules/` |
| Motor MySQL | Qué puede hacer cada conexión (mínimo privilegio) | `sql/03_users_roles.sql` |
| Datos | Integridad: `CHECK`, `FK`, `UNIQUE`, triggers | `sql/01`, `sql/04` |

Detalles que conviene saber:
- El **vendedor no escribe directo** en `ventas`, `detalle_ventas` ni `pagos`: solo vende y cancela con procedimientos (`EXECUTE`). Tampoco puede leer `costo_produccion` (usa la vista `v_productos_venta`).
- El **auditor** lee con vistas que ocultan `password_hash`.
- Los triggers se ejecutan con `DEFINER = trigger_runner` (privilegios mínimos), por eso el vendedor puede vender sin tener `UPDATE` sobre `productos`.
- Todas las consultas usan **PDO con sentencias preparadas** (`ATTR_EMULATE_PREPARES = false`).
- El `.htaccess` de la raíz impide descargar por URL `config/`, `sql/`, `backups/` y archivos `.sql`, `.cnf` o `.sh`.
- Pruebas positivas y negativas documentadas en [`docs/pruebas_seguridad.md`](docs/pruebas_seguridad.md).

## Respaldo y recuperación

### Respaldo (`sql/06_backup.sh`)
```bash
bash sql/06_backup.sh            # completo (por defecto)
bash sql/06_backup.sh schema     # solo estructura, triggers y procedimientos
bash sql/06_backup.sh data       # solo datos
RETENCION_DIAS=60 bash sql/06_backup.sh
```
Usa `backup_user` (solo lectura), `mysqldump --single-transaction` (sin bloquear las ventas), comprime a `backups/aromaluz_<tipo>_<fecha>.sql.gz`, **verifica** el archivo (tamaño, `gzip -t`, y que incluya tablas, triggers y procedimientos), borra los de más de 30 días y registra en `backups/logs/backup.log`. Si algo falla, no deja archivos a medias.

**Automatizarlo**
- *Windows (Programador de tareas), todos los días 2:00 a. m.:*
  ```bat
  schtasks /create /tn "Aromaluz Backup" /sc daily /st 02:00 /tr "\"C:\Program Files\Git\bin\bash.exe\" -c \"/c/laragon/www/aromaluz/sql/06_backup.sh full\""
  ```
- *Linux (cron):* `0 2 * * * /var/www/aromaluz/sql/06_backup.sh full >> /var/www/aromaluz/backups/logs/cron.log 2>&1`

### Restauración (`sql/07_restore.sh`)
```bash
bash sql/07_restore.sh                                 # lista los respaldos disponibles
bash sql/07_restore.sh aromaluz_full_2026-11-30_02-00-00.sql.gz
```
Restaurar requiere una cuenta administradora (`root` por defecto, o `RESTORE_USER=…`); **`backup_user` no sirve porque solo tiene `SELECT`**. El script pide la contraseña y la guarda solo en un archivo temporal que borra al terminar. Pasos: valida el `.gz` → pide escribir `RESTAURAR` → hace un **respaldo de seguridad previo** → crea la base si falta → carga el respaldo → recrea los usuarios de MySQL si el servidor es nuevo (ejecuta `03_users_roles.sql`) → verifica 17 tablas, 2 vistas, 9 triggers y 9 procedimientos.

### Plan de recuperación ante desastres
| Escenario | Qué hacer |
|---|---|
| Datos borrados o dañados por error | `./07_restore.sh` con el último respaldo. Se pierde, como máximo, lo capturado desde las 2:00 a. m. (RPO ≈ 24 h). |
| Se eliminó la base completa | Igual: el script la recrea con el charset correcto. |
| Servidor nuevo / disco perdido | Instalar MySQL 8 y PHP → copiar el proyecto y el último respaldo → `./07_restore.sh <archivo>` (recrea base y usuarios) → `php utilities/01_generate_password.php` solo si se empieza desde el seed. |
| Respaldo corrupto | El script lo detecta (`gzip -t`); usar el anterior. Por eso se conservan 30 días. |
| Restauración fallida | Se conserva `aromaluz_prerestore_*.sql.gz`: restaurarlo devuelve el estado previo. |

**Buenas prácticas:** copiar `backups/` a otro disco o a la nube (un respaldo en la misma máquina no protege de perderla) y **probar la restauración periódicamente** en una base de prueba.

## Guía de demostración
1. Entra como **vendedor1** → *Vender*: arma una venta de 3 productos, paga con tarjeta y cobra. Observa el folio `V-2026-00xx`.
2. Abre *Productos* como **admin**: el stock bajó solo (trigger). Cambia un precio y revisa *Auditoría* (`UPDATE_PRECIO`).
3. Cancela esa venta con motivo → el stock regresa (trigger). El punto de venta no deja pasar del stock disponible; para ver el trigger rechazar una venta, ejecuta la prueba I5 de [`docs/pruebas_seguridad.md`](docs/pruebas_seguridad.md).
4. Como **admin**: *Compras → Nueva compra* de insumos, *Recibir* y revisa el stock de insumos.
5. *Alertas → Revisar inventario ahora* (cursor) y *Reportes* con los cuatro reportes.
6. Como **auditor**: solo lectura. Intenta `http://aromaluz.test/modules/usuarios.php` → 403.
7. Ejecuta `bash sql/06_backup.sh`, borra datos de prueba y recupera con `bash sql/07_restore.sh`.

## Cobertura del enunciado
| Requisito | Dónde |
|---|---|
| ≥ 7 tablas relacionadas (17) | `sql/01_schema.sql` |
| PK, FK con CASCADE/RESTRICT/SET NULL, CHECK, UNIQUE, DEFAULT | `sql/01_schema.sql` |
| Índices justificados | Sección 6 de `01_schema.sql` |
| Seed | `sql/02_seed.sql` |
| ≥ 3 roles MySQL + `app_login` + `trigger_runner` | `sql/03_users_roles.sql` |
| ≥ 3 triggers con `DEFINER` (9) | `sql/04_triggers.sql` |
| ≥ 5 procedimientos con IN/OUT, JOIN, GROUP BY, cursor y `SIGNAL` (9) | `sql/05_procedures.sql` |
| PHP puro + PDO preparado + `conectarSegunRol()` | `includes/db.php`, `config/database.php` |
| Login/Logout, CRUD, módulo transaccional, dashboard de reportes | `modules/` |
| Backup y restore | `sql/06_backup.sh`, `sql/07_restore.sh` |
| Manual técnico | `docs/manual_tecnico.md` (base para el PDF) |

## Problemas frecuentes
| Síntoma | Causa y solución |
|---|---|
| `SQLSTATE[HY000] [1045] Access denied` al entrar | No se ejecutó `03_users_roles.sql`, o las contraseñas de `config/database.php` no coinciden con las del script. |
| Login siempre falla | Falta `php utilities/01_generate_password.php` (los hashes del seed son placeholders). |
| `Unknown collation: utf8mb4_0900_ai_ci` | Es MariaDB o MySQL < 8. Usa MySQL 8.0.20+. |
| Acentos raros (`MÃ©xico`, `Jab├¡n`) | Los datos se cargaron con otra codificación. Vuelve a ejecutar los scripts desde el `01` con `--default-character-set=utf8mb4` (y confirma que los `.sql` están en UTF-8). |
| Tablas sin estilos | Tailwind carga por CDN: se necesita internet. |
| Enlaces rotos / 404 | El proyecto está en una subcarpeta: ajusta `base_url` en `config/database.php`. |
| `Cannot add or update a child row` al ejecutar `02_seed.sql` | `01_schema.sql` no se ejecutó completo. |
| El respaldo dice que falta `sp_registrar_venta` | Se hizo antes de ejecutar `05_procedures.sql`, o `backup_user` no tiene `SHOW_ROUTINE` (re-ejecuta `03`). |
| `mysqldump no encontrado` | Agrega `C:\laragon\bin\mysql\<versión>\bin` al PATH o usa la terminal de Laragon. |

## Autoría
[Nombre del alumno] · [Matrícula] · [Institución] · [Fecha]
