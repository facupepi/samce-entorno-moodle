<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/samce/classes/plain_name.php');

/**
 * Tests de plain_name: el nombre de un curso viaja como se lee en el campus, no
 * como HTML.
 *
 * @package local_samce
 * @covers \local_samce\plain_name
 */
class plain_name_test extends \PHPUnit\Framework\TestCase {

    public function test_the_entities_of_format_string_are_undone(): void {
        $this->assertSame('Física & Química', plain_name::from_html('Física &amp; Química'));
        $this->assertSame('Si x < 3', plain_name::from_html('Si x &lt; 3'));
        $this->assertSame('Álgebra "A" y \'B\'', plain_name::from_html('Álgebra &quot;A&quot; y &#039;B&#039;'));
    }

    public function test_a_plain_name_does_not_change(): void {
        foreach (['Análisis Matemático I', 'Física & Química', 'I+D', '100 % práctica'] as $name) {
            $this->assertSame($name, plain_name::from_html($name));
        }
    }

    // Con formatstringstriptags apagado, format_string() deja pasar las etiquetas.
    public function test_the_tags_do_not_travel(): void {
        $this->assertSame('Física I', plain_name::from_html('<span class="nolink">Física <em>I</em></span>'));
    }
}
