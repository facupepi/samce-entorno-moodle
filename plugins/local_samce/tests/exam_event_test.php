<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/samce/classes/token_signer.php');
require_once($CFG->dirroot . '/local/samce/classes/event_batch.php');
require_once($CFG->dirroot . '/local/samce/classes/plain_name.php');
require_once($CFG->dirroot . '/local/samce/classes/backend_notifier.php');
require_once($CFG->dirroot . '/local/samce/classes/capture_watch.php');
require_once($CFG->dirroot . '/local/samce/classes/observer.php');
require_once($CFG->dirroot . '/local/samce/classes/task/retry_exam_event.php');
require_once($CFG->dirroot . '/local/samce/classes/task/send_capture_status.php');

/**
 * Tests del recorrido de un aviso: lo que manda el observer, lo que queda en la
 * cola de Moodle cuando falla y lo que hace la tarea al correr. Usan los
 * reemplazos de dev/moodle-stubs, así que dentro de un Moodle se saltean.
 *
 * @package local_samce
 * @covers \local_samce\observer
 * @covers \local_samce\task\retry_exam_event
 * @covers \local_samce\task\send_capture_status
 */
class exam_event_test extends \PHPUnit\Framework\TestCase {

    protected function setUp(): void {
        global $DB;
        if (!class_exists('moodle_stub', false)) {
            $this->markTestSkipped('Necesita los reemplazos de dev/moodle-stubs.');
        }
        \moodle_stub::reset();
        $DB = new class {
            public function get_field() {
                return '3600';
            }
            public function count_records() {
                return 5;
            }
        };
    }

    /** Abre un intento con el backend contestando eso, y devuelve la tarea encolada. */
    private function start_with_answer(int $errno, int $httpcode): ?\core\task\adhoc_task {
        \moodle_stub::$answer = [$errno, $httpcode];
        observer::quiz_attempt_started(new \mod_quiz\event\attempt_started());
        return \moodle_stub::$queue[0] ?? null;
    }

    public function test_the_notice_carries_the_names_as_plain_text(): void {
        $this->assertNull($this->start_with_answer(0, 200));
        [[, $claims]] = \moodle_stub::$posts;
        $this->assertSame('Higiene & Seguridad', $claims['quiz_name']);
        $this->assertSame('Ana Pérez', $claims['student_name']);
    }

    public function test_the_name_of_the_student_is_not_queued_and_the_retry_reads_it_again(): void {
        $task = $this->start_with_answer(28, 0);
        $this->assertNotNull($task);
        $this->assertStringNotContainsString('Ana', json_encode($task->get_custom_data(), JSON_UNESCAPED_UNICODE));

        \moodle_stub::$answer = [0, 200];
        $task->execute();
        $this->assertCount(2, \moodle_stub::$posts);
        [[, $first], [, $second]] = \moodle_stub::$posts;
        unset($first['iat'], $first['exp'], $second['iat'], $second['exp']);
        ksort($first);
        ksort($second);
        $this->assertSame($first, $second);
    }

    public function test_a_notice_that_can_never_be_accepted_is_not_retried(): void {
        $this->assertNull($this->start_with_answer(0, 400));

        $task = new task\retry_exam_event();
        $task->set_custom_data(['moodle_attempt_id' => 100, 'moodle_user_id' => 7]);
        $task->execute();
        $this->assertStringContainsString('moodle_attempt_id=100', implode(\moodle_stub::$log));
    }

    public function test_the_retry_fails_while_the_backend_does_not_answer(): void {
        $task = $this->start_with_answer(0, 503);
        $this->expectException(\moodle_exception::class);
        $task->execute();
    }

    public function test_nothing_queued_leaves_after_the_capture_is_turned_off(): void {
        $notice = $this->start_with_answer(0, 503);
        capture_watch::report(7, 100, capture_watch::STATE_NO_START);
        $status = \moodle_stub::$queue[1];
        \moodle_stub::$posts = [];
        \moodle_stub::$config['capture_enabled'] = '0';
        $notice->execute();
        $status->execute();
        $this->assertSame([], \moodle_stub::$posts);
    }

    public function test_without_configuration_the_discard_is_logged(): void {
        $task = $this->start_with_answer(0, 503);
        \moodle_stub::$config['backendurl'] = '';
        $task->execute();
        $this->assertCount(1, \moodle_stub::$posts);
        $this->assertCount(1, \moodle_stub::$log);
    }

    public function test_a_retried_capture_status_repeats_its_seq(): void {
        capture_watch::report(7, 100, capture_watch::STATE_NO_START);
        [$task] = \moodle_stub::$queue;
        $task->execute();
        usleep(2000);
        $task->execute();
        [[$url, $first], [, $second]] = \moodle_stub::$posts;
        $this->assertStringEndsWith('/sessions/moodle-events', $url);
        $this->assertGreaterThan(0, $first['events'][0]['seq']);
        $this->assertSame($first['events'], $second['events']);
    }

    public function test_a_late_capture_status_is_dropped_with_a_trace(): void {
        capture_watch::report(7, 100, capture_watch::STATE_NO_START);
        \moodle_stub::$answer = [0, 409];
        \moodle_stub::$queue[0]->execute();
        $this->assertStringContainsString('HTTP 409', implode(\moodle_stub::$log));
    }
}
