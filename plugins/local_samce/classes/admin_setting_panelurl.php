<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

/**
 * El ajuste `panelurl`, que exige https salvo para la propia computadora: el
 * ingreso del docente viaja en esa dirección.
 *
 * No tiene test propio, por lo mismo que admin_setting_backendurl: la regla es
 * `event_batch::is_secure_url()`, que sí se prueba sin Moodle.
 *
 * @package local_samce
 */
class admin_setting_panelurl extends \admin_setting_configtext {

    /**
     * @param mixed $data El valor que se intenta guardar.
     * @return string|true true si pasa; un mensaje de error si no.
     */
    public function validate($data) {
        $base = parent::validate($data);
        if ($base !== true || trim((string) $data) === '') {
            return $base;
        }
        return event_batch::is_secure_url((string) $data) ? true : get_string('urlinsecure', 'local_samce');
    }
}
