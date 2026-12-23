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

    /** F197: lo que `url.Parse` del backend rechaza no se puede guardar ni viaja. */
    public function test_a_website_the_backend_would_reject_is_not_saved_nor_sent(): void {
        foreach (['https://exa mple.com', 'https://exa%mple.com', 'https://campus.example/%zz',
                'https://campus.example/100%', 'https://campus.example/a#%g1', 'https://exa%41mple.com',
                'https://exa\\mple.com', 'https://exa{mple}.com', 'https://[campus].example', 'https://[abc]/',
                'https://campus.example:abc/', 'https://a:1:2/', 'https://:443/x'] as $value) {
            $this->assertSame('institutionnothttps', institution::error($value, 255, true), $value);
            $this->assertSame(['name' => 'Instituto', 'contact' => 'a@i.example'],
                institution::claim('Instituto', $value, 'a@i.example', ''), $value);
            $this->assertFalse(institution::logo_url_ok($value), $value);
        }
        // Lo que Go sí lee se sigue aceptando: escapes bien escritos, «%» en la consulta, puerto, IPv6 y acentos.
        foreach (['https://campus.example/sede%20central', 'https://campus.example/?q=100%',
                'https://campus.example:8443/a b#c%C3%B1', 'https://[2001:db8::1]:8443/', 'https://ñandú.edu.ar'] as $value) {
            $this->assertNull(institution::error($value, 255, true), $value);
        }
    }

    /** Un dato guardado sin pasar por los ajustes no hace que el backend descarte el bloque. */
    public function test_a_stored_value_the_backend_would_reject_does_not_travel(): void {
        $this->assertSame(['name' => 'Instituto'], institution::claim('Instituto', 'http://i.example', '<a>', ''));
        $this->assertNull(institution::claim(str_repeat('a', institution::NAME_MAX + 1), '', 'a@i.example', ''));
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

    /** El backend recorta también los espacios Unicode: un nombre hecho solo de ellos es un nombre vacío. */
    public function test_unicode_spaces_are_trimmed_like_the_backend_does(): void {
        foreach (["\u{00A0}", "\u{3000}", " \u{00A0}\u{2003} "] as $blank) {
            $this->assertNull(institution::error($blank, 120), json_encode($blank));
            $this->assertNull(institution::claim($blank, 'https://i.example', '', ''), json_encode($blank));
            $this->assertSame('', institution::controller('', $blank, 'a@i.example', '(sin contacto)'), json_encode($blank));
        }
        $this->assertSame(['name' => "Instituto\u{00A0}Uno"], institution::claim("\u{00A0}Instituto\u{00A0}Uno\u{3000}", '', '', ''));
    }

    /**
     * Auditoría del Sprint 5, H1: un logo que el backend rechaza viaja sin el
     * logo, en lugar de hacer que se descarte la institución entera.
     */
    public function test_a_logo_the_backend_would_reject_does_not_travel(): void {
        foreach (['http://192.168.0.10/pluginfile.php/1/local_samce/institutionlogo/1/l.png',
                'http://campus.intranet/pluginfile.php/1/local_samce/institutionlogo/1/l.png',
                'http://host.docker.internal/pluginfile.php/l.png',
                'https://campus.example/' . str_repeat('%C3%B1', 90) . '.png',
                'https://usuario@campus.example/l.png', 'campus.example/l.png'] as $logo) {
            $this->assertSame(['name' => 'Instituto', 'url' => 'https://i.example'],
                institution::claim('Instituto', 'https://i.example', '', $logo), $logo);
        }
    }

    public function test_a_logo_from_https_or_this_computer_travels(): void {
        foreach (['https://campus.example/pluginfile.php/1/local_samce/institutionlogo/1/l.png',
                'http://localhost:8080/pluginfile.php/1/local_samce/institutionlogo/1/l.png',
                'http://127.0.0.1/pluginfile.php/l.png',
                'https://campus.example/' . str_repeat('a', institution::LOGO_URL_MAX - 27) . '.png'] as $logo) {
            $this->assertTrue(institution::logo_url_ok($logo), $logo);
            $this->assertSame($logo, institution::claim('Instituto', '', '', $logo)['logo_url'] ?? null, $logo);
        }
    }

    /** Auditoría del Sprint 5, H5: el SVG queda afuera por el tipo, no solo por la extensión. */
    public function test_only_png_or_jpg_are_logos(): void {
        $this->assertTrue(institution::is_logo('logo.png', 'image/png'));
        $this->assertTrue(institution::is_logo('Logo.JPG', 'image/jpeg', 'image/jpeg'));
        $this->assertTrue(institution::is_logo('logo.jpeg', 'IMAGE/JPEG'));
        $this->assertFalse(institution::is_logo('logo.svg', 'image/svg+xml'));
        $this->assertFalse(institution::is_logo('logo.png', 'image/svg+xml'));
        $this->assertFalse(institution::is_logo('logo.png', 'image/png', 'image/svg+xml'));
        $this->assertFalse(institution::is_logo('logo.svg', 'image/png'));
        $this->assertFalse(institution::is_logo('logo.webp', 'image/webp'));
        $this->assertFalse(institution::is_logo('logo', 'image/png'));
        $this->assertFalse(institution::is_logo('logo.png'));
        $this->assertFalse(institution::is_logo('logo.png', ''));
    }

    public function test_the_notice_names_the_controller_then_the_institution(): void {
        $this->assertSame('Oficina de Datos', institution::controller(' Oficina de Datos ', 'Instituto', 'a@i.example', '(sin contacto)'));
        $this->assertSame('Instituto, a@i.example', institution::controller('', 'Instituto', 'a@i.example', '(sin contacto)'));
        // Sin contacto el aviso tiene que decirlo: si no, el alumno no sabe ante quién ejercer sus derechos.
        $this->assertSame('Instituto (sin contacto)', institution::controller(' ', 'Instituto', '', '(sin contacto)'));
        $this->assertSame('', institution::controller('', '', 'a@i.example', '(sin contacto)'));
    }
}
