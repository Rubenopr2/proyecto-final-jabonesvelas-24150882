SET NAMES utf8mb4;  -- el cliente envía UTF-8 aunque la terminal de Windows use otra codificación
-- ============================================================
-- AROMALUZ — Procedimientos almacenados
-- Archivo: 05_procedures.sql
-- Requiere: 01 a 04 ejecutados · EJECUTAR COMO root
-- Los procedimientos usan SQL SECURITY DEFINER (por defecto): corren con los
-- privilegios de quien los crea. El vendedor solo recibe EXECUTE (al final),
-- así vende y cancela únicamente a través de ellos.
-- Formato de items (JSON):
--   ventas : [{"id_producto":1,"cantidad":2}, {"id_producto":11,"cantidad":1}]
--   compras: [{"id_insumo":1,"cantidad":5}]
-- ============================================================
USE aromaluz;

-- ============================================================
-- PROCESOS TRANSACCIONALES
-- ============================================================

-- P1. Registrar venta completa (cabecera + detalles + pago) de forma atómica
DROP PROCEDURE IF EXISTS sp_registrar_venta;
DELIMITER $$
CREATE PROCEDURE sp_registrar_venta(
    IN  p_id_usuario INT UNSIGNED,
    IN  p_id_cliente INT UNSIGNED,          -- NULL = público general
    IN  p_metodo     VARCHAR(20),
    IN  p_referencia VARCHAR(50),
    IN  p_descuento  DECIMAL(12,2),         -- NULL = sin descuento
    IN  p_items      JSON,
    OUT p_id_venta   INT UNSIGNED,
    OUT p_folio      VARCHAR(20),
    OUT p_total      DECIMAL(12,2)
)
BEGIN
    DECLARE v_done        TINYINT DEFAULT 0;
    DECLARE v_id_producto INT UNSIGNED;
    DECLARE v_cantidad    INT UNSIGNED;
    DECLARE v_precio      DECIMAL(10,2);
    DECLARE v_subtotal    DECIMAL(12,2) DEFAULT 0;
    DECLARE v_iva         DECIMAL(12,2);
    DECLARE v_consec      INT UNSIGNED;
    DECLARE v_anio        CHAR(4);

    -- Cursor sobre las líneas del JSON (agrupa si un producto se repite)
    DECLARE cur_items CURSOR FOR
        SELECT jt.id_producto, SUM(jt.cantidad)
          FROM JSON_TABLE(p_items, '$[*]' COLUMNS (
                   id_producto INT UNSIGNED PATH '$.id_producto',
                   cantidad    INT          PATH '$.cantidad')) AS jt
         GROUP BY jt.id_producto
         ORDER BY jt.id_producto;

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SET p_descuento = IFNULL(p_descuento, 0);

    -- Validaciones previas
    IF p_items IS NULL OR JSON_TYPE(p_items) <> 'ARRAY' OR JSON_LENGTH(p_items) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La venta debe incluir al menos un producto';
    END IF;
    IF EXISTS (SELECT 1 FROM JSON_TABLE(p_items, '$[*]' COLUMNS (
                   id_producto INT PATH '$.id_producto',
                   cantidad    INT PATH '$.cantidad')) AS x
                WHERE x.id_producto IS NULL OR x.cantidad IS NULL OR x.cantidad <= 0) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cada línea necesita id_producto y cantidad mayor a 0';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM usuarios WHERE id_usuario = p_id_usuario AND activo = 1) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Usuario inexistente o inactivo';
    END IF;
    IF p_id_cliente IS NOT NULL
       AND NOT EXISTS (SELECT 1 FROM clientes WHERE id_cliente = p_id_cliente AND activo = 1) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cliente inexistente o inactivo';
    END IF;
    IF p_metodo NOT IN ('efectivo','tarjeta','transferencia') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Método de pago no válido';
    END IF;
    IF p_descuento < 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El descuento no puede ser negativo';
    END IF;

    START TRANSACTION;

    -- Folio consecutivo por año: V-2026-0001
    SET v_anio = YEAR(CURDATE());
    SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(folio, '-', -1) AS UNSIGNED)), 0) + 1
      INTO v_consec
      FROM ventas
     WHERE folio LIKE CONCAT('V-', v_anio, '-%')
       FOR UPDATE;
    SET p_folio = CONCAT('V-', v_anio, '-', LPAD(v_consec, 4, '0'));

    INSERT INTO ventas (folio, id_cliente, id_usuario, estado)
    VALUES (p_folio, p_id_cliente, p_id_usuario, 'completada');
    SET p_id_venta = LAST_INSERT_ID();

    -- Un detalle por producto: los triggers validan stock/precio y descuentan
    OPEN cur_items;
    loop_items: LOOP
        FETCH cur_items INTO v_id_producto, v_cantidad;
        IF v_done = 1 THEN
            LEAVE loop_items;
        END IF;

        SET v_precio = (SELECT precio_venta FROM productos
                         WHERE id_producto = v_id_producto AND activo = 1);
        IF v_precio IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Producto inexistente o inactivo';
        END IF;

        INSERT INTO detalle_ventas (id_venta, id_producto, cantidad, precio_unitario, subtotal)
        VALUES (p_id_venta, v_id_producto, v_cantidad, v_precio, v_cantidad * v_precio);

        SET v_subtotal = v_subtotal + (v_cantidad * v_precio);
    END LOOP loop_items;
    CLOSE cur_items;

    IF p_descuento > v_subtotal THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El descuento no puede superar el subtotal';
    END IF;

    SET v_iva   = ROUND((v_subtotal - p_descuento) * 0.16, 2);
    SET p_total = (v_subtotal - p_descuento) + v_iva;

    IF p_total <= 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El total de la venta debe ser mayor a 0';
    END IF;

    UPDATE ventas
       SET subtotal = v_subtotal, iva = v_iva, descuento = p_descuento, total = p_total
     WHERE id_venta = p_id_venta;

    INSERT INTO pagos (id_venta, monto, metodo, referencia)
    VALUES (p_id_venta, p_total, p_metodo, p_referencia);

    -- 1 punto de lealtad por cada $10 pagados
    IF p_id_cliente IS NOT NULL THEN
        UPDATE clientes SET puntos_lealtad = puntos_lealtad + FLOOR(p_total / 10)
         WHERE id_cliente = p_id_cliente;
    END IF;

    COMMIT;
END$$
DELIMITER ;

-- P2. Cancelar una venta (el trigger devuelve el stock)
DROP PROCEDURE IF EXISTS sp_cancelar_venta;
DELIMITER $$
CREATE PROCEDURE sp_cancelar_venta(
    IN  p_id_venta           INT UNSIGNED,
    IN  p_motivo             VARCHAR(150),
    OUT p_unidades_devueltas INT
)
BEGIN
    DECLARE v_estado VARCHAR(12);

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SET v_estado = (SELECT estado FROM ventas WHERE id_venta = p_id_venta);

    IF v_estado IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La venta no existe';
    END IF;
    IF v_estado = 'cancelada' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La venta ya estaba cancelada';
    END IF;
    IF p_motivo IS NULL OR CHAR_LENGTH(TRIM(p_motivo)) < 5 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Indica el motivo de la cancelación (mínimo 5 caracteres)';
    END IF;

    START TRANSACTION;

    UPDATE ventas SET estado = 'cancelada' WHERE id_venta = p_id_venta;

    INSERT INTO auditoria (usuario_bd, tabla_afectada, accion, id_registro, detalle)
    VALUES (USER(), 'ventas', 'CANCELACION_MOTIVO', p_id_venta, TRIM(p_motivo));

    SELECT COALESCE(SUM(cantidad), 0) INTO p_unidades_devueltas
      FROM detalle_ventas WHERE id_venta = p_id_venta;

    COMMIT;
END$$
DELIMITER ;

-- P3. Registrar compra de insumos a un proveedor (queda 'pendiente')
DROP PROCEDURE IF EXISTS sp_registrar_compra;
DELIMITER $$
CREATE PROCEDURE sp_registrar_compra(
    IN  p_id_proveedor INT UNSIGNED,
    IN  p_id_usuario   INT UNSIGNED,
    IN  p_items        JSON,
    OUT p_id_compra    INT UNSIGNED,
    OUT p_folio        VARCHAR(20),
    OUT p_total        DECIMAL(12,2)
)
BEGIN
    DECLARE v_done      TINYINT DEFAULT 0;
    DECLARE v_id_insumo INT UNSIGNED;
    DECLARE v_cantidad  DECIMAL(12,2);
    DECLARE v_costo     DECIMAL(10,2);
    DECLARE v_prov      INT UNSIGNED;
    DECLARE v_subtotal  DECIMAL(12,2) DEFAULT 0;
    DECLARE v_iva       DECIMAL(12,2);
    DECLARE v_consec    INT UNSIGNED;
    DECLARE v_anio      CHAR(4);

    DECLARE cur_items CURSOR FOR
        SELECT jt.id_insumo, SUM(jt.cantidad)
          FROM JSON_TABLE(p_items, '$[*]' COLUMNS (
                   id_insumo INT           PATH '$.id_insumo',
                   cantidad  DECIMAL(12,2) PATH '$.cantidad')) AS jt
         GROUP BY jt.id_insumo
         ORDER BY jt.id_insumo;

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF p_items IS NULL OR JSON_TYPE(p_items) <> 'ARRAY' OR JSON_LENGTH(p_items) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La compra debe incluir al menos un insumo';
    END IF;
    IF EXISTS (SELECT 1 FROM JSON_TABLE(p_items, '$[*]' COLUMNS (
                   id_insumo INT           PATH '$.id_insumo',
                   cantidad  DECIMAL(12,2) PATH '$.cantidad')) AS x
                WHERE x.id_insumo IS NULL OR x.cantidad IS NULL OR x.cantidad <= 0) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cada línea necesita id_insumo y cantidad mayor a 0';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM proveedores WHERE id_proveedor = p_id_proveedor AND activo = 1) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Proveedor inexistente o inactivo';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM usuarios WHERE id_usuario = p_id_usuario AND activo = 1) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Usuario inexistente o inactivo';
    END IF;

    START TRANSACTION;

    SET v_anio = YEAR(CURDATE());
    SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(folio, '-', -1) AS UNSIGNED)), 0) + 1
      INTO v_consec
      FROM compras
     WHERE folio LIKE CONCAT('C-', v_anio, '-%')
       FOR UPDATE;
    SET p_folio = CONCAT('C-', v_anio, '-', LPAD(v_consec, 4, '0'));

    INSERT INTO compras (folio, id_proveedor, id_usuario, estado)
    VALUES (p_folio, p_id_proveedor, p_id_usuario, 'pendiente');
    SET p_id_compra = LAST_INSERT_ID();

    OPEN cur_items;
    loop_items: LOOP
        FETCH cur_items INTO v_id_insumo, v_cantidad;
        IF v_done = 1 THEN
            LEAVE loop_items;
        END IF;

        SET v_costo = (SELECT costo_unitario FROM insumos WHERE id_insumo = v_id_insumo AND activo = 1);
        SET v_prov  = (SELECT id_proveedor   FROM insumos WHERE id_insumo = v_id_insumo);

        IF v_costo IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Insumo inexistente o inactivo';
        END IF;
        -- Regla de negocio: solo se compra a cada proveedor lo que él surte.
        IF v_prov <> p_id_proveedor THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El insumo no pertenece a ese proveedor';
        END IF;

        INSERT INTO detalle_compras (id_compra, id_insumo, cantidad, precio_unitario, subtotal)
        VALUES (p_id_compra, v_id_insumo, v_cantidad, v_costo, v_cantidad * v_costo);

        SET v_subtotal = v_subtotal + (v_cantidad * v_costo);
    END LOOP loop_items;
    CLOSE cur_items;

    SET v_iva   = ROUND(v_subtotal * 0.16, 2);
    SET p_total = v_subtotal + v_iva;

    UPDATE compras SET subtotal = v_subtotal, iva = v_iva, total = p_total
     WHERE id_compra = p_id_compra;

    COMMIT;
END$$
DELIMITER ;

-- P4. Marcar una compra como recibida (el trigger suma el stock de insumos)
DROP PROCEDURE IF EXISTS sp_recibir_compra;
DELIMITER $$
CREATE PROCEDURE sp_recibir_compra(
    IN  p_id_compra INT UNSIGNED,
    OUT p_lineas    INT
)
BEGIN
    DECLARE v_estado VARCHAR(12);

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SET v_estado = (SELECT estado FROM compras WHERE id_compra = p_id_compra);
    IF v_estado IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La compra no existe';
    END IF;
    IF v_estado <> 'pendiente' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Solo se puede recibir una compra pendiente';
    END IF;

    START TRANSACTION;
    UPDATE compras SET estado = 'recibida' WHERE id_compra = p_id_compra;
    SELECT COUNT(*) INTO p_lineas FROM detalle_compras WHERE id_compra = p_id_compra;
    COMMIT;
END$$
DELIMITER ;

-- ============================================================
-- REPORTES
-- ============================================================

-- R1. Ventas por día (GROUP BY) + total del periodo (OUT)
DROP PROCEDURE IF EXISTS sp_reporte_ventas_dia;
DELIMITER $$
CREATE PROCEDURE sp_reporte_ventas_dia(
    IN  p_desde         DATE,
    IN  p_hasta         DATE,
    OUT p_total_periodo DECIMAL(14,2)
)
BEGIN
    IF p_desde IS NULL OR p_hasta IS NULL OR p_desde > p_hasta THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rango de fechas inválido';
    END IF;

    SELECT DATE(v.fecha_venta)       AS dia,
           COUNT(*)                  AS num_ventas,
           SUM(v.total)              AS total_vendido,
           ROUND(AVG(v.total), 2)    AS ticket_promedio
      FROM ventas v
     WHERE v.estado = 'completada'
       AND v.fecha_venta >= p_desde
       AND v.fecha_venta <  DATE_ADD(p_hasta, INTERVAL 1 DAY)
     GROUP BY DATE(v.fecha_venta)
     ORDER BY dia;

    SELECT COALESCE(SUM(total), 0) INTO p_total_periodo
      FROM ventas
     WHERE estado = 'completada'
       AND fecha_venta >= p_desde
       AND fecha_venta <  DATE_ADD(p_hasta, INTERVAL 1 DAY);
END$$
DELIMITER ;

-- R2. Productos más vendidos (JOIN de 5 tablas + GROUP BY)
DROP PROCEDURE IF EXISTS sp_top_productos;
DELIMITER $$
CREATE PROCEDURE sp_top_productos(
    IN p_desde  DATE,
    IN p_hasta  DATE,
    IN p_limite INT
)
BEGIN
    IF p_desde IS NULL OR p_hasta IS NULL OR p_desde > p_hasta THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rango de fechas inválido';
    END IF;
    IF p_limite IS NULL OR p_limite < 1 OR p_limite > 100 THEN
        SET p_limite = 10;
    END IF;

    SELECT p.sku, p.nombre AS producto, c.nombre AS categoria, a.nombre AS artesano,
           SUM(dv.cantidad) AS unidades, SUM(dv.subtotal) AS ingresos
      FROM detalle_ventas dv
      JOIN ventas     v ON v.id_venta     = dv.id_venta
      JOIN productos  p ON p.id_producto  = dv.id_producto
      JOIN categorias c ON c.id_categoria = p.id_categoria
      JOIN artesanos  a ON a.id_artesano  = p.id_artesano
     WHERE v.estado = 'completada'
       AND v.fecha_venta >= p_desde
       AND v.fecha_venta <  DATE_ADD(p_hasta, INTERVAL 1 DAY)
     GROUP BY p.id_producto, p.sku, p.nombre, c.nombre, a.nombre
     ORDER BY unidades DESC, ingresos DESC
     LIMIT p_limite;
END$$
DELIMITER ;

-- R3. Ventas por artesano (LEFT JOIN: aparecen también los que no vendieron)
DROP PROCEDURE IF EXISTS sp_ventas_por_artesano;
DELIMITER $$
CREATE PROCEDURE sp_ventas_por_artesano(
    IN p_desde DATE,
    IN p_hasta DATE
)
BEGIN
    IF p_desde IS NULL OR p_hasta IS NULL OR p_desde > p_hasta THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rango de fechas inválido';
    END IF;

    SELECT a.nombre AS artesano, m.nombre AS municipio,
           COALESCE(SUM(CASE WHEN v.id_venta IS NOT NULL THEN dv.cantidad END), 0) AS unidades,
           COALESCE(SUM(CASE WHEN v.id_venta IS NOT NULL THEN dv.subtotal END), 0) AS ingresos,
           COALESCE(SUM(CASE WHEN v.id_venta IS NOT NULL
                             THEN dv.cantidad * p.costo_produccion END), 0)        AS costo,
           COALESCE(SUM(CASE WHEN v.id_venta IS NOT NULL
                             THEN dv.subtotal - dv.cantidad * p.costo_produccion END), 0) AS utilidad
      FROM artesanos a
      JOIN municipios m          ON m.id_municipio = a.id_municipio
      LEFT JOIN productos p      ON p.id_artesano  = a.id_artesano
      LEFT JOIN detalle_ventas dv ON dv.id_producto = p.id_producto
      LEFT JOIN ventas v         ON v.id_venta = dv.id_venta
                                AND v.estado = 'completada'
                                AND v.fecha_venta >= p_desde
                                AND v.fecha_venta <  DATE_ADD(p_hasta, INTERVAL 1 DAY)
     GROUP BY a.id_artesano, a.nombre, m.nombre
     ORDER BY ingresos DESC;
END$$
DELIMITER ;

-- R4. Clientes sin compras en los últimos N días (LEFT JOIN + IS NULL)
DROP PROCEDURE IF EXISTS sp_clientes_sin_compras;
DELIMITER $$
CREATE PROCEDURE sp_clientes_sin_compras(
    IN p_dias INT
)
BEGIN
    IF p_dias IS NULL OR p_dias < 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Los días deben ser mayores a 0';
    END IF;

    SELECT c.id_cliente, CONCAT(c.nombre, ' ', c.apellido) AS cliente,
           c.telefono, m.nombre AS municipio, c.puntos_lealtad,
           (SELECT MAX(x.fecha_venta) FROM ventas x
             WHERE x.id_cliente = c.id_cliente AND x.estado = 'completada') AS ultima_compra
      FROM clientes c
      LEFT JOIN municipios m ON m.id_municipio = c.id_municipio
      LEFT JOIN ventas v     ON v.id_cliente = c.id_cliente
                            AND v.estado = 'completada'
                            AND v.fecha_venta >= DATE_SUB(NOW(), INTERVAL p_dias DAY)
     WHERE c.activo = 1 AND v.id_venta IS NULL
     ORDER BY c.puntos_lealtad DESC;
END$$
DELIMITER ;

-- R5. Generar alertas de stock bajo (dos CURSORES: productos e insumos)
-- El trigger avisa cuando el stock BAJA del mínimo; este proceso cubre lo que
-- ya estaba bajo mínimo (por ejemplo, los datos iniciales).
DROP PROCEDURE IF EXISTS sp_generar_alertas_stock;
DELIMITER $$
CREATE PROCEDURE sp_generar_alertas_stock(
    OUT p_generadas INT
)
BEGIN
    DECLARE v_done  TINYINT DEFAULT 0;
    DECLARE v_id    INT UNSIGNED;
    DECLARE v_stock DECIMAL(12,2);
    DECLARE v_min   DECIMAL(12,2);

    DECLARE cur_prod CURSOR FOR
        SELECT p.id_producto, p.stock, p.stock_minimo
          FROM productos p
         WHERE p.activo = 1 AND p.stock < p.stock_minimo
           AND NOT EXISTS (SELECT 1 FROM alertas_stock a
                            WHERE a.tipo_item = 'producto'
                              AND a.id_producto = p.id_producto AND a.atendida = 0);

    DECLARE cur_ins CURSOR FOR
        SELECT i.id_insumo, i.stock, i.stock_minimo
          FROM insumos i
         WHERE i.activo = 1 AND i.stock < i.stock_minimo
           AND NOT EXISTS (SELECT 1 FROM alertas_stock a
                            WHERE a.tipo_item = 'insumo'
                              AND a.id_insumo = i.id_insumo AND a.atendida = 0);

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SET p_generadas = 0;
    START TRANSACTION;

    OPEN cur_prod;
    loop_prod: LOOP
        FETCH cur_prod INTO v_id, v_stock, v_min;
        IF v_done = 1 THEN LEAVE loop_prod; END IF;
        INSERT INTO alertas_stock (tipo_item, id_producto, stock_actual, stock_minimo)
        VALUES ('producto', v_id, v_stock, v_min);
        SET p_generadas = p_generadas + 1;
    END LOOP loop_prod;
    CLOSE cur_prod;

    SET v_done = 0;
    OPEN cur_ins;
    loop_ins: LOOP
        FETCH cur_ins INTO v_id, v_stock, v_min;
        IF v_done = 1 THEN LEAVE loop_ins; END IF;
        INSERT INTO alertas_stock (tipo_item, id_insumo, stock_actual, stock_minimo)
        VALUES ('insumo', v_id, v_stock, v_min);
        SET p_generadas = p_generadas + 1;
    END LOOP loop_ins;
    CLOSE cur_ins;

    COMMIT;
END$$
DELIMITER ;

-- ============================================================
-- PERMISOS EXECUTE (mínimo privilegio)
-- ============================================================
GRANT EXECUTE ON aromaluz.* TO 'rol_admin';

GRANT EXECUTE ON PROCEDURE aromaluz.sp_registrar_venta TO 'rol_vendedor';
GRANT EXECUTE ON PROCEDURE aromaluz.sp_cancelar_venta  TO 'rol_vendedor';

GRANT EXECUTE ON PROCEDURE aromaluz.sp_reporte_ventas_dia   TO 'rol_auditor';
GRANT EXECUTE ON PROCEDURE aromaluz.sp_top_productos        TO 'rol_auditor';
GRANT EXECUTE ON PROCEDURE aromaluz.sp_ventas_por_artesano  TO 'rol_auditor';
GRANT EXECUTE ON PROCEDURE aromaluz.sp_clientes_sin_compras TO 'rol_auditor';

-- Endurecimiento: el vendedor ya no escribe directo en ventas, detalle ni
-- pagos; solo vende y cancela por medio de los procedimientos.
REVOKE INSERT ON aromaluz.ventas         FROM 'rol_vendedor';
REVOKE INSERT ON aromaluz.detalle_ventas FROM 'rol_vendedor';
REVOKE INSERT ON aromaluz.pagos          FROM 'rol_vendedor';
REVOKE UPDATE (estado) ON aromaluz.ventas FROM 'rol_vendedor';

FLUSH PRIVILEGES;

SELECT ROUTINE_NAME, ROUTINE_TYPE, SECURITY_TYPE, DEFINER
FROM information_schema.ROUTINES
WHERE ROUTINE_SCHEMA = 'aromaluz' ORDER BY ROUTINE_NAME;
