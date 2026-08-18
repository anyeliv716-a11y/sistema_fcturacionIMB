-- Corrección: la columna unidad_medida_id ya existe en tu base de datos.
-- Solo falta (si aún no está) la llave foránea hacia unidades_medida.

ALTER TABLE factura_detalle
  ADD CONSTRAINT fk_detalle_unidad FOREIGN KEY (unidad_medida_id) REFERENCES unidades_medida(id);
