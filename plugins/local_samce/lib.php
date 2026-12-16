<?php
/**
 * Callbacks de Moodle para local_samce.
 *
 * @package   local_samce
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Agrega el link al panel de supervisión SAMCE en la navegación del curso,
 * visible únicamente para quien tenga local/samce:viewpanel en ese
 * contexto (docentes del curso). Moodle llama a esta función
 * automáticamente por convención de nombre — no requiere registro en
 * db/hooks.php.
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context_course $context
 */
function local_samce_extend_navigation_course(navigation_node $navigation, stdClass $course, context_course $context) {
    if (!has_capability('local/samce:viewpanel', $context)) {
        return;
    }

    $url = new moodle_url('/local/samce/launch.php', ['courseid' => $course->id]);

    $navigation->add(
        get_string('viewpanel', 'local_samce'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        'local_samce_launch',
        new pix_icon('i/report', '')
    );
}

/**
 * Antes de borrar un cuestionario (incluido cuando se borra el curso entero:
 * Moodle borra cada módulo por este mismo camino) limpia las preferencias de
 * usuario del complemento atadas a sus intentos, que si no quedan huérfanas
 * para siempre (revisión externa del 28/09/2026, punto 8).
 *
 * Tiene que ser `pre_course_module_delete` y no un observer de
 * `course_module_deleted`: para cuando ese evento se dispara,
 * `quiz_delete_instance()` ya borró `quiz_attempts`, así que no quedaría de
 * dónde sacar los intentos del cuestionario. Moodle llama a esta función
 * automáticamente por convención de nombre, antes de borrar la instancia.
 *
 * No puede fallar la eliminación del cuestionario: cualquier error se
 * registra y se sigue de largo.
 *
 * @param stdClass $cm El course_module que se va a borrar.
 */
function local_samce_pre_course_module_delete(stdClass $cm) {
    global $DB;

    if (empty($cm->modname) || $cm->modname !== 'quiz' || empty($cm->instance)) {
        return;
    }

    try {
        $attemptids = array_map('intval',
            $DB->get_fieldset_select('quiz_attempts', 'id', 'quiz = ?', [$cm->instance]));
        $names = \local_samce\preference_cleanup::names_for_quiz((int) $cm->id, $attemptids);

        list($insql, $params) = $DB->get_in_or_equal($names);
        $DB->delete_records_select('user_preferences', "name $insql", $params);
    } catch (\Throwable $e) {
        debugging('local_samce: no se pudieron limpiar las preferencias del cuestionario borrado: ' .
            $e->getMessage(), DEBUG_NORMAL);
    }
}

/**
 * Agrega el link al panel general SAMCE (todos los cursos donde el usuario
 * tiene local/samce:viewpanel) a la navegación global, para que el docente
 * pueda acceder sin depender de estar parado en un curso puntual. Moodle
 * llama a esta función automáticamente por convención de nombre, igual que
 * local_samce_extend_navigation_course().
 *
 * get_user_capability_course() resuelve de una sola consulta en qué cursos
 * tiene la capability, así que no hace falta guardar en ningún lado la
 * relación docente-curso: Moodle sigue siendo la única fuente de verdad.
 *
 * @param global_navigation $navigation
 */
function local_samce_extend_navigation(global_navigation $navigation) {
    global $USER;

    if (!isloggedin() || isguestuser()) {
        return;
    }

    $courses = get_user_capability_course('local/samce:viewpanel', $USER->id, true, 'shortname,fullname');
    if (empty($courses)) {
        return;
    }

    $url = new moodle_url('/local/samce/launch_global.php');

    $navigation->add(
        get_string('viewpanelgeneral', 'local_samce'),
        $url,
        navigation_node::TYPE_CUSTOM,
        null,
        'local_samce_launch_global',
        new pix_icon('i/report', '')
    );
}

/**
 * Sirve el logo de la institución. Moodle llama a esta función automáticamente
 * por convención de nombre cuando piden un archivo del complemento.
 *
 * Sin require_login() a propósito, como el logo del sitio en core_admin: el panel
 * vive en otro dominio y pide la imagen sin la sesión de Moodle, y un logo es
 * público. Cualquier otra área o contexto no existe.
 *
 * @param stdClass|null $course
 * @param stdClass|null $cm
 * @param context $context
 * @param string $filearea
 * @param array $args La revisión, que solo cambia la dirección, y el nombre del archivo.
 * @param bool $forcedownload
 * @param array $options
 * @return bool false si no hay nada que servir: Moodle responde que no existe.
 */
function local_samce_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    if ($context->contextlevel != CONTEXT_SYSTEM || $filearea !== \local_samce\institution::LOGO_AREA) {
        return false;
    }
    $file = \local_samce\institution::logo_file();
    // Solo PNG o JPG: un SVG servido desde el dominio del campus podría ejecutar
    // código al abrirlo (auditoría del Sprint 5, H5).
    if ($file === null || $file->get_filename() !== end($args) ||
            !\local_samce\institution::is_logo($file->get_filename(), $file->get_mimetype())) {
        return false;
    }
    send_stored_file($file, DAYSECS, 0, $forcedownload, ['cacheability' => 'public'] + $options);
}
