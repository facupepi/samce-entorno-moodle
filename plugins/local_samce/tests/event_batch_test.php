<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/samce/classes/event_batch.php');
require_once($CFG->dirroot . '/local/samce/classes/token_signer.php');

/**
 * Tests de event_batch. No extiende advanced_testcase a propósito: la clase
 * no toca ninguna API de Moodle, así que no necesita bootstrap de base de
 * datos (mismo criterio que token_signer_test).
 *
 * @package local_samce
 * @covers \local_samce\event_batch
 */
class event_batch_test extends \PHPUnit\Framework\TestCase {

    private function batch(array $events): string {
        return json_encode($events);
    }

    private function event(array $override = []): array {
        return array_merge(['seq' => 1, 't' => 1790000000000, 'type' => 'focus_lost', 'data' => new \stdClass()], $override);
    }

    public function test_valid_batch_is_returned_clean(): void {
        $clean = event_batch::parse($this->batch([
            $this->event(),
            $this->event(['seq' => 2, 'type' => 'clipboard', 'data' => ['action' => 'paste', 'length' => 80]]),
        ]));

        $this->assertCount(2, $clean);
        $this->assertSame(1, $clean[0]['seq']);
        $this->assertSame('clipboard', $clean[1]['type']);
        $this->assertSame(80, $clean[1]['data']->length);
    }

    /**
     * Un data vacío tiene que seguir siendo un objeto al volver a
     * serializarse: como lista, el backend rechazaría el lote entero.
     */
    public function test_empty_data_stays_an_object_when_reserialized(): void {
        $clean = event_batch::parse('[{"seq":1,"t":1790000000000,"type":"focus_lost","data":{}}]');

        $this->assertSame('[{"seq":1,"t":1790000000000,"type":"focus_lost","data":{}}]', json_encode($clean));
    }

    public function test_missing_data_becomes_an_empty_object(): void {
        $clean = event_batch::parse('[{"seq":1,"t":1790000000000,"type":"focus_lost"}]');

        $this->assertSame('{}', json_encode($clean[0]['data']));
    }

    public function test_invalid_json_is_rejected(): void {
        $this->assertNull(event_batch::parse('esto no es json'));
        $this->assertNull(event_batch::parse('{"seq":1}'));
        $this->assertNull(event_batch::parse('[]'));
        $this->assertNull(event_batch::parse('["texto"]'));
    }

    public function test_too_many_events_is_rejected(): void {
        $events = [];
        for ($i = 1; $i <= event_batch::MAX_EVENTS + 1; $i++) {
            $events[] = $this->event(['seq' => $i]);
        }

        $this->assertNull(event_batch::parse($this->batch($events)));
    }

    public function test_the_maximum_batch_size_is_accepted(): void {
        $events = [];
        for ($i = 1; $i <= event_batch::MAX_EVENTS; $i++) {
            $events[] = $this->event(['seq' => $i]);
        }

        $this->assertCount(event_batch::MAX_EVENTS, event_batch::parse($this->batch($events)));
    }

    public function test_unknown_type_is_rejected(): void {
        $this->assertNull(event_batch::parse($this->batch([$this->event(['type' => 'keylogger'])])));
    }

    public function test_every_allowed_type_is_accepted(): void {
        foreach (event_batch::ALLOWED_TYPES as $type) {
            $this->assertNotNull(event_batch::parse($this->batch([$this->event(['type' => $type])])), $type);
        }
    }

    public function test_invalid_seq_or_timestamp_is_rejected(): void {
        $this->assertNull(event_batch::parse($this->batch([$this->event(['seq' => 0])])));
        $this->assertNull(event_batch::parse($this->batch([$this->event(['seq' => '1'])])));
        $this->assertNull(event_batch::parse($this->batch([$this->event(['seq' => 1.5])])));
        $this->assertNull(event_batch::parse($this->batch([$this->event(['t' => 0])])));
        $this->assertNull(event_batch::parse($this->batch([$this->event(['t' => null])])));
    }

    // Punto 3 de la revisión externa del 23/09/2026: sin este tope, un `t`
    // corrupto pasaba esta validación y sólo se descubría al insertarlo en
    // el backend, donde traba la cola del alumno para siempre.
    public function test_timestamp_out_of_the_valid_timestamp_range_is_rejected(): void {
        $this->assertNull(event_batch::parse($this->batch([$this->event(['t' => 2208988800000])]))); // año 2040.
        $this->assertNotNull(event_batch::parse($this->batch([$this->event(['t' => event_batch::MIN_EVENT_TIMESTAMP_MS])])));
        $this->assertNotNull(event_batch::parse($this->batch([$this->event(['t' => event_batch::MAX_EVENT_TIMESTAMP_MS])])));
    }

    public function test_data_that_is_not_an_object_is_rejected(): void {
        $this->assertNull(event_batch::parse('[{"seq":1,"t":1790000000000,"type":"focus_lost","data":"texto"}]'));
        $this->assertNull(event_batch::parse('[{"seq":1,"t":1790000000000,"type":"focus_lost","data":[1,2]}]'));
    }

    public function test_a_batch_with_only_an_oversized_event_ends_up_empty_and_is_rejected(): void {
        $big = ['x' => str_repeat('a', event_batch::MAX_DATA_BYTES)];

        $this->assertNull(event_batch::parse($this->batch([$this->event(['data' => $big])])));
    }

    // Punto 26: un evento con el data demasiado grande se descarta él solo, sin
    // tirar los eventos limpios que van al lado.
    public function test_an_oversized_event_is_dropped_alone(): void {
        $big = ['x' => str_repeat('a', event_batch::MAX_DATA_BYTES)];
        $dropped = 0;

        $clean = event_batch::parse($this->batch([
            $this->event(['seq' => 1]),
            $this->event(['seq' => 2, 'data' => $big]),
            $this->event(['seq' => 3]),
        ]), $dropped);

        $this->assertCount(2, $clean);
        $this->assertSame([1, 3], [$clean[0]['seq'], $clean[1]['seq']]);
        $this->assertSame(1, $dropped);
    }

    public function test_an_invalid_qtype_is_trimmed_from_the_event_not_the_batch(): void {
        $clean = event_batch::parse($this->batch([
            $this->event(['seq' => 1, 'type' => 'key_activity', 'data' => ['slot' => 2, 'qtype' => str_repeat('a', 1900), 'inserts' => 4]]),
            $this->event(['seq' => 2, 'type' => 'clipboard', 'data' => ['slot' => 'uno', 'qtype' => 'essay', 'length' => 9]]),
            $this->event(['seq' => 3, 'type' => 'key_activity', 'data' => ['slot' => 1, 'qtype' => 'essay']]),
        ]));

        $this->assertCount(3, $clean);
        $this->assertFalse(isset($clean[0]['data']->qtype), 'el qtype enorme se saca');
        $this->assertSame(2, $clean[0]['data']->slot);
        $this->assertSame(4, $clean[0]['data']->inserts, 'el resto del evento queda');
        $this->assertFalse(isset($clean[1]['data']->slot), 'un slot que no es entero se saca');
        $this->assertSame('essay', $clean[1]['data']->qtype);
        $this->assertSame('essay', $clean[2]['data']->qtype);
    }

    public function test_a_broken_envelope_still_rejects_the_whole_batch(): void {
        $this->assertNull(event_batch::parse($this->batch([$this->event(), $this->event(['seq' => 2, 'type' => 'keylogger'])])));
        $this->assertNull(event_batch::parse($this->batch([$this->event(), $this->event(['seq' => 0])])));
    }

    // Punto 22 de la revisión externa: el tope de la suma tiene que ser el mismo
    // que el del backend, para que un lote que el plugin firma nunca se rechace
    // por tamaño del otro lado.
    public function test_a_batch_whose_data_adds_up_past_the_limit_is_rejected(): void {
        $events = [];
        for ($i = 1; $i <= event_batch::MAX_EVENTS; $i++) {
            $events[] = $this->event(['seq' => $i, 'type' => 'clipboard', 'data' => ['x' => str_repeat('a', 1400)]]);
        }

        $this->assertNull(event_batch::parse($this->batch($events)));
    }

    public function test_a_batch_just_under_the_total_limit_is_accepted(): void {
        $per = intdiv(event_batch::MAX_BATCH_DATA_BYTES, event_batch::MAX_EVENTS) - strlen('{"x":""}') - 4;
        $events = [];
        for ($i = 1; $i <= event_batch::MAX_EVENTS; $i++) {
            $events[] = $this->event(['seq' => $i, 'type' => 'clipboard', 'data' => ['x' => str_repeat('a', $per)]]);
        }

        $this->assertCount(event_batch::MAX_EVENTS, event_batch::parse($this->batch($events)));
    }

    /**
     * La lista de tipos tiene que ser la misma que la del backend. tests/event_types.txt
     * es el mismo archivo en los dos repos (samce-backend: handlers/testdata/event_types.txt):
     * este test compara el código con la copia de este repo.
     */
    public function test_allowed_types_match_the_shared_reference_list(): void {
        $lines = file(__DIR__ . '/event_types.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $fromfile = array_map('trim', $lines);

        $missing = array_diff(event_batch::ALLOWED_TYPES, $fromfile);
        $extra = array_diff($fromfile, event_batch::ALLOWED_TYPES);
        $this->assertSame([], array_values($missing), 'en el código pero no en tests/event_types.txt');
        $this->assertSame([], array_values($extra), 'en tests/event_types.txt pero no en el código');
    }

    public function test_a_single_bad_event_rejects_the_whole_batch(): void {
        $this->assertNull(event_batch::parse($this->batch([$this->event(), $this->event(['type' => 'keylogger', 'seq' => 2])])));
    }

    public function test_events_url_is_derived_from_the_backend_url(): void {
        $this->assertSame(
            'https://backend.example/sessions/moodle-events',
            event_batch::events_url('https://backend.example/sessions/moodle-event')
        );
        $this->assertSame(
            'https://backend.example/sessions/moodle-events',
            event_batch::events_url('  https://backend.example/sessions/moodle-event/ ')
        );
    }

    public function test_events_url_is_empty_when_the_backend_url_has_another_shape(): void {
        $this->assertSame('', event_batch::events_url(''));
        $this->assertSame('', event_batch::events_url('https://backend.example/otra/ruta'));
        $this->assertSame('', event_batch::events_url('https://backend.example/sessions/moodle-events'));
    }

    public function test_only_https_or_this_computer_are_secure(): void {
        foreach (['https://backend.example/sessions/moodle-event', ' HTTPS://backend.example/x', 'http://localhost:8080/x',
                'http://127.0.0.1/x', 'http://host.docker.internal:8080/sessions/moodle-event'] as $url) {
            $this->assertTrue(event_batch::is_secure_url($url), $url);
        }
        foreach (['', 'http://backend.example/sessions/moodle-event', 'http://localhost.backend.example/x',
                'http://backend.example/?x=localhost', 'http://localhost@backend.example/x', 'ftp://localhost/x',
                'backend.example/x', '//backend.example/x'] as $url) {
            $this->assertFalse(event_batch::is_secure_url($url), $url);
        }
    }

    public function test_nothing_is_sent_to_an_address_without_https(): void {
        $this->assertSame('', event_batch::events_url('http://backend.example/sessions/moodle-event'));
        $this->assertSame('http://localhost:8080/sessions/moodle-events',
            event_batch::events_url('http://localhost:8080/sessions/moodle-event'));
    }

    /**
     * El aviso de los ajustes (auditoría del Sprint 5, H4) usa esta regla para
     * decir que un valor guardado antes de la 0.3.31 deja el monitoreo apagado.
     */
    public function test_the_backend_url_problem_says_why_monitoring_is_off(): void {
        $this->assertNull(event_batch::backend_url_problem(''));
        $this->assertNull(event_batch::backend_url_problem('  '));
        $this->assertNull(event_batch::backend_url_problem('https://backend.example/sessions/moodle-event'));
        $this->assertNull(event_batch::backend_url_problem('http://host.docker.internal:8080/sessions/moodle-event'));
        $this->assertSame('urlinsecure', event_batch::backend_url_problem('http://samce.intranet/sessions/moodle-event'));
        $this->assertSame('urlinsecure', event_batch::backend_url_problem('http://192.168.0.10/sessions/moodle-event'));
        $this->assertSame('backendurlinvalid', event_batch::backend_url_problem('https://backend.example/otra/ruta'));
    }

    /**
     * El lote firmado que sale de acá es el que verifica el backend: el
     * payload tiene que llevar los eventos como lista de objetos.
     */
    public function test_signed_batch_carries_events_as_a_list_of_objects(): void {
        $clean = event_batch::parse('[{"seq":1,"t":1790000000000,"type":"focus_lost","data":{}}]');
        $token = token_signer::sign([
            'event_type' => 'interaction_events',
            'moodle_attempt_id' => 42,
            'events' => $clean,
            'iat' => 1000,
            'exp' => 1060,
        ], 'secreto');

        $payload = base64_decode(strtr(explode('.', $token)[0], '-_', '+/'));

        $this->assertStringContainsString('"events":[{"seq":1,"t":1790000000000,"type":"focus_lost","data":{}}]', $payload);
    }
}
