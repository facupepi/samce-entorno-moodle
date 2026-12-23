<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

/**
 * Firma los tokens de lanzamiento que local_samce envía al panel docente.
 *
 * Formato: base64url(payload_json) + "." + base64url(hmac_sha256(payload_json, secret)).
 * Es el mismo formato que verifica samce-backend en
 * src/api/core/auth/launch_token.go — cualquier cambio acá tiene que
 * reflejarse ahí también.
 *
 * No depende de ninguna API de Moodle a propósito, para poder testearla de
 * forma aislada sin bootstrapear un Moodle completo.
 *
 * @package local_samce
 */
class token_signer {

    /**
     * Hasta cuántos caracteres puede medir la dirección completa del
     * lanzamiento: la del panel con el token. Vercel, que sirve el panel,
     * contesta 414 a partir de 14 KB de dirección, y el docente vería la página
     * de error de Vercel en lugar del aviso de Moodle. Con este tope queda margen.
     *
     * También deja al token dentro de los 16 KiB de cuerpo que lee el backend
     * en POST /auth/moodle/verify (handlers/request_limits.go,
     * maxTokenRequestBytes). Si alguno de los dos límites baja, este baja con él.
     */
    const MAX_LAUNCH_URL_CHARS = 13000;

    /**
     * Si el panel va a poder abrir esta dirección de lanzamiento. La general
     * lleva todos los cursos del docente, así que puede no entrar.
     *
     * @param string $url La dirección completa, con el token y sus parámetros.
     */
    public static function fits_launch(string $url): bool {
        return strlen($url) <= self::MAX_LAUNCH_URL_CHARS;
    }

    /**
     * Firma un conjunto de claims con el secreto compartido.
     *
     * @param array $claims Pares clave-valor a incluir en el payload (por
     *                       ejemplo moodle_user_id, username, course_id,
     *                       role, iat, exp).
     * @param string $secret Secreto compartido con MOODLE_LAUNCH_SECRET en
     *                        samce-backend.
     * @return string Token firmado, listo para ir en la query string del
     *                 redirect al panel.
     */
    public static function sign(array $claims, string $secret): string {
        $payload = json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $signature = hash_hmac('sha256', $payload, $secret, true);

        return self::base64url_encode($payload) . '.' . self::base64url_encode($signature);
    }

    private static function base64url_encode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
