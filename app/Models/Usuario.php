<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * ====================================================================
 * TOP GOL - Modelo Usuario
 * ====================================================================
 * Gestiona el acceso y operaciones con la tabla 'usuarios'.
 */
class Usuario extends Model {
    protected string $tabla = 'usuarios';

    /**
     * Obtiene todos los usuarios registrados
     *
     * @return array<int, array<string, mixed>>
     */
    public function obtenerTodos(): array {
        $sql = "SELECT id, nombre, email, telefono, rol, created_at FROM {$this->tabla} ORDER BY id DESC";
        return $this->select($sql);
    }

    /**
     * ¿Ya se aplicó la migración 021 (columna usuarios.activo)? Se consulta una vez por petición.
     */
    public function soportaActivacion(): bool {
        static $existe = null;
        if ($existe === null) {
            try {
                $existe = $this->selectOne("SHOW COLUMNS FROM {$this->tabla} LIKE 'activo'") !== null;
            } catch (\PDOException $e) {
                $existe = false;
            }
        }
        return $existe;
    }

    /**
     * Listado de usuarios filtrado y paginado en SQL (RF15).
     *
     * @param array{q?: string, rol?: string, estado?: string} $filtros
     * @return array{filas: array<int, array<string, mixed>>, total: int}
     */
    public function buscarPaginado(array $filtros, int $pagina, int $porPagina = 20): array {
        $activacion = $this->soportaActivacion();
        $where = [];
        $params = [];
        $q = trim((string)($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(nombre LIKE ? OR email LIKE ? OR telefono LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        $rol = (string)($filtros['rol'] ?? '');
        if (in_array($rol, ['admin', 'cliente'], true)) {
            $where[] = 'rol = ?';
            $params[] = $rol;
        }
        $estado = (string)($filtros['estado'] ?? '');
        if ($activacion && in_array($estado, ['activo', 'inactivo'], true)) {
            $where[] = 'activo = ?';
            $params[] = $estado === 'activo' ? 1 : 0;
        }
        $sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';

        $total = (int)($this->selectOne("SELECT COUNT(*) AS total FROM {$this->tabla}{$sqlWhere}", $params)['total'] ?? 0);
        $porPagina = max(1, min(100, $porPagina));
        $offset = (max(1, $pagina) - 1) * $porPagina;
        $colActivo = $activacion ? 'activo' : '1 AS activo';
        $filas = $this->select(
            "SELECT id, nombre, email, telefono, rol, {$colActivo}, google_id, created_at
             FROM {$this->tabla}{$sqlWhere}
             ORDER BY id DESC
             LIMIT {$porPagina} OFFSET {$offset}",
            $params
        );
        return ['filas' => $filas, 'total' => $total];
    }

    /**
     * ¿La cuenta está activa? Sin la migración 022 todas las cuentas se consideran activas.
     */
    public function estaActivo(int $id): bool {
        if (!$this->soportaActivacion()) {
            return true;
        }
        $row = $this->selectOne("SELECT activo FROM {$this->tabla} WHERE id = ? LIMIT 1", [$id]);
        return $row === null || (int)$row['activo'] === 1;
    }

    /**
     * Activa o desactiva una cuenta (no borra datos).
     */
    public function cambiarActivo(int $id, bool $activo): bool {
        if (!$this->soportaActivacion()) {
            return false;
        }
        return $this->execute("UPDATE {$this->tabla} SET activo = ?, updated_at = NOW() WHERE id = ?", [$activo ? 1 : 0, $id]);
    }

    /**
     * Cantidad de administradores con la cuenta activa (para no dejar el panel sin acceso).
     */
    public function contarAdminsActivos(): int {
        $extra = $this->soportaActivacion() ? ' AND activo = 1' : '';
        $res = $this->selectOne("SELECT COUNT(*) AS total FROM {$this->tabla} WHERE rol = 'admin'{$extra}");
        return (int)($res['total'] ?? 0);
    }

    /**
     * Busca un usuario por su ID primario
     *
     * @param int $id
     * @return array<string, mixed>|null
     */
    public function obtenerPorId(int $id): ?array {
        $sql = "SELECT id, nombre, email, telefono, rol, created_at FROM {$this->tabla} WHERE id = ? LIMIT 1";
        return $this->selectOne($sql, [$id]);
    }

    /**
     * Busca un usuario por su correo electrónico (incluye hash de contraseña para login)
     *
     * @param string $email
     * @return array<string, mixed>|null
     */
    public function obtenerPorEmail(string $email): ?array {
        $sql = "SELECT * FROM {$this->tabla} WHERE email = ? LIMIT 1";
        return $this->selectOne($sql, [strtolower(trim($email))]);
    }

    /**
     * ¿La cuenta está bloqueada por demasiados intentos fallidos?
     * Si el bloqueo ya venció, reinicia el contador (auto-limpieza).
     *
     * @param string $email
     * @return array<string, mixed>|null Fila de login_intentos si el bloqueo sigue vigente.
     */
    public function bloqueoVigente(string $email): ?array {
        $email = strtolower(trim($email));
        $row = $this->selectOne("SELECT intentos, bloqueado_hasta FROM login_intentos WHERE email = ? LIMIT 1", [$email]);
        if (!$row) {
            return null;
        }
        if (empty($row['bloqueado_hasta'])) {
            return null; // Aún no bloqueado: se conserva el contador.
        }
        if (strtotime((string)$row['bloqueado_hasta']) > time()) {
            return $row;
        }
        $this->execute("DELETE FROM login_intentos WHERE email = ?", [$email]);
        return null;
    }

    /**
     * Registra un intento fallido y bloquea al superar el máximo.
     *
     * @param string $email
     * @return int Intentos acumulados tras este fallo.
     */
    public function registrarFallo(string $email, ?string $ip = null): int {
        $max = defined('LOGIN_MAX_INTENTOS') ? (int)LOGIN_MAX_INTENTOS : 5;
        $min = defined('LOGIN_BLOQUEO_MINUTOS') ? (int)LOGIN_BLOQUEO_MINUTOS : 15;
        $email = strtolower(trim($email));
        $this->execute(
            "INSERT INTO login_intentos (email, intentos, ultimo_intento, bloqueado_hasta)
             VALUES (?, 1, NOW(), NULL)
             ON DUPLICATE KEY UPDATE intentos = intentos + 1, ultimo_intento = NOW(),
             bloqueado_hasta = IF(intentos >= ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), bloqueado_hasta)",
            [$email, $max, $min]
        );
        // RF17: registro combinado, se guarda desde qué IP llegó el fallo
        if ($ip !== null && $this->soportaIntentosIp()) {
            $this->execute("UPDATE login_intentos SET ultima_ip = ? WHERE email = ?", [mb_substr($ip, 0, 45), $email]);
        }
        $row = $this->selectOne("SELECT intentos FROM login_intentos WHERE email = ? LIMIT 1", [$email]);
        return (int)($row['intentos'] ?? 1);
    }

    /**
     * ¿Ya se aplicó la migración 023 (intentos por IP)? Se consulta una vez por petición.
     */
    public function soportaIntentosIp(): bool {
        static $existe = null;
        if ($existe === null) {
            try {
                $existe = $this->selectOne("SHOW TABLES LIKE 'login_intentos_ip'") !== null;
            } catch (\PDOException $e) {
                $existe = false;
            }
        }
        return $existe;
    }

    /**
     * RF17: ¿esta IP está bloqueada por demasiados fallos (con cualquier correo)?
     *
     * @return array<string, mixed>|null Fila de login_intentos_ip si el bloqueo sigue vigente.
     */
    public function bloqueoIpVigente(string $ip): ?array {
        if ($ip === '' || !$this->soportaIntentosIp()) {
            return null;
        }
        $row = $this->selectOne("SELECT intentos, bloqueado_hasta FROM login_intentos_ip WHERE ip = ? LIMIT 1", [$ip]);
        if (!$row || empty($row['bloqueado_hasta'])) {
            return null;
        }
        if (strtotime((string)$row['bloqueado_hasta']) > time()) {
            return $row;
        }
        $this->execute("DELETE FROM login_intentos_ip WHERE ip = ?", [$ip]); // el bloqueo ya venció
        return null;
    }

    /**
     * RF17: suma un fallo a la IP. Si el primer fallo quedó fuera de la ventana, el contador empieza de nuevo.
     * Al llegar a LOGIN_MAX_INTENTOS_IP se bloquea solo esa IP por LOGIN_BLOQUEO_MINUTOS.
     *
     * @return int Fallos acumulados de la IP dentro de la ventana.
     */
    public function registrarFalloIp(string $ip): int {
        if ($ip === '' || !$this->soportaIntentosIp()) {
            return 0;
        }
        $max = defined('LOGIN_MAX_INTENTOS_IP') ? (int)LOGIN_MAX_INTENTOS_IP : 20;
        $ventana = defined('LOGIN_VENTANA_IP_MINUTOS') ? (int)LOGIN_VENTANA_IP_MINUTOS : 15;
        $min = defined('LOGIN_BLOQUEO_MINUTOS') ? (int)LOGIN_BLOQUEO_MINUTOS : 15;
        $ip = mb_substr($ip, 0, 45);
        $this->execute(
            "INSERT INTO login_intentos_ip (ip, intentos, primer_intento, ultimo_intento, bloqueado_hasta)
             VALUES (?, 1, NOW(), NOW(), NULL)
             ON DUPLICATE KEY UPDATE
               intentos = IF(primer_intento < DATE_SUB(NOW(), INTERVAL ? MINUTE), 1, intentos + 1),
               primer_intento = IF(intentos = 1, NOW(), primer_intento),
               ultimo_intento = NOW(),
               bloqueado_hasta = IF(intentos >= ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), bloqueado_hasta)",
            [$ip, $ventana, $max, $min]
        );
        $row = $this->selectOne("SELECT intentos FROM login_intentos_ip WHERE ip = ? LIMIT 1", [$ip]);
        return (int)($row['intentos'] ?? 1);
    }

    /**
     * Limpia los fallos tras un acceso correcto.
     *
     * @param string $email
     */
    public function limpiarIntentos(string $email): void {
        $this->execute("DELETE FROM login_intentos WHERE email = ?", [strtolower(trim($email))]);
    }

    /**
     * Registra un nuevo usuario en el sistema
     *
     * @param array{nombre: string, email: string, password: string, telefono?: string, rol?: string} $datos
     * @return int ID del usuario recién creado
     */
    public function crear(array $datos): int {
        $passwordHash = password_hash($datos['password'], PASSWORD_BCRYPT);
        $rol = $datos['rol'] ?? 'cliente';
        $telefono = $datos['telefono'] ?? null;

        $sql = "INSERT INTO {$this->tabla} (nombre, email, password, telefono, rol, created_at, updated_at) 
                VALUES (?, ?, ?, ?, ?, NOW(), NOW())";

        $this->query($sql, [
            trim($datos['nombre']),
            strtolower(trim($datos['email'])),
            $passwordHash,
            $telefono,
            $rol
        ]);

        return $this->lastInsertId();
    }

    /**
     * Actualiza el perfil de un usuario
     *
     * @param int $id
     * @param array{nombre: string, telefono?: string, rol?: string} $datos
     * @return bool
     */
    public function actualizar(int $id, array $datos): bool {
        $sql = "UPDATE {$this->tabla} SET nombre = ?, telefono = ?, rol = ?, updated_at = NOW() WHERE id = ?";
        return $this->execute($sql, [
            trim($datos['nombre']),
            $datos['telefono'] ?? null,
            $datos['rol'] ?? 'cliente',
            $id
        ]);
    }

    /**
     * Cambia la contraseña de un usuario
     *
     * @param int $id
     * @param string $nuevaPassword
     * @return bool
     */
    public function cambiarPassword(int $id, string $nuevaPassword): bool {
        $hash = password_hash($nuevaPassword, PASSWORD_BCRYPT);
        $sql = "UPDATE {$this->tabla} SET password = ?, updated_at = NOW() WHERE id = ?";
        return $this->execute($sql, [$hash, $id]);
    }

    /**
     * Cuenta la cantidad total de usuarios en la plataforma
     */
    public function contarUsuarios(): int {
        $sql = "SELECT COUNT(*) as total FROM {$this->tabla}";
        $res = $this->selectOne($sql);
        return (int)($res['total'] ?? 0);
    }

    /**
     * Busca un usuario por su Google ID
     *
     * @param string $googleId
     * @return array<string, mixed>|null
     */
    public function obtenerPorGoogleId(string $googleId): ?array {
        $sql = "SELECT * FROM {$this->tabla} WHERE google_id = ? LIMIT 1";
        return $this->selectOne($sql, [$googleId]);
    }

    /**
     * Registra un nuevo usuario autenticado con Google
     *
     * @param array{nombre: string, email: string, google_id: string, avatar?: string} $datos
     * @return int ID del usuario recién creado
     */
    public function crearConGoogle(array $datos): int {
        $rol = 'cliente';
        $telefono = null;
        $avatar = $datos['avatar'] ?? null;

        $sql = "INSERT INTO {$this->tabla} (nombre, email, google_id, avatar, telefono, rol, created_at, updated_at) 
                VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())";

        $this->query($sql, [
            trim($datos['nombre']),
            strtolower(trim($datos['email'])),
            $datos['google_id'],
            $avatar,
            $telefono,
            $rol
        ]);

        return $this->lastInsertId();
    }

    /**
     * Vincula una cuenta existente con Google OAuth
     *
     * @param int $id
     * @param string $googleId
     * @param string|null $avatar
     * @return bool
     */
    public function vincularGoogle(int $id, string $googleId, ?string $avatar = null): bool {
        $sql = "UPDATE {$this->tabla} SET google_id = ?, avatar = COALESCE(?, avatar), updated_at = NOW() WHERE id = ?";
        return $this->execute($sql, [$googleId, $avatar, $id]);
    }

    /**
     * Genera un token seguro de recuperación de contraseña (RF25).
     * Invalida tokens previos pendientes para el mismo correo y almacena el hash SHA-256.
     *
     * @param string $email
     * @return string Token en texto plano que se enviará por correo
     */
    public function crearTokenRecuperacion(string $email): string {
        $email = strtolower(trim($email));
        $minutos = defined('PASSWORD_RESET_EXPIRA_MINUTOS') ? (int)PASSWORD_RESET_EXPIRA_MINUTOS : 30;

        // Invalidar solicitudes previas sin usar de este correo o ya vencidas
        $this->execute("DELETE FROM password_resets WHERE email = ? OR expires_at <= NOW()", [$email]);

        $tokenPlano = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $tokenPlano);

        $this->execute(
            "INSERT INTO password_resets (email, token_hash, expires_at, created_at)
             VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())",
            [$email, $tokenHash, $minutos]
        );

        return $tokenPlano;
    }

    /**
     * Verifica si un token de recuperación es válido, no ha sido usado y no ha expirado.
     *
     * @param string $tokenPlano
     * @return array<string, mixed>|null Datos del usuario asociado si el token es válido
     */
    public function validarTokenRecuperacion(string $tokenPlano): ?array {
        $tokenPlano = trim($tokenPlano);
        if ($tokenPlano === '' || strlen($tokenPlano) !== 64 || !ctype_xdigit($tokenPlano)) {
            return null;
        }

        $tokenHash = hash('sha256', $tokenPlano);
        $sql = "SELECT u.id, u.nombre, u.email, u.rol, pr.id AS reset_id, pr.expires_at
                FROM password_resets pr
                INNER JOIN {$this->tabla} u ON u.email = pr.email
                WHERE pr.token_hash = ?
                  AND pr.used_at IS NULL
                  AND pr.expires_at > NOW()
                LIMIT 1";

        return $this->selectOne($sql, [$tokenHash]);
    }

    /**
     * Marca un token de recuperación como utilizado e invalida otros tokens pendientes del correo.
     *
     * @param string $tokenPlano
     * @return bool
     */
    public function consumirTokenRecuperacion(string $tokenPlano): bool {
        $tokenHash = hash('sha256', trim($tokenPlano));
        return $this->execute(
            "UPDATE password_resets SET used_at = NOW() WHERE token_hash = ? AND used_at IS NULL",
            [$tokenHash]
        );
    }

    /**
     * RF19: limpieza de tokens vencidos o ya usados y de pedidos viejos (más de 24 h).
     * Se ejecuta en cada pedido, así no hace falta una tarea programada.
     */
    public function purgarRecuperaciones(): void {
        $this->execute("DELETE FROM password_resets WHERE expires_at <= NOW() OR used_at IS NOT NULL");
        if ($this->soportaLimiteRecuperacion()) {
            $this->execute("DELETE FROM password_reset_solicitudes WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");
        }
    }

    /**
     * ¿Ya se aplicó la migración 025 (password_reset_solicitudes)? Se consulta una vez por petición.
     */
    public function soportaLimiteRecuperacion(): bool {
        static $existe = null;
        if ($existe === null) {
            try {
                $existe = $this->selectOne("SHOW TABLES LIKE 'password_reset_solicitudes'") !== null;
            } catch (\PDOException $e) {
                $existe = false;
            }
        }
        return $existe;
    }

    /**
     * RF19: ¿este pedido supera algún límite? Se cuenta por pedidos (exista o no el correo),
     * así el mensaje no revela qué correos están registrados.
     *
     * @return string|null Motivo para mostrar al usuario, o null si puede pedir el enlace.
     */
    public function limiteRecuperacion(string $email, string $ip): ?string {
        if (!$this->soportaLimiteRecuperacion()) {
            return null;
        }
        $email = strtolower(trim($email));
        $espera = defined('PASSWORD_RESET_ESPERA_SEGUNDOS') ? (int)PASSWORD_RESET_ESPERA_SEGUNDOS : 60;
        $maxCorreo = defined('PASSWORD_RESET_MAX_POR_CORREO') ? (int)PASSWORD_RESET_MAX_POR_CORREO : 3;
        $maxIp = defined('PASSWORD_RESET_MAX_POR_IP') ? (int)PASSWORD_RESET_MAX_POR_IP : 10;
        $ventana = defined('PASSWORD_RESET_VENTANA_MINUTOS') ? (int)PASSWORD_RESET_VENTANA_MINUTOS : 60;

        $porCorreo = $this->selectOne(
            "SELECT COUNT(*) AS total, COALESCE(MAX(created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)), 0) AS reciente
             FROM password_reset_solicitudes WHERE email = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)",
            [$espera, $email, $ventana]
        );
        if ((int)($porCorreo['reciente'] ?? 0) === 1) {
            return "Ya se pidió un enlace para este correo hace menos de {$espera} segundos. Revisa tu bandeja (y la carpeta de spam) antes de pedir otro.";
        }
        if ((int)($porCorreo['total'] ?? 0) >= $maxCorreo) {
            return "Se alcanzó el máximo de {$maxCorreo} pedidos para este correo. Intenta de nuevo en {$ventana} minutos.";
        }
        if ($ip !== '') {
            $porIp = $this->selectOne(
                "SELECT COUNT(*) AS total FROM password_reset_solicitudes WHERE ip_address = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)",
                [$ip, $ventana]
            );
            if ((int)($porIp['total'] ?? 0) >= $maxIp) {
                return "Demasiados pedidos de recuperación desde tu conexión. Intenta de nuevo en {$ventana} minutos.";
            }
        }
        return null;
    }

    /**
     * RF19: deja constancia del pedido (para los límites por correo e IP).
     */
    public function registrarSolicitudRecuperacion(string $email, string $ip): void {
        if (!$this->soportaLimiteRecuperacion()) {
            return;
        }
        $this->execute(
            "INSERT INTO password_reset_solicitudes (email, ip_address, created_at) VALUES (?, ?, NOW())",
            [mb_substr(strtolower(trim($email)), 0, 100), $ip !== '' ? mb_substr($ip, 0, 45) : null]
        );
    }
}