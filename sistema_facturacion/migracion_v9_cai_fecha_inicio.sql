-- ============================================================
--  MIGRACION v9 — Fecha de inicio de vigencia del CAI
--  Ejecutar UNA sola vez. No borra datos existentes.
--  phpMyAdmin -> selecciona "sistema_facturacion" -> pestaña
--  "SQL" -> pega esto -> Continuar.
-- ============================================================
USE sistema_facturacion;

ALTER TABLE cai ADD COLUMN fecha_inicio DATE NULL DEFAULT NULL AFTER rango_fin;

-- Para los CAI que ya tengas registrados, deja fecha_inicio en la
-- fecha en que se crearon (created_at) para que no queden bloqueados.
UPDATE cai SET fecha_inicio = DATE(created_at) WHERE fecha_inicio IS NULL;

-- El correlativo ahora puede reiniciarse (regla de negocio pedida),
-- asi que el numero de factura ya no puede ser UNIQUE: si dos facturas
-- de ciclos distintos coinciden en numero, la restriccion UNIQUE
-- bloquearia el guardado. Se reemplaza por un indice normal (busquedas
-- siguen siendo rapidas, solo deja de exigir que el valor sea distinto).
ALTER TABLE facturas DROP INDEX numero;
ALTER TABLE facturas ADD INDEX idx_numero (numero);
