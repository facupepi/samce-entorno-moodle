<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

/**
 * Firma y manda un aviso de examen a samce-backend, con los timeouts y el
 * chequeo del código HTTP ya resueltos.
 *
 * Separado de observer.php para que classes/task/retry_exam_event.php pueda
 * reintentar exactamente el mismo envío sin duplicar la lógica. Firma un
 * token nuevo cada vez (con iat/exp propios) en vez de reutilizar uno viejo:
 * el token vence a los EVENT_TOKEN_TTL_SECONDS de firmado, y una tarea en
 * segundo plano de Moodle puede tardar minutos en correr.
 *
 * @package local_samce
 */
class backend_notifier {

    /** Vigencia del token: viaja en un POST inmediato (o en el reintento de
     * una tarea en segundo plano), así que se mantiene corta a propósito. */
    const EVENT_TOKEN_TTL_SECONDS = 60;

    /**
     * Tiempos de espera del envío desde el observer, que corre DENTRO del
     * request del alumno (abrir o entregar el examen): un backend que acepta la
     * conexión y no contesta lo dejaría esperando y con el proceso PHP del
     * campus ocupado. Son cortos a propósito (800 ms en total): si no alcanzan,
     * el aviso se reintenta más tarde con una tarea en segundo plano, así que
     * perder este envío no pierde el aviso. Ninguna falla del monitoreo puede
     * demorar el examen.
     */
    const REQUEST_CONNECT_TIMEOUT_MS = 500;
    const REQUEST_TIMEOUT_MS = 800;

    /**
     * Tiempos de espera del reintento desde la tarea en segundo plano
     * (classes/task/retry_exam_event.php): ahí no hay ningún alumno esperando,
     * así que se puede ser más paciente con un backend lento.
     */
    const BACKGROUND_CONNECT_TIMEOUT_MS = 2000;
    const BACKGROUND_TIMEOUT_MS = 5000;

    /** Qué pasó con un aviso (ver outcome). */
    const SENT = 'sent';
    const RETRY = 'retry';
    const REJECTED = 'rejected';

    /**
     * Los rechazos que se pueden arreglar sin tocar el aviso: el secreto o la
     * hora mal puestos (401, 403), la dirección o la sesión que todavía no están
     * (404) y el límite de pedidos (429).
     */
    const RETRY_CODES = [401, 403, 404, 429];

    /**
     * Si el backend aceptó el aviso.
     *
     * El número de error de curl solo ve fallas de red (no conectó, timeout):
     * un 404 o un 500 del backend lo cuenta como éxito. Y sin código HTTP no
     * hubo respuesta, aunque tampoco haya error: es lo que deja Moodle cuando
     * su propia seguridad de cURL bloquea la dirección y no manda nada.
     *
     * @param int $errno El número de error de curl.
     * @param int $httpcode El código HTTP de la respuesta, 0 si no hubo.
     * @return bool
     */
    public static function was_accepted(int $errno, int $httpcode): bool {
        return $errno === 0 && $httpcode > 0 && $httpcode < 400;
    }

    /**
     * Qué hacer con un aviso según cómo contestó el backend. Un 400 o un 413 no
     * mejora nunca: el mismo aviso va a recibir la misma respuesta, así que
     * reintentarlo solo deja una tarea fallando en la cola de Moodle.
     *
     * @param int $errno El número de error de curl.
     * @param int $httpcode El código HTTP de la respuesta, 0 si no hubo.
     * @return string SENT, RETRY o REJECTED.
     */
    public static function outcome(int $errno, int $httpcode): string {
        if (self::was_accepted($errno, $httpcode)) {
            return self::SENT;
        }
        $retry = $errno !== 0 || $httpcode === 0 || $httpcode >= 500 || in_array($httpcode, self::RETRY_CODES, true);
        return $retry ? self::RETRY : self::REJECTED;
    }

    /**
     * Firma y manda un aviso de examen. No lanza ninguna excepción: informa
     * el resultado en el valor de vuelta, y deja un debugging() con el
     * motivo cuando falla — nada de esto puede demorar ni ensuciar la
     * página del examen.
     *
     * @param array $claims Claims del aviso, sin iat ni exp (se agregan acá,
     *                        con la hora de este intento puntual).
     * @param string $secret Secreto compartido con MOODLE_LAUNCH_SECRET.
     * @param string $backendurl URL de samce-backend que recibe el aviso.
     * @param bool $background true desde la tarea en segundo plano: espera más.
     * @return string SENT, RETRY o REJECTED (ver outcome).
     */
    public static function send_exam_event(array $claims, string $secret, string $backendurl, bool $background = false): string {
        global $CFG;

        $now = time();
        $claims['iat'] = $now;
        $claims['exp'] = $now + self::EVENT_TOKEN_TTL_SECONDS;
        $token = token_signer::sign($claims, $secret);

        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl();
        $curl->setHeader('Content-Type: application/json');
        // Con timeouts propios (ver las constantes): sin ellos el POST espera
        // hasta 30 segundos para conectar y no tiene límite total de respuesta.
        $curl->post($backendurl, json_encode(['token' => $token]), [
            'CURLOPT_CONNECTTIMEOUT_MS' => $background ? self::BACKGROUND_CONNECT_TIMEOUT_MS : self::REQUEST_CONNECT_TIMEOUT_MS,
            'CURLOPT_TIMEOUT_MS'        => $background ? self::BACKGROUND_TIMEOUT_MS : self::REQUEST_TIMEOUT_MS,
        ]);

        $httpcode = (int) ($curl->get_info()['http_code'] ?? 0);
        $outcome = self::outcome((int) $curl->get_errno(), $httpcode);
        if ($outcome !== self::SENT) {
            $eventtype = $claims['event_type'] ?? '?';
            debugging('local_samce: fallo al notificar el evento "' . $eventtype . '" al backend' .
                ($httpcode ? " (HTTP {$httpcode})" : '') . ': ' . $curl->error, DEBUG_NORMAL);
        }
        return $outcome;
    }
}
