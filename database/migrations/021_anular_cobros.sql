-- Migración 021: permite el estado 'anulado' en el historial de cobros (RF12).
USE `topgol_db`;

ALTER TABLE `pagos`
    MODIFY COLUMN `estado` ENUM('pendiente', 'en_revision', 'verificado', 'rechazado', 'anulado') NOT NULL DEFAULT 'verificado';
