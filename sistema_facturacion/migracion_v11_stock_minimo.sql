-- ============================================================
--  Migración v11 — Stock mínimo configurable por producto
--  Antes la alerta de "stock bajo" del Dashboard usaba un umbral
--  fijo de 5 unidades para TODOS los productos. Ahora cada
--  producto puede tener su propio umbral (ej. 5 para laptops,
--  50 para Coca-Cola). Los productos existentes quedan en 5 para
--  no cambiar el comportamiento actual hasta que los ajustes.
--  Solo necesaria si tu base de datos fue creada ANTES de este
--  cambio. Si es instalación nueva desde database.sql, ya la
--  tienes y no necesitas correr este archivo.
-- ============================================================
USE sistema_facturacion;

ALTER TABLE productos
  ADD COLUMN IF NOT EXISTS stock_minimo INT NOT NULL DEFAULT 5
  COMMENT 'Umbral para la alerta de stock bajo del Dashboard' AFTER stock;
