-- ====================================================================
-- TOP GOL - MIGRACIÓN 022: ACTIVAR / DESACTIVAR CUENTAS DE USUARIO (RF15)
-- ====================================================================
-- Permite al administrador desactivar una cuenta sin borrarla: una cuenta
-- desactivada no puede iniciar sesión (correo/contraseña ni Google) y su
-- sesión abierta se cierra en la siguiente petición. Las reservas y pagos
-- de la cuenta se conservan.
-- Ejecutar una sola vez.
-- ====================================================================

ALTER TABLE `usuarios`
  ADD COLUMN `activo` TINYINT(1) NOT NULL DEFAULT 1 AFTER `rol`;
