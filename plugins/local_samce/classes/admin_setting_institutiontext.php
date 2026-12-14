<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

/**
 * Un texto de los datos de la institución. Rechaza al guardar lo que el backend
 * iba a descartar: un texto demasiado largo, con HTML, o un sitio sin https.
 *
 * No tiene test propio, por lo mismo que admin_setting_backendurl: la regla es
 * `institution::error()`, que sí se prueba sin Moodle.
 *
 * @package local_samce
 */
class admin_setting_institutiontext extends \admin_setting_configtext {

    /** @var int */
    private $maxlength;
    /** @var bool */
    private $web;

    /**
     * @param string $name Nombre del ajuste, sin el del complemento. Sus textos son esa cadena y la misma con `_desc`.
     * @param int $maxlength Cuántas letras admite.
     * @param bool $web Si es una dirección https.
     */
    public function __construct(string $name, int $maxlength, bool $web = false) {
        $this->maxlength = $maxlength;
        $this->web = $web;
        parent::__construct('local_samce/' . $name, get_string($name, 'local_samce'),
            get_string($name . '_desc', 'local_samce'), '', $web ? PARAM_URL : PARAM_TEXT, 50);
    }

    /**
     * @param mixed $data El valor que se intenta guardar.
     * @return string|true true si pasa; un mensaje de error si no.
     */
    public function validate($data) {
        // Primero lo propio: el mensaje de Moodle para una dirección mal escrita no dice qué falta.
        $error = institution::error((string) $data, $this->maxlength, $this->web);
        return $error === null ? parent::validate($data) : get_string($error, 'local_samce', $this->maxlength);
    }
}
