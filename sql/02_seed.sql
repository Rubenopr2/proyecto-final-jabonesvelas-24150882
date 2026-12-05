SET NAMES utf8mb4;  -- el cliente envía UTF-8 aunque la terminal de Windows use otra codificación
-- ============================================================
-- AROMALUZ — Datos iniciales (seed)
-- Archivo: 02_seed.sql
-- Requiere: 01_schema.sql ya ejecutado
-- ============================================================
-- NO incluye ventas, pagos, auditoría ni alertas: las generan el
-- punto de venta y los triggers (así se ve el trigger en acción).
-- Los password_hash son PLACEHOLDERS: ejecutar después
-- utilities/01_generate_password.php.
--   admin / admin123 · vendedor1 y vendedor2 / vende123 · auditor1 / audit123
-- ============================================================
USE aromaluz;
START TRANSACTION;

-- 1. MUNICIPIOS (ajusta la lista si tu estado es otro)
INSERT INTO municipios (nombre) VALUES
('Aguascalientes'),('Asientos'),('Calvillo'),('Cosío'),('El Llano'),
('Jesús María'),('Pabellón de Arteaga'),('Rincón de Romos'),
('San Francisco de los Romo'),('San José de Gracia'),('Tepezalá');

-- 2. ROLES
INSERT INTO roles (nombre, descripcion, nivel_acceso) VALUES
('admin',    'Administrador: catálogo, usuarios, compras y reportes', 10),
('vendedor', 'Vendedor de mostrador: cobra y registra clientes',        4),
('auditor',  'Auditor de solo lectura',                                 2);

-- 3. CATEGORÍAS
INSERT INTO categorias (nombre, descripcion) VALUES
('Jabones artesanales', 'Jabones en barra elaborados en frío o con base de glicerina'),
('Velas aromáticas',    'Velas de cera de soya con aroma'),
('Velas decorativas',   'Velas de columna, flotantes y de ambiente'),
('Sets de regalo',      'Combinaciones de jabones y velas');

-- 4. AROMAS
INSERT INTO aromas (nombre, familia, descripcion) VALUES
('Lavanda',           'floral',    'Relajante, clásico'),
('Vainilla',          'dulce',     'Cálido y suave'),
('Eucalipto',         'herbal',    'Fresco, despeja'),
('Coco',              'dulce',     'Tropical'),
('Naranja y canela',  'cítrico',   'Especiado y cítrico'),
('Sándalo',           'amaderado', 'Profundo y cálido'),
('Romero',            'herbal',    'Aromático y herbal'),
('Rosa',              'floral',    'Delicado'),
('Café',              'dulce',     'Tostado'),
('Limón',             'cítrico',   'Brillante y limpio');

-- 5. ARTESANOS
INSERT INTO artesanos (nombre, id_municipio, telefono, email, especialidad) VALUES
('Marisol Ramírez',  (SELECT id_municipio FROM municipios WHERE nombre='Aguascalientes'),   '4491000001', 'marisol@aromaluz.test', 'ambos'),
('Ernesto Villalobos',(SELECT id_municipio FROM municipios WHERE nombre='Jesús María'),     '4491000002', 'ernesto@aromaluz.test', 'velas'),
('Gabriela Ortega',  (SELECT id_municipio FROM municipios WHERE nombre='Calvillo'),         '4491000003', 'gabriela@aromaluz.test','jabones'),
('Rosa Elena Macías',(SELECT id_municipio FROM municipios WHERE nombre='Pabellón de Arteaga'),'4491000004','rosa@aromaluz.test',   'ambos'),
('Tomás Delgado',    (SELECT id_municipio FROM municipios WHERE nombre='Rincón de Romos'),  '4491000005', 'tomas@aromaluz.test',   'ambos');

-- 6. PROVEEDORES
INSERT INTO proveedores (nombre, id_municipio, contacto, telefono, email) VALUES
('Ceras y Bases del Centro', (SELECT id_municipio FROM municipios WHERE nombre='Aguascalientes'), 'Luis Herrera',   '4492000001', 'ventas@cerascentro.test'),
('Mechas y Colorantes MX',   (SELECT id_municipio FROM municipios WHERE nombre='Jesús María'),    'Patricia Núñez', '4492000002', 'contacto@mechasmx.test'),
('Aceites y Mantecas Naturales',(SELECT id_municipio FROM municipios WHERE nombre='San Francisco de los Romo'),'Raúl Esparza','4492000003','raul@aceitesnat.test'),
('Esencias del Valle',       (SELECT id_municipio FROM municipios WHERE nombre='Aguascalientes'), 'Daniela Soto',   '4492000004', 'daniela@esencias.test'),
('Envases y Etiquetas Local',(SELECT id_municipio FROM municipios WHERE nombre='Calvillo'),       'Jorge Camacho',  '4492000005', 'jorge@envases.test');

-- 7. USUARIOS (hashes PLACEHOLDER)
INSERT INTO usuarios (username, password_hash, nombre_completo, email, id_rol) VALUES
('admin',     '$2y$10$PLACEHOLDER_REPLACE_WITH_REAL_HASH_0000000000000000000000', 'Administrador General', 'admin@aromaluz.test',     1),
('vendedor1', '$2y$10$PLACEHOLDER_REPLACE_WITH_REAL_HASH_0000000000000000000001', 'Ana Gutiérrez',        'ana.gutierrez@aromaluz.test', 2),
('vendedor2', '$2y$10$PLACEHOLDER_REPLACE_WITH_REAL_HASH_0000000000000000000002', 'Luis Mendoza',         'luis.mendoza@aromaluz.test',  2),
('auditor1',  '$2y$10$PLACEHOLDER_REPLACE_WITH_REAL_HASH_0000000000000000000003', 'Laura Hernández',      'laura.hernandez@aromaluz.test',3);

-- 8. CLIENTES (nombres ficticios)
INSERT INTO clientes (nombre, apellido, email, telefono, id_municipio, puntos_lealtad) VALUES
('Sofía',    'Ramírez',  'sofia.ramirez@mail.test',  '4493000001', (SELECT id_municipio FROM municipios WHERE nombre='Aguascalientes'), 150),
('Diego',    'Torres',   'diego.torres@mail.test',   '4493000002', (SELECT id_municipio FROM municipios WHERE nombre='Aguascalientes'),  80),
('Valeria',  'Ortiz',    'valeria.ortiz@mail.test',  '4493000003', (SELECT id_municipio FROM municipios WHERE nombre='Jesús María'),    200),
('Mateo',    'Cruz',     NULL,                       '4493000004', (SELECT id_municipio FROM municipios WHERE nombre='Calvillo'),        40),
('Camila',   'Ruiz',     'camila.ruiz@mail.test',    '4493000005', (SELECT id_municipio FROM municipios WHERE nombre='Aguascalientes'), 250),
('Ana',      'García',   'ana.garcia@mail.test',     NULL,         (SELECT id_municipio FROM municipios WHERE nombre='Pabellón de Arteaga'),500),
('María',    'Martínez', 'maria.martinez@mail.test', '4493000007', (SELECT id_municipio FROM municipios WHERE nombre='Rincón de Romos'), 120),
('Carlos',   'Pérez',    NULL,                       '4493000008', NULL,                                                                  0),
('Laura',    'Hernández','laura.hdz@mail.test',      '4493000009', (SELECT id_municipio FROM municipios WHERE nombre='Aguascalientes'), 300),
('Valentina','Rojas',    'valentina.rojas@mail.test','4493000010', (SELECT id_municipio FROM municipios WHERE nombre='San José de Gracia'),70),
('Javier',   'Salas',    NULL,                       NULL,         (SELECT id_municipio FROM municipios WHERE nombre='Tepezalá'),         10),
('Renata',   'Luna',     'renata.luna@mail.test',    '4493000012', (SELECT id_municipio FROM municipios WHERE nombre='Cosío'),           60);

-- 9. PRODUCTOS (20). Categorías: 1 jabones, 2 velas arom., 3 velas decor., 4 sets
INSERT INTO productos
(sku, nombre, descripcion, id_categoria, id_aroma, id_artesano, tipo, presentacion, peso_gramos,
 ingredientes, tiempo_quemado, costo_produccion, precio_venta, stock, stock_minimo, es_vegano) VALUES
('JAB-001','Jabón de lavanda',        'Jabón en frío con flores de lavanda', 1, 1, 1,'jabon','Barra 100g',100,'Aceite de coco, manteca de karité, lavanda',NULL, 18.00, 45.00, 60,10,1),
('JAB-002','Jabón de avena y miel',   'Suave, para piel sensible',           1, 2, 1,'jabon','Barra 100g',100,'Avena, miel, aceite de oliva',        NULL, 20.00, 48.00, 45,10,0),
('JAB-003','Jabón de eucalipto',      'Refrescante',                         1, 3, 2,'jabon','Barra 100g',100,'Aceite de coco, eucalipto',          NULL, 17.00, 42.00, 50,10,1),
('JAB-004','Jabón de coco',           'Hidratante',                          1, 4, 2,'jabon','Barra 110g',110,'Aceite de coco, manteca de karité',  NULL, 19.00, 46.00, 40,10,1),
('JAB-005','Jabón de naranja y canela','Cítrico y especiado',                1, 5, 3,'jabon','Barra 100g',100,'Cáscara de naranja, canela',         NULL, 18.00, 45.00, 35,10,1),
('JAB-006','Jabón de carbón activado','Limpieza profunda',                   1,NULL,3,'jabon','Barra 100g',100,'Carbón activado, aceite de oliva',  NULL, 22.00, 55.00, 30,10,1),
('JAB-007','Jabón de romero y menta', 'Herbal',                              1, 7, 4,'jabon','Barra 100g',100,'Romero, menta, aceite de coco',      NULL, 18.00, 45.00,  8,10,1),
('JAB-008','Jabón de rosa y arcilla', 'Con leche de cabra',                  1, 8, 4,'jabon','Barra 100g',100,'Leche de cabra, arcilla rosa',       NULL, 23.00, 58.00, 28,10,0),
('JAB-009','Jabón exfoliante de café','Exfoliante suave',                    1, 9, 5,'jabon','Barra 110g',110,'Café molido, aceite de coco',        NULL, 21.00, 52.00, 25,10,1),
('JAB-010','Jabón de limón',          'Desengrasante suave',                 1,10, 5,'jabon','Barra 100g',100,'Limón, aceite de oliva',             NULL, 16.00, 40.00, 55,10,1),
('VEL-001','Vela de lavanda',         'Frasco de vidrio, cera de soya',      2, 1, 1,'vela','Frasco 200g',200,'Cera de soya, mecha de algodón',      40, 65.00,150.00, 24, 5,1),
('VEL-002','Vela de vainilla',        'Frasco de vidrio, cera de soya',      2, 2, 1,'vela','Frasco 200g',200,'Cera de soya, mecha de algodón',      40, 65.00,150.00, 30, 5,1),
('VEL-003','Vela de naranja y canela','Edición de temporada',                2, 5, 2,'vela','Frasco 200g',200,'Cera de soya, mecha de algodón',      40, 68.00,155.00, 18, 5,1),
('VEL-004','Vela de sándalo',         'Aroma amaderado',                     2, 6, 3,'vela','Frasco 200g',200,'Cera de soya, mecha de algodón',      45, 70.00,165.00, 12, 5,1),
('VEL-005','Vela de coco en lata',    'Lata metálica de viaje',              2, 4, 4,'vela','Lata 100g', 100,'Cera de soya, mecha de algodón',      20, 38.00, 95.00, 35, 5,1),
('VEL-006','Vela de café en lata',    'Lata metálica de viaje',              2, 9, 5,'vela','Lata 100g', 100,'Cera de soya, mecha de algodón',      20, 38.00, 95.00,  3, 5,1),
('VEL-007','Vela de columna',         'Decorativa sin aroma',                3,NULL,2,'vela','Columna 300g',300,'Cera de soya, colorante natural',   60, 75.00,180.00, 10, 3,1),
('VEL-008','Velas flotantes x6',      'Pack de 6 velas flotantes',           3,NULL,3,'vela','Pack x6',  120,'Cera de soya, colorante natural',       8, 40.00,110.00, 20, 5,1),
('SET-001','Set relajación',          'Jabón de lavanda + vela en lata',     4, 1, 1,'set', 'Caja regalo',250,'Jabón y vela de lavanda',           NULL,100.00,220.00, 15, 3,1),
('SET-002','Set de 3 jabones',        'Tres jabones surtidos',               4,NULL,4,'set', 'Pack x3',  300,'Jabones surtidos',                    NULL, 52.00,125.00, 20, 3,0);

-- 10. INSUMOS
INSERT INTO insumos (nombre, unidad_medida, stock, stock_minimo, costo_unitario, id_proveedor) VALUES
('Cera de soya',                 'kg',    25.00,  8.00,  85.00, 1),
('Base de glicerina',            'kg',    12.00,  5.00, 120.00, 1),
('Mecha de algodón',             'pieza',150.00, 50.00,   3.50, 2),
('Colorante natural',            'g',    300.00,100.00,   1.20, 2),
('Aceite de coco',               'l',      9.00,  3.00,  95.00, 3),
('Manteca de karité',            'kg',     4.00,  2.00, 210.00, 3),
('Aceite esencial de lavanda',   'ml',   400.00,150.00,   4.50, 4),
('Aceite esencial de eucalipto', 'ml',   250.00,150.00,   3.80, 4),
('Fragancia de vainilla',        'ml',   300.00,100.00,   2.50, 4),
('Frasco de vidrio 200ml',       'pieza', 80.00, 30.00,  18.00, 5),
('Lata metálica 100g',           'pieza', 60.00, 30.00,  12.00, 5),
('Etiqueta adhesiva',            'pieza',400.00,150.00,   0.80, 5);

-- 11. COMPRAS (totales se recalculan abajo desde los detalles)
INSERT INTO compras (folio, id_proveedor, id_usuario, fecha_compra, estado, fecha_recepcion) VALUES
('C-2026-0001',1,1,DATE_SUB(NOW(),INTERVAL 60 DAY),'recibida',DATE_SUB(NOW(),INTERVAL 58 DAY)),
('C-2026-0002',2,1,DATE_SUB(NOW(),INTERVAL 50 DAY),'recibida',DATE_SUB(NOW(),INTERVAL 48 DAY)),
('C-2026-0003',3,1,DATE_SUB(NOW(),INTERVAL 40 DAY),'recibida',DATE_SUB(NOW(),INTERVAL 38 DAY)),
('C-2026-0004',4,1,DATE_SUB(NOW(),INTERVAL 30 DAY),'recibida',DATE_SUB(NOW(),INTERVAL 28 DAY)),
('C-2026-0005',5,1,DATE_SUB(NOW(),INTERVAL 20 DAY),'recibida',DATE_SUB(NOW(),INTERVAL 18 DAY)),
('C-2026-0006',1,1,DATE_SUB(NOW(),INTERVAL  5 DAY),'pendiente',NULL);

INSERT INTO detalle_compras (id_compra, id_insumo, cantidad, precio_unitario, subtotal) VALUES
(1, 1, 20.00,  85.00, 20*85.00),
(1, 2, 10.00, 120.00, 10*120.00),
(2, 3,100.00,   3.50, 100*3.50),
(2, 4,200.00,   1.20, 200*1.20),
(3, 5,  6.00,  95.00, 6*95.00),
(3, 6,  3.00, 210.00, 3*210.00),
(4, 7,300.00,   4.50, 300*4.50),
(4, 8,200.00,   3.80, 200*3.80),
(4, 9,200.00,   2.50, 200*2.50),
(5,10, 60.00,  18.00, 60*18.00),
(5,11, 40.00,  12.00, 40*12.00),
(5,12,300.00,   0.80, 300*0.80),
(6, 1, 15.00,  85.00, 15*85.00),
(6, 3, 50.00,   3.50, 50*3.50);

UPDATE compras c
JOIN (SELECT id_compra, SUM(subtotal) AS s FROM detalle_compras GROUP BY id_compra) d
  ON d.id_compra = c.id_compra
SET c.subtotal = d.s,
    c.iva      = ROUND(d.s * 0.16, 2),
    c.total    = d.s + ROUND(d.s * 0.16, 2);

COMMIT;

-- Validación de conteos
SELECT 'municipios' t, COUNT(*) n FROM municipios UNION ALL
SELECT 'roles',COUNT(*) FROM roles UNION ALL
SELECT 'categorias',COUNT(*) FROM categorias UNION ALL
SELECT 'aromas',COUNT(*) FROM aromas UNION ALL
SELECT 'artesanos',COUNT(*) FROM artesanos UNION ALL
SELECT 'proveedores',COUNT(*) FROM proveedores UNION ALL
SELECT 'usuarios',COUNT(*) FROM usuarios UNION ALL
SELECT 'clientes',COUNT(*) FROM clientes UNION ALL
SELECT 'productos',COUNT(*) FROM productos UNION ALL
SELECT 'insumos',COUNT(*) FROM insumos UNION ALL
SELECT 'compras',COUNT(*) FROM compras UNION ALL
SELECT 'detalle_compras',COUNT(*) FROM detalle_compras UNION ALL
SELECT 'ventas',COUNT(*) FROM ventas;
