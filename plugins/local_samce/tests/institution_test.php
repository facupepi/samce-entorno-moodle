<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/samce/classes/institution.php');

/**
 * Tests de las reglas de los datos de la institución que no dependen de Moodle:
 * qué se puede guardar, qué viaja en el lanzamiento y a quién nombra el aviso.
 * Los topes son los mismos que valida samce-backend.
 *
 * @package local_samce
 * @covers \local_samce\institution
 */
class institution_test extends \PHPUnit\Framework\TestCase {

    public function test_an_empty_value_is_always_valid(): void {
        $this->assertNull(institution::error('', 10));
        $this->assertNull(institution::error('   ', 2, true));
    }

    public function test_the_length_is_counted_in_letters(): void {
        $this->assertNull(institution::error(str_repeat('ñ', institution::NAME_MAX), institution::NAME_MAX));
        $this->assertSame('institutiontoolong',
            institution::error(str_repeat('ñ', institution::NAME_MAX + 1), institution::NAME_MAX));
    }

    public function test_html_and_control_characters_are_rejected(): void {
        foreach (['<script>', 'a > b', "Uno\nDos", "Uno\tDos", "a\x00b"] as $value) {
            $this->assertSame('institutionnotplain', institution::error($value, 120), json_encode($value));
        }
        $this->assertNull(institution::error('Instituto «Ñandú» & Cía. (Córdoba)', 120));
        // Un texto que no es UTF-8 tampoco: el lanzamiento no se podría firmar.
        $this->assertSame('institutionnotplain', institution::error("Instituci\xF3n", 120));
    }

    public function test_the_website_has_to_be_https(): void {
        foreach (['https://www.ejemplo.edu.ar', 'HTTPS://ejemplo.org/sede?x=1'] as $value) {
            $this->assertNull(institution::error($value, 255, true), $value);
        }
        foreach (['http://ejemplo.org', 'www.ejemplo.org', 'javascript:alert(1)', 'https://', 'https:///x',
                'https://usuario:clave@ejemplo.org', 'ftp://ejemplo.org'] as $value) {
            $this->assertSame('institutionnothttps', institution::error($value, 255, true), $value);
        }
    }

    public function test_the_claim_has_only_what_is_set(): void {
        $this->assertSame(
            ['name' => 'Instituto', 'url' => 'https://i.example', 'contact' => 'a@i.example', 'logo_url' => 'https://c.example/l.png'],
            institution::claim(' Instituto ', 'https://i.example', 'a@i.example', 'https://c.example/l.png'));
        $this->assertSame(['name' => 'Instituto', 'contact' => 'a@i.example'],
            institution::claim('Instituto', '', 'a@i.example', ''));
    }

    public function test_without_a_name_there_is_no_claim(): void {
        $this->assertNull(institution::claim('', '', '', ''));
        $this->assertNull(institution::claim('  ', 'https://i.example', 'a@i.example', 'https://c.example/l.png'));
    }

    public function test_the_notice_names_the_controller_then_the_institution(): void {
        $this->assertSame('Oficina de Datos', institution::controller(' Oficina de Datos ', 'Instituto', 'a@i.example'));
        $this->assertSame('Instituto, a@i.example', institution::controller('', 'Instituto', 'a@i.example'));
        $this->assertSame('Instituto', institution::controller(' ', 'Instituto', ''));
        $this->assertSame('', institution::controller('', '', 'a@i.example'));
    }
}
