<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/samce/classes/token_signer.php');

/**
 * Tests de token_signer. No extiende advanced_testcase a propósito: la
 * clase no toca ninguna API de Moodle, así que no necesita bootstrap de
 * base de datos.
 *
 * @package local_samce
 * @covers \local_samce\token_signer
 */
class token_signer_test extends \PHPUnit\Framework\TestCase {

    private function base64url_decode(string $data): string {
        $padded = str_pad($data, strlen($data) % 4 === 0 ? strlen($data) : strlen($data) + 4 - strlen($data) % 4, '=');
        return base64_decode(strtr($padded, '-_', '+/'));
    }

    public function test_sign_produces_two_dot_separated_parts(): void {
        $token = token_signer::sign(['username' => 'docente.demo'], 'secreto');
        $parts = explode('.', $token);

        $this->assertCount(2, $parts);
    }

    public function test_sign_payload_roundtrips_to_original_claims(): void {
        $claims = [
            'moodle_user_id' => 42,
            'username' => 'docente.demo',
            'course_id' => 2,
            'role' => 'docente',
            'iat' => 1000,
            'exp' => 1060,
        ];

        $token = token_signer::sign($claims, 'secreto');
        [$payloadPart] = explode('.', $token, 2);
        $decoded = json_decode($this->base64url_decode($payloadPart), true);

        $this->assertSame($claims, $decoded);
    }

    public function test_sign_is_verifiable_with_same_secret(): void {
        $secret = 'secreto-compartido';
        $token = token_signer::sign(['username' => 'docente.demo'], $secret);
        [$payloadPart, $signaturePart] = explode('.', $token, 2);

        $payload = $this->base64url_decode($payloadPart);
        $expectedSignature = $this->base64url_decode($signaturePart);
        $recomputed = hash_hmac('sha256', $payload, $secret, true);

        $this->assertTrue(hash_equals($expectedSignature, $recomputed));
    }

    public function test_sign_differs_with_different_secret(): void {
        $tokenA = token_signer::sign(['username' => 'docente.demo'], 'secreto-a');
        $tokenB = token_signer::sign(['username' => 'docente.demo'], 'secreto-b');

        $this->assertNotSame($tokenA, $tokenB);
    }

    /**
     * La dirección entera tiene que quedar con margen bajo los 14 KB de Vercel, y
     * el token que lleva, dentro de los 16 KiB de cuerpo que lee el backend.
     */
    public function test_a_launch_url_has_to_fit_in_the_panel_server(): void {
        $prefix = 'https://panel.example/?token=';
        $largest = $prefix . str_repeat('a', token_signer::MAX_LAUNCH_URL_CHARS - strlen($prefix));
        $this->assertTrue(token_signer::fits_launch($largest));
        $this->assertFalse(token_signer::fits_launch($largest . 'a'));
        $this->assertLessThanOrEqual(14000 - 1000, strlen($largest));
        $this->assertLessThanOrEqual(16 * 1024, strlen(json_encode(['token' => $largest])));
        // Lo que daba 414: una dirección de más de 14 KB.
        $this->assertFalse(token_signer::fits_launch($prefix . str_repeat('a', 14 * 1024)));
    }

    public function test_token_has_no_padding_or_url_unsafe_characters(): void {
        $token = token_signer::sign(['username' => 'docente/demo+raro'], 'secreto');

        $this->assertStringNotContainsString('=', $token);
        $this->assertStringNotContainsString('+', $token);
        $this->assertStringNotContainsString('/', $token);
    }
}
