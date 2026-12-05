SET NAMES utf8mb4;  -- el cliente envía UTF-8 aunque la terminal de Windows use otra codificación
-- ============================================================
-- AROMALUZ — Jabones y velas artesanales locales
-- Archivo: 01_schema.sql
-- Requiere: MySQL 8.0.16+ (CHECK reales) · utf8mb4_0900_ai_ci
-- ============================================================
-- ORDEN DE EJECUCIÓN:
--   1. 01_schema.sql      → DDL + índices
--   2. 02_seed.sql        → datos iniciales
--   3. 03_users_roles.sql → roles y usuarios MySQL
--   4. 04_triggers.sql    → triggers
--   5. 05_procedures.sql  → procedimientos
--   6. 06_backup.sh / 07_restore.sh
-- Ejecutar como root. UTF-8 obligatorio.
-- ============================================================

DROP DATABASE IF EXISTS aromaluz;
CREATE DATABASE aromaluz
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_0900_ai_ci;
USE aromaluz;

-- ============================================================
-- SECCIÓN 1: CATÁLOGOS
-- ============================================================

-- 1.1 MUNICIPIOS (reemplaza a "paises": el negocio es local)
CREATE TABLE municipios (
    id_municipio INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre       VARCHAR(80) NOT NULL,
    activo       TINYINT(1)  NOT NULL DEFAULT 1,
    CONSTRAINT uq_municipios_nombre UNIQUE (nombre)
);

-- 1.2 ROLES (tabla y no ENUM: crecen con el negocio)
CREATE TABLE roles (
    id_rol         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre         VARCHAR(30) NOT NULL,
    descripcion    TEXT        NULL,
    nivel_acceso   TINYINT UNSIGNED NOT NULL DEFAULT 1,
    activo         TINYINT(1)  NOT NULL DEFAULT 1,
    fecha_creacion DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_roles_nombre UNIQUE (nombre),
    CONSTRAINT chk_roles_nivel CHECK (nivel_acceso BETWEEN 1 AND 10)
);

-- 1.3 CATEGORÍAS
CREATE TABLE categorias (
    id_categoria INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre       VARCHAR(60) NOT NULL,
    descripcion  TEXT        NULL,
    activa       TINYINT(1)  NOT NULL DEFAULT 1,
    CONSTRAINT uq_categorias_nombre UNIQUE (nombre)
);

-- 1.4 AROMAS (catálogo clave de una tienda de jabones y velas)
CREATE TABLE aromas (
    id_aroma    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre      VARCHAR(60) NOT NULL,
    familia     VARCHAR(40) NULL COMMENT 'floral, cítrico, amaderado, dulce, herbal',
    descripcion TEXT        NULL,
    activo      TINYINT(1)  NOT NULL DEFAULT 1,
    CONSTRAINT uq_aromas_nombre UNIQUE (nombre)
);

-- 1.5 ARTESANOS (las pocas personas que elaboran los productos)
CREATE TABLE artesanos (
    id_artesano  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre       VARCHAR(100) NOT NULL,
    id_municipio INT UNSIGNED NOT NULL,
    telefono     VARCHAR(10)  NULL,
    email        VARCHAR(100) NULL,
    especialidad ENUM('jabones','velas','ambos') NOT NULL DEFAULT 'ambos',
    activo       TINYINT(1)   NOT NULL DEFAULT 1,
    CONSTRAINT uq_artesanos_email UNIQUE (email),
    CONSTRAINT fk_artesanos_municipio FOREIGN KEY (id_municipio)
        REFERENCES municipios(id_municipio) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_artesanos_telefono CHECK (telefono IS NULL OR telefono REGEXP '^[0-9]{10}$'),
    CONSTRAINT chk_artesanos_email    CHECK (email IS NULL OR email LIKE '%@%.%')
);

-- 1.6 PROVEEDORES (de insumos, no de producto terminado)
CREATE TABLE proveedores (
    id_proveedor INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre       VARCHAR(100) NOT NULL,
    id_municipio INT UNSIGNED NOT NULL,
    contacto     VARCHAR(100) NOT NULL,
    telefono     VARCHAR(10)  NOT NULL,
    email        VARCHAR(100) NULL,
    activo       TINYINT(1)   NOT NULL DEFAULT 1,
    CONSTRAINT uq_proveedores_nombre UNIQUE (nombre),
    CONSTRAINT uq_proveedores_email  UNIQUE (email),
    CONSTRAINT fk_proveedores_municipio FOREIGN KEY (id_municipio)
        REFERENCES municipios(id_municipio) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_proveedores_telefono CHECK (telefono REGEXP '^[0-9]{10}$')
);

-- ============================================================
-- SECCIÓN 2: ACTORES
-- ============================================================

-- 2.1 USUARIOS (empleados que inician sesión en la app)
CREATE TABLE usuarios (
    id_usuario      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username        VARCHAR(50)  NOT NULL,
    password_hash   VARCHAR(255) NOT NULL,
    nombre_completo VARCHAR(120) NOT NULL,
    email           VARCHAR(100) NOT NULL,
    id_rol          INT UNSIGNED NOT NULL,
    activo          TINYINT(1)   NOT NULL DEFAULT 1,
    ultimo_login    DATETIME     NULL,
    fecha_creacion  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_usuarios_username UNIQUE (username),
    CONSTRAINT uq_usuarios_email    UNIQUE (email),
    CONSTRAINT fk_usuarios_rol FOREIGN KEY (id_rol)
        REFERENCES roles(id_rol) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_usuarios_email CHECK (email LIKE '%@%.%')
);

-- 2.2 CLIENTES (solo mostrador: sin password_hash ni portal)
CREATE TABLE clientes (
    id_cliente     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre         VARCHAR(60)  NOT NULL,
    apellido       VARCHAR(60)  NOT NULL,
    email          VARCHAR(100) NULL,
    telefono       VARCHAR(10)  NULL,
    id_municipio   INT UNSIGNED NULL COMMENT 'NULL = no registrado',
    puntos_lealtad INT UNSIGNED NOT NULL DEFAULT 0,
    fecha_registro DATE         NOT NULL DEFAULT (CURRENT_DATE),
    activo         TINYINT(1)   NOT NULL DEFAULT 1,
    CONSTRAINT uq_clientes_email UNIQUE (email),
    CONSTRAINT fk_clientes_municipio FOREIGN KEY (id_municipio)
        REFERENCES municipios(id_municipio) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_clientes_email    CHECK (email IS NULL OR email LIKE '%@%.%'),
    CONSTRAINT chk_clientes_telefono CHECK (telefono IS NULL OR telefono REGEXP '^[0-9]{10}$')
);

-- ============================================================
-- SECCIÓN 3: PRODUCTO E INSUMOS
-- ============================================================

-- 3.1 PRODUCTOS (jabones, velas y sets elaborados por los artesanos)
CREATE TABLE productos (
    id_producto      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sku              VARCHAR(20)   NOT NULL COMMENT 'Código interno / código de barras',
    nombre           VARCHAR(120)  NOT NULL,
    descripcion      TEXT          NULL,
    id_categoria     INT UNSIGNED  NOT NULL,
    id_aroma         INT UNSIGNED  NULL COMMENT 'NULL = sin aroma',
    id_artesano      INT UNSIGNED  NOT NULL COMMENT 'Quién lo elabora',
    tipo             ENUM('jabon','vela','set') NOT NULL,
    presentacion     VARCHAR(50)   NOT NULL,
    peso_gramos      INT UNSIGNED  NULL,
    ingredientes     TEXT          NULL,
    tiempo_quemado   INT UNSIGNED  NULL COMMENT 'Horas de duración (solo velas)',
    costo_produccion DECIMAL(10,2) NOT NULL,
    precio_venta     DECIMAL(10,2) NOT NULL,
    stock            INT UNSIGNED  NOT NULL DEFAULT 0,
    stock_minimo     INT UNSIGNED  NOT NULL DEFAULT 5,
    es_vegano        TINYINT(1)    NOT NULL DEFAULT 0,
    activo           TINYINT(1)    NOT NULL DEFAULT 1,
    CONSTRAINT uq_productos_sku UNIQUE (sku),
    CONSTRAINT fk_productos_categoria FOREIGN KEY (id_categoria)
        REFERENCES categorias(id_categoria) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_productos_aroma FOREIGN KEY (id_aroma)
        REFERENCES aromas(id_aroma) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_productos_artesano FOREIGN KEY (id_artesano)
        REFERENCES artesanos(id_artesano) ON DELETE RESTRICT ON UPDATE CASCADE,
    -- Regla de negocio: no se vende a pérdida.
    CONSTRAINT chk_productos_costo  CHECK (costo_produccion > 0),
    CONSTRAINT chk_productos_precio CHECK (precio_venta > costo_produccion),
    CONSTRAINT chk_productos_peso   CHECK (peso_gramos IS NULL OR peso_gramos > 0),
    -- Integridad condicional: el tiempo de quemado solo aplica a velas.
    CONSTRAINT chk_productos_quemado CHECK (
        tiempo_quemado IS NULL OR (tipo = 'vela' AND tiempo_quemado > 0)
    )
);

-- 3.2 INSUMOS (cera, mechas, aceites, bases, envases...)
CREATE TABLE insumos (
    id_insumo      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre         VARCHAR(100)  NOT NULL,
    unidad_medida  ENUM('g','kg','ml','l','pieza') NOT NULL,
    stock          DECIMAL(12,2) NOT NULL DEFAULT 0,
    stock_minimo   DECIMAL(12,2) NOT NULL DEFAULT 0,
    costo_unitario DECIMAL(10,2) NOT NULL,
    id_proveedor   INT UNSIGNED  NOT NULL,
    activo         TINYINT(1)    NOT NULL DEFAULT 1,
    CONSTRAINT uq_insumos_nombre UNIQUE (nombre),
    CONSTRAINT fk_insumos_proveedor FOREIGN KEY (id_proveedor)
        REFERENCES proveedores(id_proveedor) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_insumos_stock  CHECK (stock >= 0),
    CONSTRAINT chk_insumos_minimo CHECK (stock_minimo >= 0),
    CONSTRAINT chk_insumos_costo  CHECK (costo_unitario > 0)
);

-- ============================================================
-- SECCIÓN 4: TRANSACCIONES
-- ============================================================

-- 4.1 VENTAS (cabecera)
CREATE TABLE ventas (
    id_venta    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    folio       VARCHAR(20)   NOT NULL COMMENT 'Identificador de negocio: V-2026-0001',
    id_cliente  INT UNSIGNED  NULL COMMENT 'NULL = público general',
    id_usuario  INT UNSIGNED  NOT NULL COMMENT 'Vendedor que cobra',
    fecha_venta DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    subtotal    DECIMAL(12,2) NOT NULL DEFAULT 0,
    iva         DECIMAL(12,2) NOT NULL DEFAULT 0,
    descuento   DECIMAL(12,2) NOT NULL DEFAULT 0,
    total       DECIMAL(12,2) NOT NULL DEFAULT 0,
    estado      ENUM('pendiente','completada','cancelada') NOT NULL DEFAULT 'completada',
    CONSTRAINT uq_ventas_folio UNIQUE (folio),
    CONSTRAINT fk_ventas_cliente FOREIGN KEY (id_cliente)
        REFERENCES clientes(id_cliente) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_ventas_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios(id_usuario) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_ventas_folio     CHECK (folio REGEXP '^V-[0-9]{4}-[0-9]{4,}$'),
    CONSTRAINT chk_ventas_subtotal  CHECK (subtotal >= 0),
    CONSTRAINT chk_ventas_iva       CHECK (iva >= 0),
    CONSTRAINT chk_ventas_descuento CHECK (descuento >= 0 AND descuento <= subtotal),
    CONSTRAINT chk_ventas_total     CHECK (total >= 0)
);

-- 4.2 DETALLE_VENTAS
CREATE TABLE detalle_ventas (
    id_detalle_venta INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_venta         INT UNSIGNED  NOT NULL,
    id_producto      INT UNSIGNED  NOT NULL,
    cantidad         INT UNSIGNED  NOT NULL,
    precio_unitario  DECIMAL(10,2) NOT NULL COMMENT 'Precio histórico al momento de la venta',
    subtotal         DECIMAL(12,2) NOT NULL,
    CONSTRAINT fk_detventa_venta FOREIGN KEY (id_venta)
        REFERENCES ventas(id_venta) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_detventa_producto FOREIGN KEY (id_producto)
        REFERENCES productos(id_producto) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_detventa_cantidad CHECK (cantidad > 0),
    CONSTRAINT chk_detventa_precio   CHECK (precio_unitario > 0),
    CONSTRAINT chk_detventa_subtotal CHECK (subtotal = cantidad * precio_unitario)
);

-- 4.3 PAGOS (una venta puede pagarse en partes)
CREATE TABLE pagos (
    id_pago    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_venta   INT UNSIGNED  NOT NULL,
    monto      DECIMAL(12,2) NOT NULL,
    metodo     ENUM('efectivo','tarjeta','transferencia') NOT NULL,
    referencia VARCHAR(50)   NULL,
    fecha_pago DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_pagos_venta FOREIGN KEY (id_venta)
        REFERENCES ventas(id_venta) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_pagos_monto CHECK (monto > 0)
);

-- 4.4 COMPRAS (de insumos a proveedores)
CREATE TABLE compras (
    id_compra       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    folio           VARCHAR(20)   NOT NULL,
    id_proveedor    INT UNSIGNED  NOT NULL,
    id_usuario      INT UNSIGNED  NOT NULL,
    fecha_compra    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    subtotal        DECIMAL(12,2) NOT NULL DEFAULT 0,
    iva             DECIMAL(12,2) NOT NULL DEFAULT 0,
    total           DECIMAL(12,2) NOT NULL DEFAULT 0,
    estado          ENUM('pendiente','recibida','cancelada') NOT NULL DEFAULT 'pendiente',
    fecha_recepcion DATETIME      NULL,
    CONSTRAINT uq_compras_folio UNIQUE (folio),
    CONSTRAINT fk_compras_proveedor FOREIGN KEY (id_proveedor)
        REFERENCES proveedores(id_proveedor) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_compras_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios(id_usuario) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_compras_folio    CHECK (folio REGEXP '^C-[0-9]{4}-[0-9]{4,}$'),
    CONSTRAINT chk_compras_subtotal CHECK (subtotal >= 0),
    CONSTRAINT chk_compras_iva      CHECK (iva >= 0),
    CONSTRAINT chk_compras_total    CHECK (total >= 0),
    -- Integridad condicional: una compra pendiente nunca tiene fecha de recepción
    -- (una recibida que luego se cancela conserva su fecha como evidencia).
    CONSTRAINT chk_compras_recepcion CHECK (estado <> 'pendiente' OR fecha_recepcion IS NULL)
);

-- 4.5 DETALLE_COMPRAS
CREATE TABLE detalle_compras (
    id_detalle_compra INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_compra         INT UNSIGNED  NOT NULL,
    id_insumo         INT UNSIGNED  NOT NULL,
    cantidad          DECIMAL(12,2) NOT NULL,
    precio_unitario   DECIMAL(10,2) NOT NULL COMMENT 'Precio histórico',
    subtotal          DECIMAL(12,2) NOT NULL,
    CONSTRAINT fk_detcompra_compra FOREIGN KEY (id_compra)
        REFERENCES compras(id_compra) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_detcompra_insumo FOREIGN KEY (id_insumo)
        REFERENCES insumos(id_insumo) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_detcompra_cantidad CHECK (cantidad > 0),
    CONSTRAINT chk_detcompra_precio   CHECK (precio_unitario > 0),
    CONSTRAINT chk_detcompra_subtotal CHECK (subtotal = cantidad * precio_unitario)
);

-- ============================================================
-- SECCIÓN 5: SOPORTE
-- ============================================================

-- 5.1 AUDITORÍA (la llenan los triggers; sin FK a usuarios a propósito)
CREATE TABLE auditoria (
    id_auditoria   BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_bd     VARCHAR(100) NOT NULL COMMENT 'USER() de MySQL',
    tabla_afectada VARCHAR(50)  NOT NULL,
    accion         VARCHAR(30)  NOT NULL,
    id_registro    INT UNSIGNED NULL,
    detalle        TEXT         NULL,
    fecha_evento   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 5.2 ALERTAS_STOCK (productos o insumos bajo el mínimo)
-- Nota: MySQL prohíbe CHECK sobre columnas con FK que usen ON UPDATE CASCADE
-- o SET NULL, por eso estas FK solo llevan ON DELETE CASCADE.
CREATE TABLE alertas_stock (
    id_alerta    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo_item    ENUM('producto','insumo') NOT NULL,
    id_producto  INT UNSIGNED  NULL,
    id_insumo    INT UNSIGNED  NULL,
    stock_actual DECIMAL(12,2) NOT NULL,
    stock_minimo DECIMAL(12,2) NOT NULL,
    fecha_alerta DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atendida     TINYINT(1)    NOT NULL DEFAULT 0,
    CONSTRAINT fk_alertas_producto FOREIGN KEY (id_producto)
        REFERENCES productos(id_producto) ON DELETE CASCADE,
    CONSTRAINT fk_alertas_insumo FOREIGN KEY (id_insumo)
        REFERENCES insumos(id_insumo) ON DELETE CASCADE,
    -- Integridad condicional: exactamente una de las dos FK, según tipo_item.
    CONSTRAINT chk_alertas_item CHECK (
        (tipo_item = 'producto' AND id_producto IS NOT NULL AND id_insumo IS NULL) OR
        (tipo_item = 'insumo'   AND id_insumo   IS NOT NULL AND id_producto IS NULL)
    )
);

-- ============================================================
-- SECCIÓN 6: ÍNDICES ADICIONALES (cada uno con su consulta)
-- ============================================================
-- MySQL ya indexa PK, UNIQUE y FK. Estos son los extra.

-- Autocompletar producto por nombre en el punto de venta
CREATE INDEX idx_productos_nombre ON productos (nombre);

-- Buscar cliente por apellido/nombre al cobrar
CREATE INDEX idx_clientes_nombre ON clientes (apellido, nombre);

-- Reporte de ventas por rango de fechas (el más usado por el dueño)
CREATE INDEX idx_ventas_fecha ON ventas (fecha_venta);

-- Ventas canceladas/pendientes dentro de un periodo
CREATE INDEX idx_ventas_estado_fecha ON ventas (estado, fecha_venta);

-- Investigación de incidentes por rango de fechas
CREATE INDEX idx_auditoria_fecha ON auditoria (fecha_evento);

-- "¿Quién tocó la tabla productos esta semana?"
CREATE INDEX idx_auditoria_tabla_fecha ON auditoria (tabla_afectada, fecha_evento);

-- Panel de alertas pendientes
CREATE INDEX idx_alertas_atendida ON alertas_stock (atendida);

-- ============================================================
-- SECCIÓN 7: VISTA SEGURA DE USUARIOS
-- ============================================================
-- GRANT SELECT sobre una tabla expone todas sus columnas. Esta vista
-- oculta password_hash para los roles que solo necesitan ver quién es quién.
CREATE VIEW v_usuarios_seguro AS
SELECT id_usuario, username, nombre_completo, email, id_rol, activo,
       ultimo_login, fecha_creacion
FROM usuarios;

-- Vista de catálogo para el vendedor: oculta costo_produccion (margen).
CREATE VIEW v_productos_venta AS
SELECT p.id_producto, p.sku, p.nombre, p.descripcion, p.id_categoria,
       p.id_aroma, p.id_artesano, p.tipo, p.presentacion, p.peso_gramos,
       p.ingredientes, p.tiempo_quemado, p.precio_venta, p.stock,
       p.stock_minimo, p.es_vegano, p.activo
FROM productos p;
