<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/samce/classes/event_batch.php');

/**
 * Tests de las cadenas que dependen de una regla del código: que el mensaje de
 * https rechazado nombre todas las direcciones de la propia computadora que se
 * aceptan (auditoría del Sprint 5, H7) y que los dos idiomas tengan las mismas
 * cadenas. Leen los archivos de idioma sin Moodle.
 *
 * @package local_samce
 * @covers \local_samce\event_batch
 */
class lang_test extends \PHPUnit\Framework\TestCase {

    private function strings(string $lang): array {
        global $CFG;
        $string = [];
        include($CFG->dirroot . '/local/samce/lang/' . $lang . '/local_samce.php');
        return $string;
    }

    public function test_the_https_message_names_every_local_address(): void {
        foreach (['es', 'en'] as $lang) {
            $strings = $this->strings($lang);
            foreach (['urlinsecure', 'panelurloff', 'panelurl_desc'] as $key) {
                foreach (event_batch::LOCAL_HOSTS as $host) {
                    $this->assertStringContainsString($host, $strings[$key], "$lang/$key");
                }
            }
        }
    }

    /**
     * Lo que el aviso al alumno tiene que informar (docs/privacy.md §4 del
     * backend): que hay un análisis automático con un nivel de riesgo, quién
     * accede y que la huella publicada no se borra.
     */
    public function test_the_notice_says_what_is_done_with_the_data(): void {
        $must = [
            'es' => ['sistema automático', 'nivel de riesgo', 'personal del campus autorizado', 'Blockchain Federal Argentina', 'no se puede borrar'],
            'en' => ['automatic system', 'risk level', 'campus staff authorised', 'Blockchain Federal Argentina', 'cannot be deleted'],
        ];
        foreach ($must as $lang => $phrases) {
            $notice = $this->strings($lang)['consentnoticebody'];
            foreach ($phrases as $phrase) {
                $this->assertStringContainsString($phrase, $notice, $lang);
            }
        }
    }

    public function test_both_languages_have_the_same_strings(): void {
        $es = array_keys($this->strings('es'));
        $en = array_keys($this->strings('en'));
        sort($es);
        sort($en);
        $this->assertSame($es, $en);
    }
}
