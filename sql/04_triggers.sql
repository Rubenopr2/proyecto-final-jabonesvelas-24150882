SET NAMES utf8mb4;  -- el cliente envía UTF-8 aunque la terminal de Windows use otra codificación
-- ============================================================
-- AROMALUZ — Triggers
-- Archivo: 04_triggers.sql
-- Requiere: 01, 02 y 03 ejecutados · EJECUTAR COMO root
-- Todos con DEFINER = 'trigger_runner'@'localhost': corren con los
-- privilegios mínimos de ese usuario, no con los de quien dispara el cambio.
-- USER() dentro del trigger devuelve al usuario que se conectó (app_vendedor,
-- app_admin...), por eso la auditoría sí distingue quién hizo qué.
-- ============================================================
USE aromaluz;

-- ============================================================
-- VENTAS
-- ============================================================

-- T1. BEFORE INSERT detalle_ventas: validaciones de negocio
DROP TRIGGER IF EXISTS tr_detalle_ventas_validar;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER tr_detalle_ventas_validar
BEFORE INSERT ON detalle_ventas
FOR EACH ROW
BEGIN
    DECLARE v_estado VARCHAR(12);
    DECLARE v_nombre VARCHAR(120);
    DECLARE v_stock  INT UNSIGNED;
    DECLARE v_precio DECIMAL(10,2);
    DECLARE v_activo TINYINT;
    DECLARE v_msg    VARCHAR(128);

    SET v_estado = (SELECT estado FROM ventas WHERE id_venta = NEW.id_venta);
    IF v_estado = 'cancelada' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No se pueden agregar productos a una venta cancelada';
    END IF;

    SELECT nombre, stock, precio_venta, activo
      INTO v_nombre, v_stock, v_precio, v_activo
      FROM productos WHERE id_producto = NEW.id_producto;

    IF v_activo = 0 THEN
        SET v_msg = CONCAT('Producto inactivo: ', LEFT(v_nombre, 60));
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    -- El precio histórico debe ser el vigente al momento de vender.
    IF NEW.precio_unitario <> v_precio THEN
        SET v_msg = CONCAT('Precio distinto al vigente para ', LEFT(v_nombre, 60));
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    IF v_stock < NEW.cantidad THEN
        SET v_msg = CONCAT('Stock insuficiente de "', LEFT(v_nombre, 60), '". Disponible: ', v_stock);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
END$$
DELIMITER ;

-- T2. AFTER INSERT detalle_ventas: descontar stock + auditar
DROP TRIGGER IF EXISTS tr_detalle_ventas_descontar;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER tr_detalle_ventas_descontar
AFTER INSERT ON detalle_ventas
FOR EACH ROW
BEGIN
    UPDATE productos SET stock = stock - NEW.cantidad
     WHERE id_producto = NEW.id_producto;

    INSERT INTO auditoria (usuario_bd, tabla_afectada, accion, id_registro, detalle)
    VALUES (USER(), 'productos', 'VENTA_STOCK', NEW.id_producto,
            CONCAT('Venta #', NEW.id_venta, ': -', NEW.cantidad, ' unidades'));
END$$
DELIMITER ;

-- T3. BEFORE UPDATE ventas: una venta cancelada no se reactiva
DROP TRIGGER IF EXISTS tr_ventas_validar_estado;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER tr_ventas_validar_estado
BEFORE UPDATE ON ventas
FOR EACH ROW
BEGIN
    IF OLD.estado = 'cancelada' AND NEW.estado <> 'cancelada' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Una venta cancelada no puede reactivarse';
    END IF;
END$$
DELIMITER ;

-- T4. AFTER UPDATE ventas: al cancelar, devolver el stock
-- (la subconsulta agrupa por producto: si un producto aparece en varias
--  líneas, un UPDATE...JOIN sin agrupar solo devolvería una de ellas)
DROP TRIGGER IF EXISTS tr_ventas_cancelar_devolver;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER tr_ventas_cancelar_devolver
AFTER UPDATE ON ventas
FOR EACH ROW
BEGIN
    IF OLD.estado <> 'cancelada' AND NEW.estado = 'cancelada' THEN
        UPDATE productos p
          JOIN (SELECT id_producto, SUM(cantidad) AS q
                  FROM detalle_ventas
                 WHERE id_venta = NEW.id_venta
                 GROUP BY id_producto) d ON d.id_producto = p.id_producto
           SET p.stock = p.stock + d.q;

        INSERT INTO auditoria (usuario_bd, tabla_afectada, accion, id_registro, detalle)
        VALUES (USER(), 'ventas', 'CANCELACION', NEW.id_venta,
                CONCAT('Venta ', NEW.folio, ' cancelada; stock devuelto'));
    END IF;
END$$
DELIMITER ;

-- ============================================================
-- COMPRAS (de insumos)
-- ============================================================

-- T5. BEFORE UPDATE compras: transiciones válidas y fecha de recepción
-- (se hace en BEFORE para poder usar SET NEW; un UPDATE sobre la misma
--  tabla desde un trigger AFTER provoca el error 1442)
DROP TRIGGER IF EXISTS tr_compras_validar_estado;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER tr_compras_validar_estado
BEFORE UPDATE ON compras
FOR EACH ROW
BEGIN
    IF OLD.estado = 'cancelada' AND NEW.estado <> 'cancelada' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Una compra cancelada no puede reactivarse';
    END IF;

    IF OLD.estado = 'recibida' AND NEW.estado = 'pendiente' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Una compra recibida no puede volver a pendiente';
    END IF;

    IF OLD.estado = 'pendiente' AND NEW.estado = 'recibida' THEN
        IF NOT EXISTS (SELECT 1 FROM detalle_compras WHERE id_compra = OLD.id_compra) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No se puede recibir una compra sin detalle';
        END IF;
        IF NEW.fecha_recepcion IS NULL THEN
            SET NEW.fecha_recepcion = NOW();
        END IF;
    END IF;

    -- Al cancelar una compra ya recibida hay que restar insumos: que alcancen.
    IF OLD.estado = 'recibida' AND NEW.estado = 'cancelada' THEN
        IF EXISTS (SELECT 1
                     FROM detalle_compras dc
                     JOIN insumos i ON i.id_insumo = dc.id_insumo
                    WHERE dc.id_compra = OLD.id_compra
                      AND i.stock < dc.cantidad) THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'No se puede cancelar: parte de los insumos ya se consumió';
        END IF;
    END IF;
END$$
DELIMITER ;

-- T6. AFTER UPDATE compras: sumar o restar stock de insumos
DROP TRIGGER IF EXISTS tr_compras_actualizar_stock;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER tr_compras_actualizar_stock
AFTER UPDATE ON compras
FOR EACH ROW
BEGIN
    IF OLD.estado = 'pendiente' AND NEW.estado = 'recibida' THEN
        UPDATE insumos i
          JOIN (SELECT id_insumo, SUM(cantidad) AS q
                  FROM detalle_compras WHERE id_compra = NEW.id_compra
                 GROUP BY id_insumo) d ON d.id_insumo = i.id_insumo
           SET i.stock = i.stock + d.q;

        INSERT INTO auditoria (usuario_bd, tabla_afectada, accion, id_registro, detalle)
        VALUES (USER(), 'compras', 'RECEPCION', NEW.id_compra,
                CONCAT('Compra ', NEW.folio, ' recibida; insumos incrementados'));

    ELSEIF OLD.estado = 'recibida' AND NEW.estado = 'cancelada' THEN
        UPDATE insumos i
          JOIN (SELECT id_insumo, SUM(cantidad) AS q
                  FROM detalle_compras WHERE id_compra = NEW.id_compra
                 GROUP BY id_insumo) d ON d.id_insumo = i.id_insumo
           SET i.stock = i.stock - d.q;

        INSERT INTO auditoria (usuario_bd, tabla_afectada, accion, id_registro, detalle)
        VALUES (USER(), 'compras', 'CANCELACION', NEW.id_compra,
                CONCAT('Compra ', NEW.folio, ' cancelada; insumos devueltos'));
    END IF;
END$$
DELIMITER ;

-- ============================================================
-- AUDITORÍA Y ALERTAS
-- ============================================================

-- T7. AFTER UPDATE productos: auditar precios y generar alerta de stock bajo
DROP TRIGGER IF EXISTS tr_productos_auditar_alertar;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER tr_productos_auditar_alertar
AFTER UPDATE ON productos
FOR EACH ROW
BEGIN
    IF NOT (OLD.precio_venta <=> NEW.precio_venta)
       OR NOT (OLD.costo_produccion <=> NEW.costo_produccion) THEN
        INSERT INTO auditoria (usuario_bd, tabla_afectada, accion, id_registro, detalle)
        VALUES (USER(), 'productos', 'UPDATE_PRECIO', NEW.id_producto,
                CONCAT(NEW.sku, ' | precio ', OLD.precio_venta, ' -> ', NEW.precio_venta,
                       ' | costo ', OLD.costo_produccion, ' -> ', NEW.costo_produccion));
    END IF;

    -- Solo cuando el stock baja y queda por debajo del mínimo, y sin duplicar alertas pendientes.
    IF NEW.stock < NEW.stock_minimo AND NEW.stock < OLD.stock THEN
        IF NOT EXISTS (SELECT 1 FROM alertas_stock
                        WHERE tipo_item = 'producto'
                          AND id_producto = NEW.id_producto AND atendida = 0) THEN
            INSERT INTO alertas_stock (tipo_item, id_producto, stock_actual, stock_minimo)
            VALUES ('producto', NEW.id_producto, NEW.stock, NEW.stock_minimo);
        END IF;
    END IF;
END$$
DELIMITER ;

-- T8. AFTER UPDATE insumos: alerta de stock bajo y auditoría de costo
DROP TRIGGER IF EXISTS tr_insumos_auditar_alertar;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER tr_insumos_auditar_alertar
AFTER UPDATE ON insumos
FOR EACH ROW
BEGIN
    IF NOT (OLD.costo_unitario <=> NEW.costo_unitario) THEN
        INSERT INTO auditoria (usuario_bd, tabla_afectada, accion, id_registro, detalle)
        VALUES (USER(), 'insumos', 'UPDATE_COSTO', NEW.id_insumo,
                CONCAT(NEW.nombre, ' | costo ', OLD.costo_unitario, ' -> ', NEW.costo_unitario));
    END IF;

    IF NEW.stock < NEW.stock_minimo AND NEW.stock < OLD.stock THEN
        IF NOT EXISTS (SELECT 1 FROM alertas_stock
                        WHERE tipo_item = 'insumo'
                          AND id_insumo = NEW.id_insumo AND atendida = 0) THEN
            INSERT INTO alertas_stock (tipo_item, id_insumo, stock_actual, stock_minimo)
            VALUES ('insumo', NEW.id_insumo, NEW.stock, NEW.stock_minimo);
        END IF;
    END IF;
END$$
DELIMITER ;

-- T9. AFTER UPDATE usuarios: auditar cambios de rol o de estado
DROP TRIGGER IF EXISTS tr_usuarios_auditar;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER tr_usuarios_auditar
AFTER UPDATE ON usuarios
FOR EACH ROW
BEGIN
    IF OLD.id_rol <> NEW.id_rol OR OLD.activo <> NEW.activo THEN
        INSERT INTO auditoria (usuario_bd, tabla_afectada, accion, id_registro, detalle)
        VALUES (USER(), 'usuarios', 'CAMBIO_ACCESO', NEW.id_usuario,
                CONCAT(NEW.username, ' | rol ', OLD.id_rol, ' -> ', NEW.id_rol,
                       ' | activo ', OLD.activo, ' -> ', NEW.activo));
    END IF;
END$$
DELIMITER ;

-- Verificación
SELECT TRIGGER_NAME, EVENT_MANIPULATION AS evento, ACTION_TIMING AS momento,
       EVENT_OBJECT_TABLE AS tabla, DEFINER
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = 'aromaluz'
ORDER BY EVENT_OBJECT_TABLE, ACTION_TIMING DESC;
