-- ====================================================================
-- TOP GOL - MIGRACIÓN 024: COSTO UNITARIO DE PRODUCTOS (RF18)
-- ====================================================================
-- Costo de compra por unidad (opcional). Permite comparar la valorización
-- del inventario a COSTO con la valorización a precio de venta (PVP).
-- NULL = costo no registrado (ese producto no entra en la valorización a costo).
-- Ejecutar una sola vez.
-- ====================================================================

ALTER TABLE `productos`
  ADD COLUMN `costo` DECIMAL(10,2) DEFAULT NULL AFTER `precio`;
