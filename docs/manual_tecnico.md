# Sistema de Punto de Venta para una Tienda de Jabones y Velas Artesanales — Manual Técnico

**Institución:** [Nombre de la institución]
**Asignatura:** Taller de Bases de Datos — Proyecto Final
**Alumno:** [Nombre completo] · **Matrícula:** [Matrícula]
**Fecha:** [Fecha de entrega]
**Repositorio:** [URL de GitHub]

> Cómo usar este documento: es la base del PDF. Reemplaza lo que está entre `[corchetes]`, agrega el diagrama E-R y las capturas donde se indica, y expórtalo a PDF.

---

## 1. Introducción

**Problemática.** [Aromaluz] es una tienda local que vende jabones y velas elaborados por pocos artesanos del estado. Sin un sistema, el control del negocio se hace en cuadernos u hojas de cálculo, con problemas típicos: se vende producto que ya no hay, nadie sabe cuánto stock de cera o mechas queda hasta que se acaba, no se sabe qué artesano vende más ni con qué utilidad, un cambio de precio no deja rastro, y cualquier empleado puede modificar cualquier dato.

**Solución.** Un sistema web de punto de venta con una base de datos MySQL como centro: valida cada regla del negocio (no vender a pérdida, no dejar stock negativo), descuenta inventario automáticamente, audita cambios sensibles y entrega reportes. PHP solo presenta pantallas y llama a la base; cada persona entra con un rol que MySQL también respeta, de modo que la seguridad no depende únicamente de la interfaz.

**Alcance.** Venta en mostrador (sin comercio en línea), catálogo de productos y artesanos, clientes, compras de insumos a proveedores, alertas de stock, bitácora de auditoría y reportes.

## 2. Arquitectura de la solución

### 2.1 Diagrama entidad-relación
> **Inserta aquí** la captura del diagrama de dbdiagram.io (exportado a PNG) y verifica que muestre las 17 tablas y coincida con `sql/01_schema.sql`.

Relaciones principales: `artesanos 1—N productos`, `categorias 1—N productos`, `aromas 1—N productos` (opcional), `clientes 1—N ventas` (opcional), `ventas 1—N detalle_ventas`, `ventas 1—N pagos`, `productos 1—N detalle_ventas`, `proveedores 1—N insumos`, `proveedores 1—N compras`, `compras 1—N detalle_compras`, `insumos 1—N detalle_compras`, `roles 1—N usuarios`, `municipios 1—N (artesanos, proveedores, clientes)`.

### 2.2 Estructura de carpetas en PHP y justificación
Se eligió un **monolito modular**: una sola aplicación desplegable, organizada por responsabilidad.

| Carpeta | Contenido | Por qué |
|---|---|---|
| `config/` | Perfiles de conexión y credenciales de backup | La configuración cambia por entorno; se aísla en un solo lugar |
| `includes/` | Sesión, conexión PDO, helpers, layout, formularios reutilizables | Código compartido sin duplicarlo en cada pantalla |
| `modules/` | Una pantalla por archivo (productos, ventas, compras…) | Cada módulo se entiende y se prueba por separado |
| `sql/` | Scripts numerados 01–07 | Se puede reconstruir todo en orden |
| `utilities/` | Generador de hashes de contraseña | Tareas de apoyo fuera de la app |
| `backups/` | Respaldos protegidos con `.htaccess` | Datos sensibles fuera del alcance web |

No se usó framework: el flujo formulario → PHP → SQL → MySQL queda visible, que es el objetivo didáctico. El `.htaccess` de la raíz impide acceder por URL a `config/`, `sql/`, `includes/` y `backups/`.

### 2.3 Roles de MySQL y su significado
Hay tres niveles distintos que no deben confundirse: la **persona** (tabla `usuarios`), el **rol de la aplicación** (tabla `roles`) y la **cuenta de conexión** de MySQL con su **rol de MySQL** (conjunto de privilegios).

| Persona | Rol app | Usuario MySQL | Rol MySQL | Privilegios clave |
|---|---|---|---|---|
| Dueño/administrador | admin | `app_admin` | `rol_admin` | SELECT/INSERT/UPDATE/DELETE, SHOW VIEW y EXECUTE sobre la base. Sin DDL. |
| Vendedor de mostrador | vendedor | `app_vendedor` | `rol_vendedor` | Lee catálogo (sin costo, vía `v_productos_venta`), clientes y ventas; escribe solo clientes; **vende y cancela únicamente con `sp_registrar_venta` y `sp_cancelar_venta`**. |
| Auditor | auditor | `app_auditor` | `rol_auditor` | SELECT sobre tablas (sin `usuarios`: usa `v_usuarios_seguro`) y EXECUTE de los 4 reportes. |
| Proceso de login | — | `app_login` | — | SELECT en `usuarios` y `roles`; `UPDATE(ultimo_login)` a nivel de columna. |
| Triggers | — | `trigger_runner` | — | SELECT en todo; UPDATE en `productos` e `insumos`; INSERT en `auditoria` y `alertas_stock`; TRIGGER. Es el `DEFINER` de todos los triggers. |
| Respaldos | — | `backup_user` | — | SELECT, LOCK TABLES, SHOW VIEW, EVENT, TRIGGER y SHOW_ROUTINE. Sin escritura. |

**Decisiones de seguridad destacadas:** mínimo privilegio; el vendedor no puede modificar precios ni stock directamente, pero sí vender porque el trigger corre con los privilegios de `trigger_runner`; el costo de producción y el `password_hash` se ocultan con vistas, ya que un `GRANT SELECT` sobre la tabla expondría todas sus columnas.

## 3. Diccionario de datos

Convenciones: `snake_case`, tablas en plural, PK `id_<tabla>`, booleanos `TINYINT(1)`, borrado `CASCADE` en detalles, `RESTRICT` en catálogos referenciados y `SET NULL` en relaciones opcionales.

| Tabla | Propósito | Decisiones de diseño |
|---|---|---|
| `municipios` | Municipios del estado | Catálogo (reemplaza a países): evita variantes de escritura y permite reportes por zona. |
| `roles` | Roles de la aplicación | Tabla y no `ENUM`: agregar un rol es un `INSERT`. `CHECK nivel_acceso BETWEEN 1 AND 10`. |
| `categorias` | Jabones, velas aromáticas, decorativas, sets | Catálogo que puede crecer; `UNIQUE(nombre)`. |
| `aromas` | Lavanda, vainilla, etc. | Es el atributo comercial clave de este negocio; opcional en `productos`. |
| `artesanos` | Quién elabora cada producto | Permite reportes de ventas y utilidad por artesano. `especialidad` es `ENUM` (conjunto cerrado). |
| `proveedores` | Quién surte insumos | Distinto de artesano: el proveedor distribuye, el artesano produce. |
| `usuarios` | Empleados que entran al sistema | `password_hash` (bcrypt), nunca texto plano; `username` y `email` únicos. |
| `clientes` | Clientes de mostrador | Sin contraseña: no hay portal. Teléfono validado con `CHECK` (10 dígitos). |
| `productos` | Jabones, velas y sets a la venta | `CHECK precio_venta > costo_produccion`; `CHECK` condicional: `tiempo_quemado` solo para velas; `stock` sin signo. |
| `insumos` | Cera, mechas, aceites, envases | Con `stock` y `stock_minimo`; cada insumo pertenece a un proveedor. |
| `ventas` | Cabecera de venta | `folio` (negocio) separado de `id_venta` (técnico); `id_cliente` nulo = público general; `CHECK descuento <= subtotal`. |
| `detalle_ventas` | Líneas de venta | Guarda `precio_unitario` histórico; `CHECK subtotal = cantidad × precio_unitario`; `CASCADE` desde `ventas`, `RESTRICT` desde `productos`. |
| `pagos` | Pagos de una venta | 1:N: una venta puede pagarse en partes; método `ENUM` (efectivo, tarjeta, transferencia). |
| `compras` | Cabecera de compra de insumos | Estado `pendiente → recibida → cancelada`; `CHECK`: una compra pendiente no tiene fecha de recepción. |
| `detalle_compras` | Líneas de compra | Precio histórico del insumo; mismas reglas `CASCADE`/`RESTRICT`. |
| `auditoria` | Bitácora de cambios | La llenan los triggers. Sin FK a `usuarios` a propósito: registra `USER()` de MySQL para capturar cambios hechos fuera de la app. |
| `alertas_stock` | Productos o insumos bajo el mínimo | Una sola tabla para ambos (`tipo_item`) con `CHECK` que exige exactamente una de las dos FK. |

**Índices adicionales (7):** `idx_productos_nombre` (autocompletar en el POS), `idx_clientes_nombre` (buscar cliente al cobrar), `idx_ventas_fecha` (reporte por rango), `idx_ventas_estado_fecha` (cancelaciones por periodo), `idx_auditoria_fecha`, `idx_auditoria_tabla_fecha` (investigación de incidentes), `idx_alertas_atendida` (panel de pendientes). Las PK, `UNIQUE` y FK ya generan índice.
> **Evidencia sugerida:** ejecuta `EXPLAIN SELECT … FROM ventas WHERE fecha_venta BETWEEN … ` con y sin el índice y pega ambas salidas.

**Vistas (2):** `v_productos_venta` (productos sin costo, para el vendedor) y `v_usuarios_seguro` (usuarios sin `password_hash`).

## 4. Lógica de negocio

### 4.1 Triggers (9)
Todos con `DEFINER = 'trigger_runner'@'localhost'`.

| Trigger | Evento | Qué hace y por qué es necesario |
|---|---|---|
| `tr_detalle_ventas_validar` | BEFORE INSERT `detalle_ventas` | Rechaza ventas canceladas, productos inactivos, precios distintos al vigente y cantidades mayores al stock. La regla vive en la base, no se puede saltar con otro cliente SQL. |
| `tr_detalle_ventas_descontar` | AFTER INSERT `detalle_ventas` | Descuenta el stock y audita. Evita inventarios desactualizados. |
| `tr_ventas_validar_estado` | BEFORE UPDATE `ventas` | Una venta cancelada no se reactiva (evita doble descuento o manipulación). |
| `tr_ventas_cancelar_devolver` | AFTER UPDATE `ventas` | Al cancelar, regresa el stock agrupando por producto (si el mismo producto aparece en varias líneas, se devuelven todas). |
| `tr_compras_validar_estado` | BEFORE UPDATE `compras` | Valida transiciones, exige detalle para recibir, pone `fecha_recepcion`, y al cancelar una compra recibida verifica que los insumos no se hayan consumido. Es `BEFORE` porque un `AFTER UPDATE` no puede modificar la misma tabla (error 1442). |
| `tr_compras_actualizar_stock` | AFTER UPDATE `compras` | Suma el stock de insumos al recibir; lo resta al cancelar una compra recibida. |
| `tr_productos_auditar_alertar` | AFTER UPDATE `productos` | Audita cambios de precio o costo y genera alerta cuando el stock baja del mínimo (sin duplicar alertas pendientes). |
| `tr_insumos_auditar_alertar` | AFTER UPDATE `insumos` | Igual para insumos: alerta y auditoría de costo. |
| `tr_usuarios_auditar` | AFTER UPDATE `usuarios` | Registra cambios de rol o de estado de una cuenta. |

**Por qué `DEFINER = trigger_runner`:** el trigger se ejecuta con los privilegios de su definer, no del usuario que dispara el cambio. Así el vendedor vende sin tener `UPDATE` sobre `productos`, y el trigger solo puede hacer lo que `trigger_runner` tiene permitido (no puede borrar ni modificar estructura).

### 4.2 Procedimientos almacenados (9)

| Procedimiento | Parámetros | Qué resuelve |
|---|---|---|
| `sp_registrar_venta` | IN usuario, cliente, método, referencia, descuento, items (JSON); OUT id, folio, total | Crea venta, detalle y pago en **una transacción**. Un **cursor** recorre las líneas del JSON; calcula IVA (16 %) y total; suma puntos de lealtad; ante cualquier error hace `ROLLBACK` y relanza con `RESIGNAL`. |
| `sp_cancelar_venta` | IN id, motivo; OUT unidades devueltas | Cancela con motivo obligatorio; el trigger regresa el stock. |
| `sp_registrar_compra` | IN proveedor, usuario, items (JSON); OUT id, folio, total | Registra la compra pendiente; valida que cada insumo pertenezca al proveedor. |
| `sp_recibir_compra` | IN id; OUT líneas | Marca la compra como recibida; el trigger suma los insumos. |
| `sp_reporte_ventas_dia` | IN desde, hasta; OUT total del periodo | Ventas, total y ticket promedio por día (`GROUP BY`). |
| `sp_top_productos` | IN desde, hasta, límite | Más vendidos: JOIN de 5 tablas con `GROUP BY`. |
| `sp_ventas_por_artesano` | IN desde, hasta | Unidades, ingresos, costo y utilidad por artesano (`LEFT JOIN`: aparecen también los que no vendieron). |
| `sp_clientes_sin_compras` | IN días | Clientes inactivos (`LEFT JOIN … IS NULL`) para campañas. |
| `sp_generar_alertas_stock` | OUT generadas | Dos **cursores** (productos e insumos) que generan las alertas pendientes. |

Los errores de negocio se lanzan con `SIGNAL SQLSTATE '45000'` y mensaje claro; la aplicación los muestra tal cual.

## 5. Desarrollo web

### 5.1 Conexión de PHP a MySQL
`includes/db.php` define `getPDO($perfil)` (conexión con caché) y **`conectarSegunRol($rol)`**: al iniciar sesión, el nombre del rol (`admin`, `vendedor`, `auditor`) se guarda en la sesión y cada petición se conecta con el usuario MySQL correspondiente. El login usa la cuenta `app_login`, que solo puede leer `usuarios` y `roles`. Todas las consultas son **sentencias preparadas** de PDO (`ATTR_EMULATE_PREPARES = false`, `ERRMODE_EXCEPTION`). Los procedimientos se invocan con `CALL` mediante `llamar()`, que consume todos los result sets; los parámetros `OUT` se leen con `SELECT @variable`.

### 5.2 Seguridad de la sesión y de la aplicación
- Contraseñas con `password_hash` / `password_verify` (bcrypt).
- `session_regenerate_id(true)` al iniciar sesión; cookie `HttpOnly` y `SameSite=Lax`; expiración a 30 minutos de inactividad.
- Bloqueo de 60 s tras 5 intentos fallidos; el tiempo de respuesta no revela si el usuario existe.
- Token **CSRF** en todos los formularios que modifican datos.
- Escape de salida con `htmlspecialchars` (`e()`); datos al navegador con `json_encode` con banderas `JSON_HEX_*`.
- Control de acceso por rol en cada página (`requiereRol`) **y** en el motor (defensa en profundidad).
- Los errores de MySQL se traducen: solo se muestran los mensajes de `SIGNAL`; el resto se reemplaza por texto genérico.

### 5.3 Módulos e interfaz
Interfaz con Tailwind CSS. **Inserta una captura de cada pantalla:**

| Módulo | Archivo | Captura |
|---|---|---|
| Inicio de sesión | `modules/auth/login.php` | [captura] |
| Dashboard | `modules/dashboard.php` | [captura] |
| Productos (CRUD) | `modules/productos.php` | [captura] |
| Punto de venta | `modules/ventas_nueva.php` | [captura] |
| Detalle / cancelación de venta | `modules/ventas_ver.php` | [captura] |
| Compras de insumos | `modules/compras.php`, `compras_nueva.php` | [captura] |
| Alertas de stock | `modules/alertas.php` | [captura] |
| Reportes | `modules/reportes.php` | [captura] |
| Auditoría | `modules/auditoria.php` | [captura] |
| Menú distinto por rol | admin vs. vendedor vs. auditor | [captura] |

## 6. Plan de recuperación

**Respaldo (`06_backup.sh`).** Usa `backup_user` (solo lectura) y `mysqldump --single-transaction` para una copia consistente sin detener las ventas; incluye triggers, procedimientos y eventos. Comprime, verifica (tamaño, `gzip -t` y presencia de tablas, triggers y procedimientos), rota los de más de 30 días, registra en `backups/logs/backup.log` y no deja archivos a medias si falla. Se programa a diario con el Programador de tareas de Windows o `cron` (ver README).

**Restauración (`07_restore.sh`).** Requiere una cuenta administradora (`backup_user` no puede restaurar: solo tiene `SELECT`). Valida el archivo, exige escribir `RESTAURAR`, crea un respaldo de seguridad previo, recrea la base si falta, carga el respaldo, recrea los usuarios de MySQL si el servidor es nuevo (los usuarios viven fuera de la base) y verifica 17 tablas, 2 vistas, 9 triggers y 9 procedimientos.

**Objetivos.** RPO ≈ 24 h con un respaldo diario; RTO de minutos. Escenarios cubiertos: borrado accidental, base eliminada, servidor nuevo y respaldo corrupto (tabla completa en el README).
> **Evidencia sugerida:** captura de `06_backup.sh`, de los datos antes y después de borrarlos, y de `07_restore.sh` terminando con ✓.

## 7. Conclusiones
> Redacta con tus palabras. Ideas a partir del proyecto real:
- **Reglas en la base, no en PHP:** validar stock y precios con `CHECK` y triggers hace imposible saltarse la regla desde otro cliente.
- **Mínimo privilegio en la práctica:** descubrir que `GRANT SELECT` expone todas las columnas llevó a usar vistas; y que el vendedor podía vender sin poder tocar el stock gracias al `DEFINER` del trigger.
- **Retos técnicos superados:** restricciones de MySQL (un `AFTER UPDATE` no puede actualizar su propia tabla; `CHECK` no admite columnas con ciertas acciones referenciales); devolver stock cuando un producto aparece en varias líneas; diseñar una restauración que funcione aunque el servidor sea nuevo.
- **Adaptación al dominio:** pasar de farmacia a tienda artesanal cambió el modelo (artesanos, aromas, insumos, sin canal en línea).
- **Mejoras futuras:** CRUD de catálogos secundarios, recetas (insumos por producto) y consumo automático de insumos, copia de respaldos fuera del equipo, contraseñas en variables de entorno, HTTPS.

## Anexos
- **A.** Script `01_schema.sql` · **B.** Seed · **C.** `03_users_roles.sql` · **D.** `04_triggers.sql` · **E.** `05_procedures.sql` · **F.** `06_backup.sh` y `07_restore.sh` (o referencia al repositorio).
- **G.** Evidencia de pruebas: `docs/pruebas_seguridad.md` completado con resultados reales.
