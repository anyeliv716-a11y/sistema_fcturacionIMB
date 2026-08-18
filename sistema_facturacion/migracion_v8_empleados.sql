-- ============================================================
--  MIGRACION v8 — Ficha de empleados (identidad, telefono, etc.)
--  Ejecutar UNA sola vez. No borra datos existentes.
--  phpMyAdmin -> selecciona "sistema_facturacion" -> pestaña
--  "SQL" -> pega esto -> Continuar.
-- ============================================================
USE sistema_facturacion;

ALTER TABLE usuarios ADD COLUMN identidad VARCHAR(20) DEFAULT '' AFTER nombre;
ALTER TABLE usuarios ADD COLUMN telefono VARCHAR(20) DEFAULT '' AFTER identidad;
ALTER TABLE usuarios ADD COLUMN correo VARCHAR(100) DEFAULT '' AFTER telefono;
ALTER TABLE usuarios ADD COLUMN direccion VARCHAR(255) DEFAULT '' AFTER correo;
