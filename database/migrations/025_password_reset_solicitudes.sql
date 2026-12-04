-- ====================================================================
-- TOP GOL - MIGRACIÓN 025: LÍMITE DE SOLICITUDES DE RECUPERACIÓN (RF19)
-- ====================================================================
-- Registra cada pedido de "Olvidé mi contraseña" (exista o no el correo)
-- con su IP, para limitar cuántos correos se pueden pedir por correo y por
-- IP en una ventana de tiempo y evitar el abuso del envío SMTP.
-- Los registros de más de 24 horas se borran solos en el siguiente pedido.
-- Límites en config/config.php (PASSWORD_RESET_MAX_POR_CORREO, ...).
-- Ejecutar una sola vez (después de la 018).
-- ====================================================================

CREATE TABLE IF NOT EXISTS `password_reset_solicitudes` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email`       VARCHAR(100) NOT NULL,
  `ip_address`  VARCHAR(45) DEFAULT NULL,
  `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pwsol_email` (`email`, `created_at`),
  KEY `idx_pwsol_ip`    (`ip_address`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
