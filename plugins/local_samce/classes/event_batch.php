<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

/**
 * Valida y normaliza el lote de eventos de interacción que entrega el
 * navegador del alumno, antes de firmarlo y reenviarlo a samce-backend.
 *
 * El JS de la página corre en el navegador del alumno, así que lo que llega
 * no se da por bueno: el mismo tope de tamaño y la misma lista de tipos que
 * aplica el backend se aplican acá primero, para no firmar ni reenviar un
 * lote que el backend iba a rechazar. Los límites y los tipos tienen que
 * coincidir con los de samce-backend (handlers/interaction_events.go);
 * tests/event_types.txt es la lista de referencia de los tipos, la misma en
 * los dos repos. Al agregar un tipo: primero el backend, después el plugin.
 *
 * No depende de ninguna API de Moodle a propósito, para poder testearla de
 * forma aislada sin bootstrapear un Moodle completo (igual que token_signer).
 *
 * @package local_samce
 */
class event_batch {

    /** Máximo de eventos por lote. */
    const MAX_EVENTS = 100;

    /** Máximo de bytes del data de un solo evento, ya serializado. */
    const MAX_DATA_BYTES = 2048;

    /**
     * Máximo de bytes de la SUMA del data de un lote. Antes solo se validaba
     * cada evento por separado, y el máximo que se podía firmar (100 x 2048
     * bytes, más el base64 del token) superaba el tope del body del backend:
     * respondía 413, send_events.php lo trataba como rechazo y se perdían los
     * cien eventos sin rastro (punto 22 de la revisión externa del
     * 23/09/2026). El mismo valor está en samce-backend
     * (interaction_events.go, maxBatchDataBytes), y el navegador corta los
     * lotes por debajo (capture.js, BATCH_MAX_BYTES).
     */
    const MAX_BATCH_DATA_BYTES = 131072;

    /**
     * Rango válido de `t`, el mismo que aplica el backend
     * (handlers/interaction_events.go): el de una columna TIMESTAMP(3) de
     * MySQL, con margen antes del límite exacto (2038-01-19 03:14:07 UTC).
     * Sin este tope, un evento con la hora corrupta pasaba esta validación,
     * el backend lo rechazaba recién al insertarlo, y como send_events.php
     * trata un 500 como reintentable, ese evento bloqueaba la cola del
     * alumno para siempre (el reintento siempre arranca desde el frente).
     */
    const MIN_EVENT_TIMESTAMP_MS = 1000;
    const MAX_EVENT_TIMESTAMP_MS = 2145916800000; // 2038-01-01 00:00:00 UTC.

    /** Tipos de evento que acepta el backend. */
    const ALLOWED_TYPES = [
        'client_profile',
        'capture_status',
        'consent_accepted',
        'events_dropped',
        'focus_lost',
        'focus_gained',
        'visibility_hidden',
        'visibility_visible',
        'key_activity',
        'mouse_activity',
        'mouse_leave',
        'mouse_enter',
        'question_time',
        'clipboard',
        'fullscreen',
        'resize',
        'connection',
    ];

    /**
     * Decodifica y valida un lote de eventos en JSON.
     *
     * El JSON se decodifica como objetos y no como arrays asociativos a
     * propósito: con arrays, un data vacío ({}) pasa a ser [] y al volver a
     * codificarlo el backend lo recibiría como una lista y no como un
     * objeto, y rechazaría el lote entero.
     *
     * Qué se rechaza entero y qué se recorta. Un evento con la forma rota
     * (seq, t o tipo inválidos, o un data que no es un objeto) invalida el lote
     * entero: es un lote manipulado o corrupto y no se aprovecha la mitad, igual
     * que hace el backend. En cambio, lo accesorio se recorta sin tirar los
     * eventos limpios que van al lado (punto 26 de la revisión externa del
     * 23/09/2026): los campos de contexto `slot` y `qtype` con una forma
     * inválida se sacan del evento, y un evento cuyo data pasa el tope de bytes
     * se descarta él solo.
     *
     * @param string $json Lista de eventos, cada uno con seq, t, type y data.
     * @param int $dropped Se completa con cuántos eventos se descartaron por
     *                     el tope de bytes de su data.
     * @return array|null Eventos limpios (seq, t, type y data como objeto), o
     *                    null si el lote no es válido o quedó vacío.
     */
    public static function parse(string $json, int &$dropped = 0): ?array {
        $dropped = 0;
        $decoded = json_decode($json);
        if (!is_array($decoded) || count($decoded) === 0 || count($decoded) > self::MAX_EVENTS) {
            return null;
        }

        $clean = [];
        $totaldata = 0;
        foreach ($decoded as $event) {
            if (!is_object($event)) {
                return null;
            }

            $seq = $event->seq ?? null;
            $time = $event->t ?? null;
            $type = $event->type ?? null;
            if (!is_int($seq) || $seq <= 0 || !is_int($time)
                    || $time < self::MIN_EVENT_TIMESTAMP_MS || $time > self::MAX_EVENT_TIMESTAMP_MS) {
                return null;
            }
            if (!is_string($type) || !in_array($type, self::ALLOWED_TYPES, true)) {
                return null;
            }

            $data = $event->data ?? new \stdClass();
            if (!is_object($data)) {
                return null;
            }
            self::trim_context($data);
            $encoded = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($encoded === false) {
                return null;
            }
            if (strlen($encoded) > self::MAX_DATA_BYTES) {
                $dropped++;
                continue;
            }
            $totaldata += strlen($encoded);
            if ($totaldata > self::MAX_BATCH_DATA_BYTES) {
                return null;
            }

            $clean[] = ['seq' => $seq, 't' => $time, 'type' => $type, 'data' => $data];
        }

        return $clean === [] ? null : $clean;
    }

    /** Forma válida de un qtype (la misma que aplica el navegador). */
    const QTYPE_PATTERN = '/^[a-z][a-z0-9_]{0,31}$/';

    /**
     * Saca de un data los campos de contexto de pregunta con una forma
     * inválida: `slot` tiene que ser un entero y `qtype` un texto corto con el
     * alfabeto de los tipos de pregunta de Moodle. Sin esto, un solo `qtype`
     * enorme hacía que se descartara el lote entero con los eventos limpios
     * que iban al lado.
     */
    private static function trim_context(\stdClass $data): void {
        if (isset($data->slot) && !is_int($data->slot)) {
            unset($data->slot);
        }
        if (isset($data->qtype) && (!is_string($data->qtype) || !preg_match(self::QTYPE_PATTERN, $data->qtype))) {
            unset($data->qtype);
        }
    }

    /**
     * Si una dirección va cifrada, con https. Por ella salen los datos del
     * alumno o el ingreso del docente. La excepción es la propia computadora, para
     * la réplica local: `host.docker.internal` es como un contenedor la llama.
     */
    public static function is_secure_url(string $url): bool {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        return $scheme === 'https' || ($scheme === 'http' &&
            in_array(strtolower($parts['host']), self::LOCAL_HOSTS, true));
    }

    /** Los nombres de la propia computadora que admiten http://. El mensaje `urlinsecure` los nombra a los tres. */
    const LOCAL_HOSTS = ['localhost', '127.0.0.1', 'host.docker.internal'];

    /**
     * Arma la URL del endpoint de eventos de interacción a partir de la URL
     * ya configurada para los avisos de inicio y entrega.
     *
     * @param string $backendurl Por ejemplo https://backend/sessions/moodle-event.
     * @return string La URL de /sessions/moodle-events, o '' si la URL
     *                configurada no tiene la forma esperada o no va cifrada.
     */
    public static function events_url(string $backendurl): string {
        if (!self::is_secure_url($backendurl)) {
            return '';
        }
        $count = 0;
        $url = preg_replace('#/sessions/moodle-event/?$#', '/sessions/moodle-events', trim($backendurl), 1, $count);

        return $count === 1 ? $url : '';
    }

    /**
     * Por qué no sirve una dirección del backend, o null si sirve o está vacía.
     * Es la misma regla que `events_url()`, dicha con el nombre de la cadena que
     * la explica: la usan el control al guardar y el aviso de los ajustes cuando
     * lo guardado antes de la 0.3.31 deja el monitoreo apagado.
     *
     * @param string $backendurl El valor del ajuste `backendurl`.
     * @return string|null 'urlinsecure', 'backendurlinvalid' o null.
     */
    public static function backend_url_problem(string $backendurl): ?string {
        if (trim($backendurl) === '') {
            return null;
        }
        if (!self::is_secure_url($backendurl)) {
            return 'urlinsecure';
        }
        return self::events_url($backendurl) === '' ? 'backendurlinvalid' : null;
    }
}
