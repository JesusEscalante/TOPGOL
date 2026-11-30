-- ====================================================================
-- TOP GOL - MIGRACIÓN 023: INTENTOS DE LOGIN POR IP Y CORREO (RF17)
-- ====================================================================
-- Complementa la migración 017 (intentos por correo):
--  * login_intentos.ultima_ip: guarda desde qué IP llegó el último fallo
--    de cada correo (registro combinado IP + correo).
--  * login_intentos_ip: cuenta los fallos de cada IP sin importar el correo
--    usado, para frenar a quien prueba muchos correos distintos desde la
--    misma conexión. Se bloquea solo esa IP: los usuarios de otras redes
--    pueden seguir entrando.
-- Límites en config/config.php: LOGIN_MAX_INTENTOS_IP y LOGIN_VENTANA_IP_MINUTOS.
-- Ejecutar una sola vez (después de la 017).
-- ====================================================================

ALTER TABLE `login_intentos`
  ADD COLUMN `ultima_ip` VARCHAR(45) DEFAULT NULL AFTER `ultimo_intento`;

CREATE TABLE IF NOT EXISTS `login_intentos_ip` (
  `ip`               VARCHAR(45) NOT NULL,
  `intentos`         INT NOT NULL DEFAULT 0,
  `primer_intento`   TIMESTAMP NULL DEFAULT NULL,
  `ultimo_intento`   TIMESTAMP NULL DEFAULT NULL,
  `bloqueado_hasta`  TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`ip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
