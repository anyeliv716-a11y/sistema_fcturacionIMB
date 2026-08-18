-- ============================================================
--  CONTASYS BONILLA - BASE DE DATOS COMPLETA
--  Importar en phpMyAdmin
-- ============================================================
CREATE DATABASE IF NOT EXISTS sistema_facturacion CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sistema_facturacion;

CREATE TABLE IF NOT EXISTS empresa (
  id INT AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(150) NOT NULL,
  rtn VARCHAR(20) DEFAULT '', direccion VARCHAR(255) DEFAULT '',
  telefono VARCHAR(30) DEFAULT '', correo VARCHAR(100) DEFAULT '',
  logo_url VARCHAR(255) DEFAULT '', moneda VARCHAR(10) DEFAULT 'HNL',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
INSERT INTO empresa (nombre,rtn,direccion,telefono,correo,moneda)
VALUES ('Instituto Manuel Bonilla','0501-1990-00001','Col. Centro, La Ceiba, Atlantida','+504 2440-0000','info@bonilla.edu.hn','HNL');

CREATE TABLE IF NOT EXISTS categorias (id INT AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(80) NOT NULL UNIQUE) ENGINE=InnoDB;
INSERT IGNORE INTO categorias (nombre) VALUES ('General'),('Electronica'),('Alimentos'),('Ropa'),('Ferreteria'),('Servicios');

CREATE TABLE IF NOT EXISTS productos (
  id INT AUTO_INCREMENT PRIMARY KEY, codigo VARCHAR(50) NOT NULL UNIQUE,
  nombre VARCHAR(150) NOT NULL, descripcion TEXT,
  categoria_id INT NOT NULL DEFAULT 1, precio DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  costo DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Costo de adquisicion, para calcular margen',
  stock INT NOT NULL DEFAULT 0,
  stock_minimo INT NOT NULL DEFAULT 5 COMMENT 'Umbral para la alerta de stock bajo del Dashboard',
  unidad VARCHAR(20) DEFAULT 'unidad',
  unidad_alt_id INT NULL DEFAULT NULL COMMENT 'Presentacion alterna, ej. Caja (ver unidades_medida)',
  unidad_alt_cantidad INT NULL DEFAULT NULL COMMENT 'Cuantas unidades base contiene la presentacion alterna',
  impuesto DECIMAL(5,2) NOT NULL DEFAULT 15.00, imagen_url VARCHAR(255) DEFAULT '',
  activo TINYINT(1) DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (categoria_id) REFERENCES categorias(id)
) ENGINE=InnoDB;
INSERT IGNORE INTO productos (codigo,nombre,descripcion,categoria_id,precio,costo,stock,unidad,impuesto) VALUES
  ('7501000111171','Laptop Dell Inspiron 15','Intel Core i5, 8GB RAM, 256GB SSD',2,12500.00,9800.00,10,'unidad',15.00),
  ('7501000222282','Mouse Inalambrico Logitech','Mouse ergonomico 1000 DPI',2,350.00,210.00,50,'unidad',15.00),
  ('7501000333393','Coca-Cola 600ml','Bebida gaseosa 600ml',3,25.00,15.00,200,'botella',15.00),
  ('7501000444404','Camiseta Polo XL','Camiseta 100% algodon talla XL',4,280.00,160.00,30,'unidad',15.00),
  ('7501000555515','Martillo 16 oz','Martillo de carpintero 16 oz',5,180.00,110.00,25,'unidad',15.00),
  ('SRV-001','Soporte Tecnico / hora','Servicio de soporte tecnico',6,500.00,0.00,9999,'hora',15.00);

-- ------------------------------------------------------------
--  Ofertas / Promociones sobre productos
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ofertas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  producto_id INT NOT NULL,
  nombre VARCHAR(150) NOT NULL,
  tipo ENUM('porcentaje','monto','precio_especial') NOT NULL DEFAULT 'porcentaje',
  valor DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  fecha_inicio DATE NOT NULL,
  fecha_fin DATE NOT NULL,
  activo TINYINT(1) DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (producto_id) REFERENCES productos(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS clientes (
  id INT AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(150) NOT NULL,
  identidad VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'Numero de identidad — obligatorio',
  rtn VARCHAR(20) DEFAULT '' COMMENT 'RTN — opcional',
  telefono VARCHAR(30) DEFAULT '', correo VARCHAR(100) DEFAULT '',
  direccion VARCHAR(255) DEFAULT '', activo TINYINT(1) DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
INSERT IGNORE INTO clientes (nombre,identidad,rtn,telefono,correo,direccion) VALUES
  ('Consumidor Final','0000-0000-00000','','','',''),
  ('Juan Carlos Lopez','0501-1985-12345','','+504 9999-1111','jlopez@correo.com','Col. Toronjal, La Ceiba'),
  ('Empresa XYZ S.A.','0501-2000-99999','0501-2000-99999','+504 2440-8888','compras@xyz.com','Zona Industrial, San Pedro Sula');

-- ------------------------------------------------------------
--  Usuarios del sistema (ADMIN / CAJERO) — debe existir antes
--  de facturas y auditoria, que referencian usuarios(id).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuarios (
  id INT AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(100) NOT NULL,
  identidad VARCHAR(20) DEFAULT '', telefono VARCHAR(20) DEFAULT '',
  correo VARCHAR(100) DEFAULT '', direccion VARCHAR(255) DEFAULT '',
  usuario VARCHAR(50) NOT NULL UNIQUE, password VARCHAR(255) NOT NULL,
  rol ENUM('admin','cajero','bodega') DEFAULT 'cajero',
  activo TINYINT(1) DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
INSERT IGNORE INTO usuarios (nombre,identidad,telefono,correo,usuario,password,rol) VALUES
  ('Administrador','0801-1990-12345','9999-0000','admin@empresa.com','admin',SHA2('admin123',256),'admin'),
  ('Cajero Demo','0801-1995-67890','9999-1111','cajero@empresa.com','cajero',SHA2('cajero123',256),'cajero');

-- ------------------------------------------------------------
--  CAI (Codigo de Autorizacion de Impresion) — SAR Honduras
--  Cada rango autorizado tiene fecha limite de emision y un
--  correlativo que solo avanza hacia adelante (nunca retrocede).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cai (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cai VARCHAR(40) NOT NULL COMMENT 'Codigo CAI otorgado por la SAR, ej: 1A2B3C-...',
  establecimiento VARCHAR(3) NOT NULL DEFAULT '001',
  punto_emision VARCHAR(3) NOT NULL DEFAULT '001',
  tipo_documento VARCHAR(2) NOT NULL DEFAULT '01' COMMENT '01=Factura',
  rango_inicio BIGINT NOT NULL,
  rango_fin BIGINT NOT NULL,
  fecha_inicio DATE NULL DEFAULT NULL COMMENT 'Fecha desde la que este rango puede usarse',
  correlativo_actual BIGINT NOT NULL DEFAULT 0 COMMENT 'Ultimo numero emitido dentro del rango',
  fecha_limite DATE NOT NULL COMMENT 'Fecha limite de emision autorizada por la SAR',
  activo TINYINT(1) DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
-- CAI de ejemplo, vencido a proposito: debe reemplazarse por el CAI real antes de emitir facturas.
INSERT IGNORE INTO cai (id,cai,establecimiento,punto_emision,tipo_documento,rango_inicio,rango_fin,fecha_inicio,correlativo_actual,fecha_limite,activo) VALUES
  (1,'0000-0000-000000-0000000-00000-0','001','001','01',1,50000,'2020-01-01',0,'2020-01-01',0);

CREATE TABLE IF NOT EXISTS facturas (
  id INT AUTO_INCREMENT PRIMARY KEY, numero VARCHAR(30) NOT NULL,
  cliente_id INT NOT NULL DEFAULT 1, fecha DATE NOT NULL,
  usuario_id INT NULL COMMENT 'Vendedor/cajero que emitio la factura',
  cai_id INT NULL COMMENT 'Rango CAI bajo el cual se emitio',
  correlativo BIGINT NULL COMMENT 'Numero correlativo dentro del rango CAI',
  subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  descuento DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  impuesto_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  metodo_pago ENUM('efectivo','tarjeta','transferencia','credito') DEFAULT 'efectivo',
  estado ENUM('borrador','emitida','anulada') DEFAULT 'emitida',
  anulado_por INT NULL, anulado_motivo VARCHAR(255) NULL, anulado_at DATETIME NULL,
  notas TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (cliente_id) REFERENCES clientes(id),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
  FOREIGN KEY (cai_id) REFERENCES cai(id),
  KEY idx_numero (numero)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS factura_detalle (
  id INT AUTO_INCREMENT PRIMARY KEY, factura_id INT NOT NULL, producto_id INT NOT NULL,
  cantidad INT NOT NULL DEFAULT 1, precio_unit DECIMAL(10,2) NOT NULL,
  descuento DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  impuesto DECIMAL(5,2) NOT NULL DEFAULT 15.00,
  subtotal DECIMAL(10,2) NOT NULL,
  FOREIGN KEY (factura_id) REFERENCES facturas(id) ON DELETE CASCADE,
  FOREIGN KEY (producto_id) REFERENCES productos(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
--  Auditoria de operaciones — trazabilidad obligatoria de
--  anulaciones y otros eventos sensibles (pestaña Operaciones).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS auditoria (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT NULL, accion VARCHAR(60) NOT NULL,
  referencia VARCHAR(60) DEFAULT '' COMMENT 'Ej: numero de factura afectada',
  detalle VARCHAR(500) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB;
