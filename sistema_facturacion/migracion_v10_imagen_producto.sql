-- ============================================================
--  Migración v10 — Imagen de producto
--  Solo necesaria si tu base de datos fue creada ANTES de que
--  database.sql incluyera la columna imagen_url en productos.
--  Si es una instalación nueva desde database.sql, ya la tienes
--  y no necesitas correr este archivo.
-- ============================================================
USE sistema_facturacion;

ALTER TABLE productos
  ADD COLUMN IF NOT EXISTS imagen_url VARCHAR(255) DEFAULT '' AFTER impuesto;
