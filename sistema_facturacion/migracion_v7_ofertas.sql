-- ============================================================
--  MIGRACION v7 — Ofertas / Promociones
--  Ejecutar UNA sola vez. No borra datos existentes.
--  phpMyAdmin -> selecciona "sistema_facturacion" -> pestaña
--  "SQL" -> pega esto -> Continuar.
-- ============================================================
USE sistema_facturacion;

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
