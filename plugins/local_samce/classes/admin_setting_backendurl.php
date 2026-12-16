<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

/**
 * El ajuste `backendurl` del plugin, con una validación extra: que la URL tenga
 * la forma exacta que `event_batch::events_url()` necesita.
 *
 * Antes, `PARAM_URL` solo exigía una URL sintácticamente válida: cualquier
 * desvío del sufijo exacto `/sessions/moodle-event` (un typo, una barra de más,
 * `moodle_event` en vez de `moodle-event`) hacía que `events_url()` devolviera
 * `''`, y ese `''` apaga TODO el monitoreo —el aviso, la captura, la puerta del
 * servidor, los avisos de captura— en silencio: la casilla `capture_enabled`
 * sigue tildada, y no queda ningún error visible para nadie (revisión externa
 * del 28/09/2026, punto 1). Esta clase rechaza guardar un valor así, con un
 * mensaje explícito, en vez de aceptar cualquier URL sintácticamente correcta.
 *
 * También rechaza una dirección sin https, salvo la de la propia computadora: por
 * ahí salen los datos del alumno.
 *
 * No tiene test propio: extiende `admin_setting_configtext` de Moodle y usa
 * `get_string()`, así que necesita el bootstrap completo que los tests "puros"
 * del plugin no tienen (igual que `hook_callbacks.php`). La parte que sí se
 * prueba sin Moodle es `event_batch::events_url()`, de la que depende
 * enteramente (`event_batch_test.php`).
 *
 * @package local_samce
 */
class admin_setting_backendurl extends \admin_setting_configtext {

    /**
     * @param mixed $data El valor que se intenta guardar.
     * @return string|true true si pasa; un mensaje de error si no.
     */
    public function validate($data) {
        $base = parent::validate($data);
        if ($base !== true) {
            return $base;
        }

        // Vacío es válido: es el valor por defecto, y hasta que no se
        // configure, el monitoreo simplemente no manda nada a ningún lado.
        $problem = event_batch::backend_url_problem((string) $data);
        return $problem === null ? true : get_string($problem, 'local_samce');
    }

    /**
     * El ajuste con un aviso arriba cuando lo que está guardado no sirve. El
     * control de `validate()` corre solo al guardar: un campus que tenía
     * `http://` antes de la 0.3.31 actualiza sin pasar por él, y desde ahí la
     * captura, el aviso y la puerta del servidor quedan apagados (auditoría del
     * Sprint 5, H4). Sin este aviso, lo único que quedaba era un `debugging()`
     * que en producción no se ve.
     *
     * @param mixed $data El valor guardado.
     * @param string $query Lo que se busca en los ajustes.
     * @return string El HTML del ajuste.
     */
    public function output_html($data, $query = '') {
        global $OUTPUT;

        $html = parent::output_html($data, $query);
        $problem = event_batch::backend_url_problem((string) $this->get_setting());
        if ($problem === null) {
            return $html;
        }
        $warning = $OUTPUT->notification(get_string('backendurloff', 'local_samce',
            get_string($problem, 'local_samce')), \core\output\notification::NOTIFY_ERROR, false);
        return $warning . $html;
    }
}
