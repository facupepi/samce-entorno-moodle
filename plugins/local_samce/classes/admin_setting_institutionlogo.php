<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

/**
 * El logo de la institución. Agrega lo que el ajuste de archivos de Moodle no
 * hace: a un administrador no le aplica `maxbytes` (le muestra «Sin límite») y
 * solo mira la extensión, no si el archivo es de verdad una imagen.
 *
 * No tiene test propio, por lo mismo que admin_setting_backendurl: necesita los
 * archivos de Moodle.
 *
 * @package local_samce
 */
class admin_setting_institutionlogo extends \admin_setting_configstoredfile {

    public function __construct() {
        parent::__construct('local_samce/institutionlogo', get_string('institutionlogo', 'local_samce'),
            get_string('institutionlogo_desc', 'local_samce'), institution::LOGO_AREA, 0, [
                'maxfiles'       => 1,
                'accepted_types' => institution::LOGO_TYPES,
                'maxbytes'       => institution::LOGO_MAX_BYTES,
            ]);
    }

    /**
     * @param mixed $data El ítem del área de borrador donde quedó lo que se subió.
     * @return string Vacío si se guardó; un mensaje de error si no.
     */
    public function write_setting($data) {
        global $USER;

        if (!empty($data) && is_number($data)) {
            $files = get_file_storage()->get_area_files(\context_user::instance($USER->id)->id, 'user', 'draft',
                (int) $data, 'id', false);
            foreach ($files as $file) {
                if ($file->get_filesize() > institution::LOGO_MAX_BYTES) {
                    return get_string('institutionlogotoobig', 'local_samce');
                }
                // is_valid_image() da por buena una imagen SVG, que puede traer
                // código: además se exige PNG o JPG por el nombre, por el tipo que
                // guardó Moodle y por el contenido (auditoría del Sprint 5, H5).
                $info = $file->is_valid_image() ? $file->get_imageinfo() : false;
                if (!$info || !institution::is_logo($file->get_filename(), $file->get_mimetype(),
                        (string) ($info['mimetype'] ?? ''))) {
                    return get_string('institutionlogonotimage', 'local_samce');
                }
            }
        }
        return parent::write_setting($data);
    }
}
