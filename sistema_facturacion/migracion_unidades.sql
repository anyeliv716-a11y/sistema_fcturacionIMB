-- Migración: unidades de medida (unidad, caja, paquete, etc.)
-- Ejecutar UNA vez en phpMyAdmin (o consola MySQL) antes de subir el código nuevo.
-- La unidad es solo informativa: no afecta el cálculo del precio/total.

CREATE TABLE IF NOT EXISTS unidades_medida (
  id     INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(40) NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_unidad_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO unidades_medida (nombre) VALUES
  ('Unidad'), ('Caja'), ('Paquete'), ('Docena'), ('Libra'), ('Bolsa')
ON DUPLICATE KEY UPDATE nombre = nombre;

-- Guarda qué unidad se eligió en cada línea de factura (referencia, no obligatoria)
ALTER TABLE factura_detalle
  ADD COLUMN unidad_medida_id INT NULL DEFAULT NULL AFTER producto_id,
  ADD CONSTRAINT fk_detalle_unidad FOREIGN KEY (unidad_medida_id) REFERENCES unidades_medida(id);
