<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

/**
 * Los datos de la institución que usa SAMCE: su nombre, su sitio, su contacto y
 * su logo. Se cargan en los ajustes del complemento, viajan firmados en el
 * lanzamiento del panel, que los muestra en su barra y en su pie, y le ponen
 * nombre al responsable de los datos en el aviso al alumno.
 *
 * `error()`, `claim()` y `controller()` no usan ninguna API de Moodle, para
 * poder probarlas sin él (mismo criterio que token_signer). Las otras leen la
 * configuración.
 *
 * Los topes son los que valida samce-backend
 * (src/api/core/auth/institution.go): un dato que no los cumple hace que el
 * backend descarte la institución entera, así que se rechaza al guardarlo.
 *
 * @package local_samce
 */
class institution {

    /** Área de archivos del logo, en el contexto del sistema y con ítem 0. */
    const LOGO_AREA = 'institutionlogo';
    /** Hasta 200 KB: es una imagen de una barra de menos de 60 puntos de alto. */
    const LOGO_MAX_BYTES = 204800;
    /** Sin SVG, que puede traer código, ni WebP, que Moodle 4.5 no conoce y serviría como un archivo cualquiera. */
    const LOGO_TYPES = ['.png', '.jpg', '.jpeg'];

    const NAME_MAX = 120;
    const URL_MAX = 255;
    const CONTACT_MAX = 200;

    /**
     * Qué tiene de malo un valor, o null si se puede guardar. Vacío siempre vale.
     *
     * @param string $value El texto que se quiere guardar.
     * @param int $max Cuántas letras admite.
     * @param bool $web Si tiene que ser una dirección https.
     * @return string|null El nombre de la cadena que lo explica.
     */
    public static function error(string $value, int $max, bool $web = false): ?string {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            return 'institutiontoolong';
        }
        if (preg_match('/[<>\x00-\x1F\x7F-\x9F]/u', $value) !== 0) {
            return 'institutionnotplain';
        }
        if ($web) {
            $parts = parse_url($value);
            if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' ||
                    empty($parts['host']) || isset($parts['user'])) {
                return 'institutionnothttps';
            }
        }
        return null;
    }

    /**
     * El bloque `institution` del lanzamiento, sin los datos que faltan. Null si
     * no hay nombre: un sitio o un logo sueltos no dicen de quién son.
     */
    public static function claim(string $name, string $url, string $contact, string $logourl): ?array {
        $claim = array_filter([
            'name'     => trim($name),
            'url'      => trim($url),
            'contact'  => trim($contact),
            'logo_url' => $logourl,
        ], function ($value) {
            return $value !== '';
        });
        return isset($claim['name']) ? $claim : null;
    }

    /**
     * Quién figura como responsable de los datos en el aviso al alumno: el que
     * se cargó a propósito para eso y, si no, la institución con su contacto.
     * Vacío si no hay ninguno.
     */
    public static function controller(string $controllercontact, string $name, string $contact): string {
        if (trim($controllercontact) !== '') {
            return trim($controllercontact);
        }
        if (trim($name) === '') {
            return '';
        }
        return trim($name) . (trim($contact) !== '' ? ', ' . trim($contact) : '');
    }

    /**
     * Los claims que se suman a los dos lanzamientos, el de un curso y el
     * general. Vacío si la institución no está configurada.
     */
    public static function launch_claims(): array {
        $claim = self::claim(self::setting('institutionname'), self::setting('institutionurl'),
            self::setting('institutioncontact'), self::logo_url());
        return $claim === null ? [] : ['institution' => $claim];
    }

    /** El responsable de los datos según lo configurado. Vacío si no hay nada. */
    public static function configured_controller(): string {
        return self::controller(self::setting('controllercontact'), self::setting('institutionname'),
            self::setting('institutioncontact'));
    }

    /** El archivo del logo, o null si no se cargó. */
    public static function logo_file(): ?\stored_file {
        $files = get_file_storage()->get_area_files(\context_system::instance()->id, 'local_samce',
            self::LOGO_AREA, 0, 'timemodified DESC, id DESC', false);
        return $files ? reset($files) : null;
    }

    /**
     * La dirección del logo, o vacío. Lleva la hora del archivo en el lugar del
     * ítem: un logo nuevo cambia la dirección, y el navegador no muestra el viejo.
     */
    private static function logo_url(): string {
        $file = self::logo_file();
        if ($file === null) {
            return '';
        }
        return \moodle_url::make_pluginfile_url($file->get_contextid(), 'local_samce', self::LOGO_AREA,
            $file->get_timemodified(), '/', $file->get_filename())->out(false);
    }

    private static function setting(string $name): string {
        return (string) get_config('local_samce', $name);
    }
}
