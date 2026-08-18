-- ============================================================
--  MIGRACION v6 — Ejecutar UNA sola vez sobre una base de datos
--  ya existente (que fue creada con una version anterior de
--  database.sql). NO borra facturas ni productos existentes.
--  Importar en phpMyAdmin -> pestaña "SQL" -> pegar y ejecutar.
-- ============================================================
USE sistema_facturacion;

-- 1) Costo de producto (para margen de ganancia) -------------
ALTER TABLE productos
  ADD COLUMN IF NOT EXISTS costo DECIMAL(10,2) NOT NULL DEFAULT 0.00
  COMMENT 'Costo de adquisicion, para calcular margen' AFTER precio;

-- 2) Tabla CAI (requisito fiscal SAR) -------------------------
CREATE TABLE IF NOT EXISTS cai (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cai VARCHAR(40) NOT NULL,
  establecimiento VARCHAR(3) NOT NULL DEFAULT '001',
  punto_emision VARCHAR(3) NOT NULL DEFAULT '001',
  tipo_documento VARCHAR(2) NOT NULL DEFAULT '01',
  rango_inicio BIGINT NOT NULL,
  rango_fin BIGINT NOT NULL,
  correlativo_actual BIGINT NOT NULL DEFAULT 0,
  fecha_limite DATE NOT NULL,
  activo TINYINT(1) DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
INSERT IGNORE INTO cai (id,cai,establecimiento,punto_emision,tipo_documento,rango_inicio,rango_fin,correlativo_actual,fecha_limite,activo) VALUES
  (1,'0000-0000-000000-0000000-00000-0','001','001','01',1,50000,0,'2020-01-01',0);

-- 3) Trazabilidad de vendedor y CAI en facturas ---------------
ALTER TABLE facturas
  ADD COLUMN IF NOT EXISTS usuario_id INT NULL AFTER cliente_id,
  ADD COLUMN IF NOT EXISTS cai_id INT NULL AFTER usuario_id,
  ADD COLUMN IF NOT EXISTS correlativo BIGINT NULL AFTER cai_id,
  ADD COLUMN IF NOT EXISTS anulado_por INT NULL,
  ADD COLUMN IF NOT EXISTS anulado_motivo VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS anulado_at DATETIME NULL;

-- Agregar llaves foraneas solo si no existen ya (ignorar error si ya existen)
ALTER TABLE facturas ADD CONSTRAINT fk_facturas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id);
ALTER TABLE facturas ADD CONSTRAINT fk_facturas_cai FOREIGN KEY (cai_id) REFERENCES cai(id);

-- 4) Auditoria de operaciones ----------------------------------
CREATE TABLE IF NOT EXISTS auditoria (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT NULL, accion VARCHAR(60) NOT NULL,
  referencia VARCHAR(60) DEFAULT '',
  detalle VARCHAR(500) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB;

-- 5) Numero de factura mas largo (formato SAR 000-001-01-########)
ALTER TABLE facturas MODIFY numero VARCHAR(30) NOT NULL;

-- ============================================================
--  IMPORTANTE: despues de correr esto, ve a la pestaña
--  "Config. Fiscal (CAI)" como Administrador y registra el CAI
--  REAL que te dio la SAR (el de ejemplo viene desactivado).
-- ============================================================
