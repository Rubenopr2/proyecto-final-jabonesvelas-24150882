SET NAMES utf8mb4;  -- el cliente envía UTF-8 aunque la terminal de Windows use otra codificación
-- ============================================================
-- AROMALUZ — Roles y usuarios de MySQL
-- Archivo: 03_users_roles.sql
-- Requiere: MySQL 8.0.20+ (roles + SHOW_ROUTINE) · EJECUTAR COMO root
-- ============================================================
-- MAPEO:
--   Persona        Rol app    Usuario MySQL    Rol MySQL
--   Administrador  admin      app_admin        rol_admin
--   Vendedor       vendedor   app_vendedor     rol_vendedor
--   Auditor        auditor    app_auditor      rol_auditor
--   Login          —          app_login        (privilegios directos)
--   Triggers       —          trigger_runner   (DEFINER de los triggers)
--   Respaldos      —          backup_user      (privilegios directos)
-- Los privilegios EXECUTE sobre procedimientos se otorgan al final de
-- 05_procedures.sql (cada procedimiento a quien corresponde).
-- Las contraseñas son de laboratorio: no usar en producción.
-- ============================================================

USE aromaluz;

-- ------------------------------------------------------------
-- 1. ROLES
-- ------------------------------------------------------------
DROP ROLE IF EXISTS 'rol_admin', 'rol_vendedor', 'rol_auditor';
CREATE ROLE 'rol_admin', 'rol_vendedor', 'rol_auditor';

-- ------------------------------------------------------------
-- 2. PRIVILEGIOS POR ROL
-- ------------------------------------------------------------

-- rol_admin: DML completo (EXECUTE se otorga en 05_procedures.sql). Sin DDL en el día a día.
GRANT SELECT, INSERT, UPDATE, DELETE, SHOW VIEW ON aromaluz.* TO 'rol_admin';

-- rol_vendedor: cobra y registra clientes. No toca precios ni stock.
GRANT SELECT ON aromaluz.categorias        TO 'rol_vendedor';
GRANT SELECT ON aromaluz.aromas            TO 'rol_vendedor';
GRANT SELECT ON aromaluz.artesanos         TO 'rol_vendedor';
GRANT SELECT ON aromaluz.municipios        TO 'rol_vendedor';
GRANT SELECT ON aromaluz.v_productos_venta TO 'rol_vendedor';  -- sin costo_produccion
GRANT SELECT ON aromaluz.v_usuarios_seguro TO 'rol_vendedor';  -- sin password_hash
GRANT SELECT, INSERT, UPDATE ON aromaluz.clientes TO 'rol_vendedor';
GRANT SELECT, INSERT ON aromaluz.ventas          TO 'rol_vendedor';
GRANT UPDATE (estado) ON aromaluz.ventas         TO 'rol_vendedor';  -- cancelar venta
GRANT SELECT, INSERT ON aromaluz.detalle_ventas  TO 'rol_vendedor';
GRANT SELECT, INSERT ON aromaluz.pagos           TO 'rol_vendedor';

-- rol_auditor: solo lectura, sin ver password_hash.
GRANT SELECT ON aromaluz.municipios       TO 'rol_auditor';
GRANT SELECT ON aromaluz.roles            TO 'rol_auditor';
GRANT SELECT ON aromaluz.categorias       TO 'rol_auditor';
GRANT SELECT ON aromaluz.aromas           TO 'rol_auditor';
GRANT SELECT ON aromaluz.artesanos        TO 'rol_auditor';
GRANT SELECT ON aromaluz.proveedores      TO 'rol_auditor';
GRANT SELECT ON aromaluz.clientes         TO 'rol_auditor';
GRANT SELECT ON aromaluz.productos        TO 'rol_auditor';
GRANT SELECT ON aromaluz.insumos          TO 'rol_auditor';
GRANT SELECT ON aromaluz.ventas           TO 'rol_auditor';
GRANT SELECT ON aromaluz.detalle_ventas   TO 'rol_auditor';
GRANT SELECT ON aromaluz.pagos            TO 'rol_auditor';
GRANT SELECT ON aromaluz.compras          TO 'rol_auditor';
GRANT SELECT ON aromaluz.detalle_compras  TO 'rol_auditor';
GRANT SELECT ON aromaluz.auditoria        TO 'rol_auditor';
GRANT SELECT ON aromaluz.alertas_stock    TO 'rol_auditor';
GRANT SELECT ON aromaluz.v_usuarios_seguro TO 'rol_auditor';

-- ------------------------------------------------------------
-- 3. USUARIOS DE CONEXIÓN (siempre @localhost)
-- ------------------------------------------------------------
DROP USER IF EXISTS 'app_admin'@'localhost', 'app_vendedor'@'localhost',
                    'app_auditor'@'localhost', 'app_login'@'localhost',
                    'trigger_runner'@'localhost', 'backup_user'@'localhost';

CREATE USER 'app_admin'@'localhost'    IDENTIFIED BY 'Admin_Aromaluz#2026!';
CREATE USER 'app_vendedor'@'localhost' IDENTIFIED BY 'Vende_Aromaluz#2026!';
CREATE USER 'app_auditor'@'localhost'  IDENTIFIED BY 'Audit_Aromaluz#2026!';
CREATE USER 'app_login'@'localhost'    IDENTIFIED BY 'Login_Aromaluz#2026!';
CREATE USER 'trigger_runner'@'localhost' IDENTIFIED BY 'Trig_Aromaluz#2026!';
CREATE USER 'backup_user'@'localhost'  IDENTIFIED BY 'Backup_Aromaluz#2026!';

-- ------------------------------------------------------------
-- 4. ASIGNAR ROLES Y ACTIVARLOS POR DEFECTO
-- ------------------------------------------------------------
GRANT 'rol_admin'    TO 'app_admin'@'localhost';
GRANT 'rol_vendedor' TO 'app_vendedor'@'localhost';
GRANT 'rol_auditor'  TO 'app_auditor'@'localhost';

SET DEFAULT ROLE 'rol_admin'    TO 'app_admin'@'localhost';
SET DEFAULT ROLE 'rol_vendedor' TO 'app_vendedor'@'localhost';
SET DEFAULT ROLE 'rol_auditor'  TO 'app_auditor'@'localhost';

-- ------------------------------------------------------------
-- 5. app_login: solo autenticación
-- ------------------------------------------------------------
GRANT SELECT ON aromaluz.usuarios TO 'app_login'@'localhost';
GRANT SELECT ON aromaluz.roles    TO 'app_login'@'localhost';
GRANT UPDATE (ultimo_login) ON aromaluz.usuarios TO 'app_login'@'localhost';

-- ------------------------------------------------------------
-- 6. trigger_runner: DEFINER de los triggers (nadie se conecta con él)
-- Permisos mínimos: leer todo, modificar stock/estado y escribir bitácora.
-- ------------------------------------------------------------
GRANT SELECT ON aromaluz.* TO 'trigger_runner'@'localhost';
GRANT UPDATE ON aromaluz.productos TO 'trigger_runner'@'localhost';
GRANT UPDATE ON aromaluz.insumos   TO 'trigger_runner'@'localhost';
GRANT INSERT ON aromaluz.auditoria     TO 'trigger_runner'@'localhost';
GRANT INSERT ON aromaluz.alertas_stock TO 'trigger_runner'@'localhost';
GRANT TRIGGER ON aromaluz.* TO 'trigger_runner'@'localhost';

-- ------------------------------------------------------------
-- 7. backup_user: lo que necesita mysqldump, sin escritura
-- PROCESS y SHOW_ROUTINE son globales (no se pueden dar ON aromaluz.*);
-- por eso el script usa mysqldump --no-tablespaces y aquí va SHOW_ROUTINE.
-- ------------------------------------------------------------
GRANT SELECT, LOCK TABLES, SHOW VIEW, EVENT, TRIGGER ON aromaluz.* TO 'backup_user'@'localhost';
GRANT SHOW_ROUTINE ON *.* TO 'backup_user'@'localhost';

FLUSH PRIVILEGES;

-- ------------------------------------------------------------
-- 8. VERIFICACIÓN
-- ------------------------------------------------------------
SELECT user, host, account_locked FROM mysql.user
WHERE user LIKE 'app\_%' OR user IN ('trigger_runner','backup_user') ORDER BY user;

SELECT FROM_USER AS rol, TO_USER AS usuario FROM mysql.role_edges ORDER BY usuario;

SHOW GRANTS FOR 'app_vendedor'@'localhost' USING 'rol_vendedor';
SHOW GRANTS FOR 'app_auditor'@'localhost'  USING 'rol_auditor';
SHOW GRANTS FOR 'trigger_runner'@'localhost';
