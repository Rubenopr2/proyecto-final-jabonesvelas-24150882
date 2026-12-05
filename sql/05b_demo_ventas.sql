SET NAMES utf8mb4;  -- el cliente envía UTF-8 aunque la terminal de Windows use otra codificación
-- ============================================================
-- AROMALUZ — Ventas de demostración (OPCIONAL)
-- Requiere: 01 a 05. Ejecutar como root.
-- Genera ventas usando sp_registrar_venta (los triggers descuentan stock),
-- las reparte en los últimos días y cancela una para ver la devolución.
-- ============================================================
USE aromaluz;

CALL sp_registrar_venta(2, 1,    'efectivo',      NULL,        0,    '[{"id_producto":1,"cantidad":2},{"id_producto":11,"cantidad":1}]', @id, @folio, @total);
CALL sp_registrar_venta(2, NULL, 'efectivo',      NULL,        0,    '[{"id_producto":3,"cantidad":3}]',                               @id, @folio, @total);
CALL sp_registrar_venta(3, 3,    'tarjeta',       'AUT-10021', 0,    '[{"id_producto":12,"cantidad":2},{"id_producto":15,"cantidad":2}]', @id, @folio, @total);
CALL sp_registrar_venta(3, 5,    'transferencia', 'TRF-55123', 20.00,'[{"id_producto":19,"cantidad":1},{"id_producto":5,"cantidad":2}]',  @id, @folio, @total);
CALL sp_registrar_venta(2, NULL, 'efectivo',      NULL,        0,    '[{"id_producto":10,"cantidad":4},{"id_producto":2,"cantidad":1}]', @id, @folio, @total);
CALL sp_registrar_venta(3, 6,    'tarjeta',       'AUT-10077', 0,    '[{"id_producto":14,"cantidad":1},{"id_producto":13,"cantidad":1}]', @id, @folio, @total);
CALL sp_registrar_venta(2, 9,    'efectivo',      NULL,        0,    '[{"id_producto":7,"cantidad":3},{"id_producto":8,"cantidad":1}]',  @id, @folio, @total);
CALL sp_registrar_venta(3, NULL, 'efectivo',      NULL,        0,    '[{"id_producto":20,"cantidad":2},{"id_producto":4,"cantidad":2}]', @id, @folio, @total);
CALL sp_registrar_venta(2, 1,    'tarjeta',       'AUT-10102', 0,    '[{"id_producto":16,"cantidad":2},{"id_producto":9,"cantidad":2}]', @id, @folio, @total);
CALL sp_registrar_venta(3, 12,   'efectivo',      NULL,        0,    '[{"id_producto":18,"cantidad":2},{"id_producto":17,"cantidad":1}]', @id, @folio, @total);

-- Repartir las ventas en el tiempo (una cada ~3 días hacia atrás)
UPDATE ventas SET fecha_venta = DATE_SUB(NOW(), INTERVAL (11 - id_venta) * 3 DAY);
UPDATE pagos p JOIN ventas v ON v.id_venta = p.id_venta SET p.fecha_pago = v.fecha_venta;

-- Cancelar la venta 4 (el stock regresa)
CALL sp_cancelar_venta(4, 'Cliente se arrepintió', @devueltas);
SELECT @devueltas AS unidades_devueltas;

-- Revisar efectos de los triggers
SELECT id_producto, sku, nombre, stock, stock_minimo FROM productos WHERE stock < stock_minimo;
SELECT * FROM alertas_stock;
SELECT accion, COUNT(*) AS eventos FROM auditoria GROUP BY accion;

-- ============================================================
-- PRUEBAS NEGATIVAS (cada una debe fallar con su mensaje; ejecútalas una por una)
-- ============================================================
-- Stock insuficiente:
--   CALL sp_registrar_venta(2, NULL, 'efectivo', NULL, 0, '[{"id_producto":16,"cantidad":99}]', @a,@b,@c);
-- Método de pago inválido:
--   CALL sp_registrar_venta(2, NULL, 'bitcoin', NULL, 0, '[{"id_producto":1,"cantidad":1}]', @a,@b,@c);
-- Reactivar una venta cancelada (trigger):
--   UPDATE ventas SET estado = 'completada' WHERE id_venta = 4;
-- Cancelar dos veces:
--   CALL sp_cancelar_venta(4, 'Prueba doble cancelación', @d);
-- Comprar un insumo a un proveedor que no lo surte:
--   CALL sp_registrar_compra(2, 1, '[{"id_insumo":1,"cantidad":5}]', @a,@b,@c);
-- Auditoría de precio (como root; cambia el precio y revisa auditoria):
--   UPDATE productos SET precio_venta = 49.00 WHERE id_producto = 1;
--   SELECT * FROM auditoria WHERE accion = 'UPDATE_PRECIO';
-- Flujo de compra completo:
--   CALL sp_registrar_compra(1, 1, '[{"id_insumo":1,"cantidad":5},{"id_insumo":2,"cantidad":2}]', @ic,@fc,@tc);
--   CALL sp_recibir_compra(@ic, @l);
--   SELECT id_insumo, nombre, stock FROM insumos WHERE id_insumo IN (1,2);

-- Reportes
CALL sp_reporte_ventas_dia(DATE_SUB(CURDATE(), INTERVAL 40 DAY), CURDATE(), @total_periodo);
SELECT @total_periodo AS total_periodo;
CALL sp_top_productos(DATE_SUB(CURDATE(), INTERVAL 40 DAY), CURDATE(), 5);
CALL sp_ventas_por_artesano(DATE_SUB(CURDATE(), INTERVAL 40 DAY), CURDATE());
CALL sp_clientes_sin_compras(30);
CALL sp_generar_alertas_stock(@generadas);
SELECT @generadas AS alertas_generadas;
