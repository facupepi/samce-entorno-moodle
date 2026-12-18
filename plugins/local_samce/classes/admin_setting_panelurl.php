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

    /**
     * El ajuste con un aviso arriba cuando lo guardado no va cifrado: los
     * lanzamientos lo rechazan (launch.php), y un valor de antes de la 0.3.31
     * no pasó por `validate()`. Mismo criterio que admin_setting_backendurl.
     *
     * @param mixed $data El valor guardado.
     * @param string $query Lo que se busca en los ajustes.
     * @return string El HTML del ajuste.
     */
    public function output_html($data, $query = '') {
        global $OUTPUT;

        $html = parent::output_html($data, $query);
        $stored = trim((string) $this->get_setting());
        if ($stored === '' || event_batch::is_secure_url($stored)) {
            return $html;
        }
        return $OUTPUT->notification(get_string('panelurloff', 'local_samce'),
            \core\output\notification::NOTIFY_ERROR, false) . $html;
    }
}
