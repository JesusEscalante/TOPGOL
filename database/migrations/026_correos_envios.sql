-- ====================================================================
-- TOP GOL - MIGRACIÓN 026: BITÁCORA DE ENVÍOS DE CORREO (RF20)
-- ====================================================================
-- Guarda el resultado de cada correo al cliente:
--   enviado    = el servidor de correo lo aceptó
--   fallido    = hubo error (se guarda el motivo y se puede reintentar)
--   registrado = no hay servidor de correo configurado (modo desarrollo /
--                driver log): solo quedó en storage/logs/emails.log
-- Los correos de recuperación de contraseña NO guardan su contenido (llevan
-- un enlace de un solo uso), por eso no se reintentan: el cliente pide otro.
-- Ejecutar una sola vez.
-- ====================================================================

CREATE TABLE IF NOT EXISTS `correos_envios` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `destinatario`  VARCHAR(150) NOT NULL,
  `nombre`        VARCHAR(100) NOT NULL DEFAULT '',
  `asunto`        VARCHAR(255) NOT NULL,
  `html`          MEDIUMTEXT DEFAULT NULL,
  `texto`         TEXT DEFAULT NULL,
  `estado`        ENUM('enviado','fallido','registrado') NOT NULL,
  `reintentable`  TINYINT(1) NOT NULL DEFAULT 1,
  `intentos`      INT NOT NULL DEFAULT 1,
  `ultimo_error`  VARCHAR(255) DEFAULT NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_correo_estado` (`estado`, `reintentable`),
  KEY `idx_correo_fecha`  (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
