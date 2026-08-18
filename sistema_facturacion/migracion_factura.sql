-- Migración: desglose ISV 15%/18% y pago en efectivo (cambio)
-- Ejecutar UNA vez en phpMyAdmin (o consola MySQL) antes de subir el código nuevo.

ALTER TABLE facturas
  ADD COLUMN gravado_15 DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER total,
  ADD COLUMN gravado_18 DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER gravado_15,
  ADD COLUMN impuesto_15 DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER gravado_18,
  ADD COLUMN impuesto_18 DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER impuesto_15,
  ADD COLUMN efectivo_recibido DECIMAL(10,2) NULL DEFAULT NULL AFTER impuesto_18,
  ADD COLUMN cambio DECIMAL(10,2) NULL DEFAULT NULL AFTER efectivo_recibido;
