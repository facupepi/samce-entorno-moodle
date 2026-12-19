<?php

namespace local_samce\task;

use local_samce\backend_notifier;
use local_samce\event_batch;
use local_samce\token_signer;

defined('MOODLE_INTERNAL') || die();

/**
 * Manda al backend un aviso capture_status: una página del examen se entregó y la
 * captura no estuvo (JavaScript apagado, o no arrancó). Lo genera el servidor de
 * Moodle y no el navegador del alumno, que es lo único que puede afirmarlo sin
 * depender de que el JavaScript corra. El backend lo guarda y el panel le muestra
 * al docente la marca "Sin captura".
 *
 * Si falla (el backend no contesta, o el intento todavía no tiene sesión porque
 * el aviso de inicio se reintenta) lanza una excepción: Moodle reprograma sola la
 * tarea con demora creciente, igual que retry_exam_event y con sus mismos
 * límites.
 *
 * Un 409 es definitivo: la sesión se cerró hace más de 10 minutos y el backend
 * ya no le suma nada, porque después la sella. El aviso se pierde y queda dicho
 * en el registro de la tarea.
 *
 * @package local_samce
 */
class send_capture_status extends \core\task\adhoc_task {

    public function get_name() {
        return get_string('tasksendcapturestatus', 'local_samce');
    }

    public function execute() {
        // Igual que retry_exam_event: con el ajuste apagado no sale nada.
        if (!get_config('local_samce', 'capture_enabled')) {
            return;
        }

        $data = (array) $this->get_custom_data();
        $attemptid = (int) ($data['attemptid'] ?? 0);
        $state = (string) ($data['state'] ?? '');
        if ($attemptid <= 0 || !in_array($state, ['js_disabled', 'no_start'], true)) {
            return;
        }

        $secret = get_config('local_samce', 'launchsecret');
        $eventsurl = event_batch::events_url((string) get_config('local_samce', 'backendurl'));
        if (empty($secret) || $eventsurl === '') {
            return;
        }

        // Los fija capture_watch al encolar, así un reintento de un aviso que sí llegó
        // repite el seq y el backend no lo duplica. Una tarea de antes de la 0.3.35 no los trae.
        $ms = (int) ($data['t'] ?? round(microtime(true) * 1000));
        $seq = (int) ($data['seq'] ?? $ms * 1000 + random_int(0, 999));
        $now = time();
        $token = token_signer::sign([
            'event_type'        => 'interaction_events',
            'moodle_attempt_id' => $attemptid,
            'events'            => [[
                'seq'  => $seq,
                't'    => $ms,
                'type' => 'capture_status',
                'data' => (object) ['state' => $state],
            ]],
            'iat'               => $now,
            'exp'               => $now + 60,
        ], $secret);

        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl();
        $curl->setHeader('Content-Type: application/json');
        $curl->post($eventsurl, json_encode(['token' => $token]), [
            'CURLOPT_CONNECTTIMEOUT_MS' => 2000,
            'CURLOPT_TIMEOUT_MS'        => 5000,
        ]);

        $code = (int) ($curl->get_info()['http_code'] ?? 0);
        $outcome = backend_notifier::outcome((int) $curl->get_errno(), $code);
        if ($outcome === backend_notifier::RETRY) {
            throw new \moodle_exception('tasksendcapturestatusfailed', 'local_samce');
        }
        if ($outcome === backend_notifier::REJECTED) {
            mtrace('local_samce: el backend rechazó el aviso de captura y reintentarlo no lo arregla (HTTP ' . $code .
                ', attemptid=' . $attemptid . ')');
        }
    }
}
