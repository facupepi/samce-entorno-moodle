<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/samce/classes/backend_notifier.php');

/**
 * Tests de las esperas de backend_notifier. El envío en sí necesita curl de
 * Moodle; acá se fija lo que no se puede volver a romper sin querer: que el
 * aviso que corre dentro del request del alumno espere poco, y que el reintento
 * en segundo plano, donde no hay nadie esperando, espere más.
 *
 * @package local_samce
 * @covers \local_samce\backend_notifier
 */
class backend_notifier_test extends \PHPUnit\Framework\TestCase {

    public function test_the_notice_inside_the_students_request_waits_less_than_a_second(): void {
        $this->assertLessThanOrEqual(1000, backend_notifier::REQUEST_TIMEOUT_MS);
        $this->assertLessThan(backend_notifier::REQUEST_TIMEOUT_MS, backend_notifier::REQUEST_CONNECT_TIMEOUT_MS);
    }

    /**
     * Sin código HTTP no hubo respuesta, aunque curl no informe un error: es lo
     * que pasa cuando Moodle bloquea la dirección. Tiene que reintentarse.
     */
    public function test_only_an_answer_below_400_is_accepted(): void {
        foreach ([[0, 200, true], [0, 204, true], [0, 0, false], [0, 400, false], [0, 503, false], [28, 0, false], [7, 200, false]] as [$errno, $code, $want]) {
            $this->assertSame($want, backend_notifier::was_accepted($errno, $code), "errno $errno, HTTP $code");
        }
    }

    /** Un aviso mal armado o demasiado grande recibe siempre la misma respuesta. */
    public function test_only_what_can_improve_is_retried(): void {
        foreach ([[0, 0], [7, 0], [28, 200], [0, 401], [0, 403], [0, 404], [0, 429], [0, 500], [0, 503]] as [$errno, $code]) {
            $this->assertSame(backend_notifier::RETRY, backend_notifier::outcome($errno, $code), "errno $errno, HTTP $code");
        }
        foreach ([400, 409, 413, 422] as $code) {
            $this->assertSame(backend_notifier::REJECTED, backend_notifier::outcome(0, $code), "HTTP $code");
        }
        $this->assertSame(backend_notifier::SENT, backend_notifier::outcome(0, 200));
    }

    public function test_the_background_retry_is_more_patient(): void {
        $this->assertGreaterThan(backend_notifier::REQUEST_TIMEOUT_MS, backend_notifier::BACKGROUND_TIMEOUT_MS);
        $this->assertGreaterThan(backend_notifier::REQUEST_CONNECT_TIMEOUT_MS, backend_notifier::BACKGROUND_CONNECT_TIMEOUT_MS);
    }
}
