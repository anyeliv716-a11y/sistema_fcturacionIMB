-- Migración: presentación alterna de producto (ej. "Caja" además de "Unidad")
-- Ejecutar UNA vez en phpMyAdmin (o consola MySQL) antes de subir el código nuevo.
-- Requiere que ya exista la tabla unidades_medida (migracion_unidades.sql).
--
-- unidad_alt_id:       a qué unidad de unidades_medida corresponde la presentación
--                       alterna del producto (ej. "Caja"). NULL si el producto
--                       no tiene presentación alterna.
-- unidad_alt_cantidad: cuántas unidades base contiene esa presentación (ej. 24).
--                       El precio de la presentación se calcula automáticamente
--                       como precio_unitario * unidad_alt_cantidad al facturar;
--                       no se guarda un precio aparte. El stock del producto
--                       siempre se maneja en unidades base (una "Caja de 24"
--                       vendida descuenta 24 del stock).

ALTER TABLE productos
  ADD COLUMN unidad_alt_id INT NULL DEFAULT NULL AFTER unidad,
  ADD COLUMN unidad_alt_cantidad INT NULL DEFAULT NULL AFTER unidad_alt_id,
  ADD CONSTRAINT fk_producto_unidad_alt FOREIGN KEY (unidad_alt_id) REFERENCES unidades_medida(id);
