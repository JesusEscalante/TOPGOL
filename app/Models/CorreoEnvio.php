<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * ====================================================================
 * TOP GOL - Bitácora de envíos de correo (RF20)
 * ====================================================================
 * Guarda el resultado de cada correo al cliente (enviado / fallido /
 * registrado en modo desarrollo) para que un fallo del servidor de correo
 * no pase desapercibido y pueda reintentarse después, sin volver a
 * ejecutar la acción que lo originó.
 */
class CorreoEnvio extends Model
{
    protected string $tabla = 'correos_envios';

    /** Reintentos máximos por correo (contando el primer intento). */
    public const MAX_INTENTOS = 5;

    /**
     * ¿Ya se aplicó la migración 026? Se consulta una vez por petición.
     */
    public function soportado(): bool
    {
        static $existe = null;
        if ($existe === null) {
            try {
                $existe = $this->selectOne("SHOW TABLES LIKE 'correos_envios'") !== null;
            } catch (\PDOException $e) {
                $existe = false;
            }
        }
        return $existe;
    }

    /**
     * Registra un envío y devuelve su id.
     *
     * @param array{destinatario: string, nombre: string, asunto: string, html: ?string, texto: ?string, estado: string, reintentable: bool, error: string} $d
     */
    public function registrar(array $d): int
    {
        $this->query(
            "INSERT INTO {$this->tabla}
                (destinatario, nombre, asunto, html, texto, estado, reintentable, intentos, ultimo_error, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, NOW(), NOW())",
            [
                mb_substr($d['destinatario'], 0, 150),
                mb_substr($d['nombre'], 0, 100),
                mb_substr($d['asunto'], 0, 255),
                $d['html'],
                $d['texto'],
                $d['estado'],
                $d['reintentable'] ? 1 : 0,
                $d['error'] !== '' ? mb_substr(self::utf8($d['error']), 0, 255) : null,
            ]
        );
        return $this->lastInsertId();
    }

    /**
     * Guarda el resultado de un reintento (suma un intento).
     */
    public function actualizarResultado(int $id, bool $enviado, string $error): void
    {
        $this->execute(
            "UPDATE {$this->tabla}
                SET estado = ?, intentos = intentos + 1, ultimo_error = ?, updated_at = NOW()
              WHERE id = ?",
            [$enviado ? 'enviado' : 'fallido', $enviado ? null : mb_substr(self::utf8($error), 0, 255), $id]
        );
    }

    /**
     * Los mensajes de error de Windows pueden venir en otra codificación: se pasan a UTF-8 válido.
     */
    private static function utf8(string $texto): string
    {
        return mb_check_encoding($texto, 'UTF-8') ? $texto : mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function obtenerPorId(int $id): ?array
    {
        return $this->selectOne("SELECT * FROM {$this->tabla} WHERE id = ? LIMIT 1", [$id]);
    }

    /**
     * Listado paginado en SQL (sin el cuerpo del correo).
     *
     * @return array{filas: array<int, array<string, mixed>>, total: int}
     */
    public function listar(string $estado, string $q, int $pagina, int $porPagina = 30): array
    {
        $where = [];
        $params = [];
        if (in_array($estado, ['enviado', 'fallido', 'registrado'], true)) {
            $where[] = 'estado = ?';
            $params[] = $estado;
        }
        if ($q !== '') {
            $where[] = '(destinatario LIKE ? OR asunto LIKE ?)';
            array_push($params, '%' . $q . '%', '%' . $q . '%');
        }
        $sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = (int)($this->selectOne("SELECT COUNT(*) AS total FROM {$this->tabla}{$sqlWhere}", $params)['total'] ?? 0);
        $porPagina = max(1, min(100, $porPagina));
        $offset = (max(1, $pagina) - 1) * $porPagina;
        $filas = $this->select(
            "SELECT id, destinatario, nombre, asunto, estado, reintentable, intentos, ultimo_error, created_at, updated_at,
                    (html IS NOT NULL) AS tiene_cuerpo
               FROM {$this->tabla}{$sqlWhere}
              ORDER BY id DESC
              LIMIT {$porPagina} OFFSET {$offset}",
            $params
        );
        return ['filas' => $filas, 'total' => $total];
    }

    /**
     * @return array{enviado: int, fallido: int, registrado: int, pendientes: int}
     */
    public function contarPorEstado(): array
    {
        $res = $this->selectOne(
            "SELECT COALESCE(SUM(estado = 'enviado'), 0) AS enviado,
                    COALESCE(SUM(estado = 'fallido'), 0) AS fallido,
                    COALESCE(SUM(estado = 'registrado'), 0) AS registrado,
                    COALESCE(SUM(estado = 'fallido' AND reintentable = 1 AND html IS NOT NULL AND intentos < ?), 0) AS pendientes
               FROM {$this->tabla}",
            [self::MAX_INTENTOS]
        );
        return [
            'enviado'    => (int)($res['enviado'] ?? 0),
            'fallido'    => (int)($res['fallido'] ?? 0),
            'registrado' => (int)($res['registrado'] ?? 0),
            'pendientes' => (int)($res['pendientes'] ?? 0),
        ];
    }

    /**
     * Ids de correos fallidos que todavía se pueden reintentar (los más antiguos primero).
     *
     * @return array<int, int>
     */
    public function idsReintentables(int $limite = 20): array
    {
        $filas = $this->select(
            "SELECT id FROM {$this->tabla}
              WHERE estado = 'fallido' AND reintentable = 1 AND html IS NOT NULL AND intentos < ?
              ORDER BY id ASC
              LIMIT " . max(1, $limite),
            [self::MAX_INTENTOS]
        );
        return array_map(static fn(array $f): int => (int)$f['id'], $filas);
    }
}
