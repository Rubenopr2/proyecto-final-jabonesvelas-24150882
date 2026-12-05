# Pruebas de seguridad (Unidad 3)

Evidencia de que cada cuenta puede hacer lo que le toca y nada más. Para cada prueba: ejecuta el comando, pega aquí la captura o el resultado real y marca ✔/✘.
Conexión: `mysql -u <usuario> -p aromaluz` (contraseñas de laboratorio en `sql/03_users_roles.sql`). Los mensajes de error son los esperados, pueden variar ligeramente según la versión.

## Pruebas positivas (deben funcionar)
| # | Usuario | Comando | Resultado esperado | Real |
|---|---|---|---|---|
| P1 | `app_vendedor` | `CALL sp_registrar_venta(2, NULL, 'efectivo', NULL, 0, '[{"id_producto":1,"cantidad":1}]', @i, @f, @t); SELECT @f, @t;` | Venta creada y folio devuelto. El stock baja aunque el vendedor **no** tiene `UPDATE` sobre `productos` (el trigger corre como `trigger_runner`). | |
| P2 | `app_vendedor` | `SELECT sku, nombre, precio_venta FROM v_productos_venta LIMIT 3;` | 3 filas | |
| P3 | `app_admin` | `UPDATE productos SET precio_venta = 49 WHERE id_producto = 1;` luego `SELECT * FROM auditoria WHERE accion='UPDATE_PRECIO';` | Cambio aplicado y fila de auditoría creada | |
| P4 | `app_auditor` | `CALL sp_reporte_ventas_dia(CURDATE() - INTERVAL 30 DAY, CURDATE(), @t); SELECT @t;` | Reporte y total | |
| P5 | `app_login` | `SELECT id_usuario, username FROM usuarios WHERE username='admin';` y `UPDATE usuarios SET ultimo_login = NOW() WHERE id_usuario = 1;` | Ambas funcionan | |
| P6 | `backup_user` | `mysqldump -u backup_user -p --no-tablespaces --routines --triggers aromaluz > prueba.sql` | Archivo con tablas, triggers y procedimientos | |

## Pruebas negativas (deben fallar)
| # | Usuario | Comando | Error esperado | Real |
|---|---|---|---|---|
| N1 | `app_vendedor` | `UPDATE productos SET precio_venta = 1 WHERE id_producto = 1;` | `ERROR 1142: UPDATE command denied … for table 'productos'` | |
| N2 | `app_vendedor` | `SELECT costo_produccion FROM v_productos_venta;` | `ERROR 1054: Unknown column` (la vista oculta el costo) | |
| N3 | `app_vendedor` | `SELECT * FROM productos;` | `ERROR 1142: SELECT command denied` | |
| N4 | `app_vendedor` | `INSERT INTO ventas (folio, id_usuario) VALUES ('V-2026-9999', 2);` | `ERROR 1142: INSERT command denied` (solo puede vender con el procedimiento) | |
| N5 | `app_vendedor` | `CALL sp_registrar_compra(1, 1, '[{"id_insumo":1,"cantidad":1}]', @a, @b, @c);` | `ERROR 1370: execute command denied` | |
| N6 | `app_vendedor` | `SELECT * FROM usuarios;` | `ERROR 1142: SELECT command denied` (sí puede leer `v_usuarios_seguro`) | |
| N7 | `app_vendedor` | `SELECT * FROM auditoria;` | `ERROR 1142: SELECT command denied` | |
| N8 | `app_auditor` | `INSERT INTO categorias (nombre) VALUES ('X');` | `ERROR 1142: INSERT command denied` | |
| N9 | `app_auditor` | `SELECT password_hash FROM usuarios;` | `ERROR 1142: SELECT command denied` (solo ve la vista segura) | |
| N10 | `app_auditor` | `CALL sp_registrar_venta(2, NULL, 'efectivo', NULL, 0, '[{"id_producto":1,"cantidad":1}]', @a, @b, @c);` | `ERROR 1370: execute command denied` | |
| N11 | `app_login` | `UPDATE usuarios SET password_hash = 'x' WHERE id_usuario = 1;` | `ERROR 1143: UPDATE command denied … for column 'password_hash'` | |
| N12 | `app_login` | `SELECT * FROM ventas;` | `ERROR 1142: SELECT command denied` | |
| N13 | `backup_user` | `DELETE FROM ventas WHERE id_venta = 1;` | `ERROR 1142: DELETE command denied` | |
| N14 | `app_admin` | `DROP TABLE categorias;` | `ERROR 1142: DROP command denied` (el admin no tiene DDL) | |

## Pruebas de integridad y triggers (como `root`)
| # | Prueba | Resultado esperado |
|---|---|---|
| I1 | `INSERT INTO productos (sku,nombre,id_categoria,id_artesano,tipo,presentacion,costo_produccion,precio_venta) VALUES ('X-1','Malo',1,1,'jabon','Barra',100,50);` | `ERROR 3819` por `chk_productos_precio` (no se vende a pérdida) |
| I2 | Producto de tipo `jabon` con `tiempo_quemado = 10` | `ERROR 3819` por `chk_productos_quemado` |
| I3 | `INSERT INTO clientes (nombre,apellido,telefono) VALUES ('A','B','123');` | `ERROR 3819` por `chk_clientes_telefono` |
| I4 | `DELETE FROM productos WHERE id_producto = 1;` (ya vendido) | `ERROR 1451` (FK `RESTRICT`) |
| I5 | `CALL sp_registrar_venta(2,NULL,'efectivo',NULL,0,'[{"id_producto":16,"cantidad":99}]',@a,@b,@c);` | `Stock insuficiente de "Vela de café en lata". Disponible: …` y no queda venta a medias |
| I6 | `UPDATE ventas SET estado='completada' WHERE id_venta = 4;` (cancelada) | `Una venta cancelada no puede reactivarse` |
| I7 | `CALL sp_cancelar_venta(4, 'otra vez', @d);` | `La venta ya estaba cancelada` |
| I8 | `CALL sp_registrar_compra(2, 1, '[{"id_insumo":1,"cantidad":5}]', @a,@b,@c);` | `El insumo no pertenece a ese proveedor` |
| I9 | `DELETE FROM ventas WHERE id_venta = 5;` y `SELECT COUNT(*) FROM detalle_ventas WHERE id_venta = 5;` | 0 detalles (`ON DELETE CASCADE`). Recuerda que el stock **no** se devuelve al borrar: por eso las ventas se cancelan, no se eliminan. |
