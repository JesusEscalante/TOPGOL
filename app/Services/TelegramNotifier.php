<?php
declare(strict_types=1);

namespace App\Services;

/**
 * ====================================================================
 * TOP GOL - Notificaciones Telegram vía CallMeBot
 * ====================================================================
 * Envía mensajes de texto a Telegram usando la API gratuita:
 * https://api.callmebot.com/text.php?user=[usuario]&text=[texto]&preview=1
 *
 * NOTA: para que el enlace del comprobante sea clicable y con vista
 * previa, APP_URL debe ser una URL pública https (no localhost),
 * ya que Telegram debe poder alcanzar el enlace desde internet.
 *
 * Requisito: el usuario debe iniciar chat con @CallMeBot_txtbot en
 * Telegram y autorizarlo antes de recibir mensajes.
 */
class TelegramNotifier
{
    private const API_URL = 'https://api.callmebot.com/text.php';

    private bool $enabled;
    /** @var array<int, string> Destinatarios (RF16: uno o varios, por turno o por encargado) */
    private array $users;
    private bool $debug;

    public function __construct()
    {
        $this->enabled = defined('TELEGRAM_ENABLED') ? (bool)TELEGRAM_ENABLED : false;
        $this->users = self::parsearDestinatarios(defined('TELEGRAM_USER') ? (string)TELEGRAM_USER : '');
        $this->debug = defined('TELEGRAM_DEBUG') ? (bool)TELEGRAM_DEBUG : false;
    }

    /**
     * Convierte TELEGRAM_USER en una lista de destinatarios (RF16).
     * Acepta uno solo ("@encargado") o varios separados por coma o punto y coma
     * ("@turno_manana, @turno_noche"). Se quitan espacios, vacíos y repetidos.
     *
     * @return array<int, string>
     */
    public static function parsearDestinatarios(string $valor): array
    {
        $lista = array_map('trim', preg_split('/[,;]+/', $valor) ?: []);
        return array_values(array_unique(array_filter($lista, static fn(string $u): bool => $u !== '')));
    }

    /**
     * Verifica si el servicio está configurado y habilitado
     */
    public function isConfigured(): bool
    {
        return $this->enabled && $this->users !== [];
    }

    /**
     * @return array<int, string> Destinatarios configurados
     */
    public function destinatarios(): array
    {
        return $this->users;
    }

    /**
     * Envía un mensaje de texto a Telegram a TODOS los destinatarios configurados (RF16).
     * Si uno falla, se sigue con los demás. Nunca lanza excepciones: los errores solo se registran en el log.
     *
     * @param string $text Mensaje en texto plano (se codifica automáticamente)
     * @return bool True si al menos un destinatario recibió el mensaje
     */
    public function send(string $text): bool
    {
        if (!$this->isConfigured() || trim($text) === '') {
            return false;
        }

        $alguno = false;
        foreach ($this->users as $user) {
            $alguno = $this->enviarA($user, $text) || $alguno;
        }
        return $alguno;
    }

    /**
     * Envía el mensaje a un solo destinatario de CallMeBot.
     */
    protected function enviarA(string $user, string $text): bool
    {
        $url = self::API_URL . '?' . http_build_query([
            'user'    => $user,
            'text'    => $text,
            'preview' => '1',   // fuerza la previsualización
        ]);

        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_FOLLOWLOCATION => true,
            ]);
            $response = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($this->debug) {
                error_log('[TOP GOL][Telegram] HTTP ' . $httpCode . ' respuesta: ' . substr((string)$response, 0, 300));
            }
            if ($response === false || $httpCode !== 200) {
                error_log("[TOP GOL][Telegram] Error HTTP {$httpCode} ({$user}): {$error}");
                return false;
            }
            if (is_string($response) && stripos($response, 'ERROR') !== false) {
                error_log("[TOP GOL][Telegram] API respondió ({$user}): " . substr($response, 0, 200));
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            error_log('[TOP GOL][Telegram] Excepción: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Arma y envía el aviso de una nueva reserva.
     *
     * @param array<string, mixed> $datos Datos de la reserva creada
     * @return bool
     */
    public function avisarReserva(array $datos): bool
    {
        $id      = (int)($datos['id'] ?? 0);
        $cancha  = (string)($datos['cancha'] ?? '');
        $cliente = (string)($datos['cliente'] ?? '');
        $fecha   = (string)($datos['fecha'] ?? '');
        $hora    = (string)($datos['hora_inicio'] ?? '');
        $fin     = (string)($datos['hora_fin'] ?? '');
        $total   = (string)($datos['total'] ?? '');
        $metodo  = (string)($datos['metodo_pago'] ?? '');
        $comp    = (string)($datos['comprobante_url'] ?? '');

        $texto = "NUEVA RESERVA TOP GOL #{$id}\n"
            . "Cancha: {$cancha}\n"
            . "Cliente: {$cliente}\n"
            . "Fecha: {$fecha}\n"
            . "Horario: {$hora} - {$fin}\n"
            . "Total: {$total} (adelanto S/ 20 por {$metodo})";
        if ($comp !== '') {
            // URL en su propia línea para que Telegram la detecte como enlace
            $texto .= "\n\n{$comp}";
        }
        // Enlace directo a los pagos por verificar del panel (URL base de la configuración)
        $texto .= "\n\nPagos por verificar:\n" . rtrim((string)URL_BASE, '/') . '/admin/pagos?tab=revision';

        return $this->send($texto);
    }

    /**
     * Arma y envía el aviso de una nueva solicitud de cumpleaños / reunión.
     *
     * @param array<string, mixed> $datos
     * @return bool
     */
    public function avisarSolicitudEspacio(array $datos): bool
    {
        $texto = "NUEVA SOLICITUD DE CUMPLEAÑOS / REUNIÓN TOP GOL #" . (int)($datos['id'] ?? 0) . "\n"
            . "Contacto: " . (string)($datos['cliente'] ?? '') . " " . (string)($datos['telefono'] ?? '') . "\n"
            . "Fecha: " . (string)($datos['fecha'] ?? '') . "\n"
            . "Horario: " . (string)($datos['hora_inicio'] ?? '') . " - " . (string)($datos['hora_fin'] ?? '') . "\n"
            . "Canchas: " . ((string)($datos['canchas'] ?? '') !== '' ? (string)$datos['canchas'] : 'ninguna') . "\n"
            . "Total estimado: " . (string)($datos['total'] ?? '') . " (provisional, por confirmar)"
            // Enlace directo a la lista de solicitudes del panel (URL base de la configuración)
            . "\n\nSolicitudes:\n" . rtrim((string)URL_BASE, '/') . '/admin/espacios';

        return $this->send($texto);
    }
}
