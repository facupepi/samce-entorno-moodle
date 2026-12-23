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
    /**
     * Los tipos que se guardan y se sirven. El selector de archivos filtra por
     * extensión con `LOGO_TYPES`, pero lo que manda es el tipo del archivo: un SVG
     * llega igual con un pedido armado a mano, y Moodle lo da por imagen válida.
     */
    const LOGO_MIMETYPES = ['image/png', 'image/jpeg'];

    const NAME_MAX = 120;
    const URL_MAX = 255;
    const CONTACT_MAX = 200;
    /** El tope de `logo_url` en el backend. La dirección la arma Moodle, no el administrador. */
    const LOGO_URL_MAX = 512;

    /**
     * Qué tiene de malo un valor, o null si se puede guardar. Vacío siempre vale.
     *
     * @param string $value El texto que se quiere guardar.
     * @param int $max Cuántas letras admite.
     * @param bool $web Si tiene que ser una dirección https.
     * @return string|null El nombre de la cadena que lo explica.
     */
    public static function error(string $value, int $max, bool $web = false): ?string {
        $value = self::trim_text($value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            return 'institutiontoolong';
        }
        if (preg_match('/[<>\x00-\x1F\x7F-\x9F]/u', $value) !== 0) {
            return 'institutionnotplain';
        }
        if ($web && !self::web_address_ok($value)) {
            return 'institutionnothttps';
        }
        return null;
    }

    /**
     * Si el backend va a poder leer esta dirección: https con un host o, con
     * `$local`, también http de la propia computadora. `parse_url` de PHP deja
     * pasar direcciones que `url.Parse` de Go rechaza (un espacio o un «%» en el
     * host, un «%» sin sus dos dígitos en la ruta), y con una de esas el backend
     * descarta la institución entera. Por eso se controla además cada parte, con
     * reglas iguales o más estrictas que las de Go.
     */
    private static function web_address_ok(string $url, bool $local = false): bool {
        $parts = parse_url($url);
        // Esquema, host (un nombre o una IPv6 entre corchetes), puerto y el resto.
        if (!is_array($parts) || !preg_match(
                '~^(https?)://(\[[0-9a-f:.]+\]|[a-z0-9._\~!$&\'()*+,;=\-\x80-\xFF]+)(?::[0-9]*)?([/?#].*)?$~iD',
                $url, $match)) {
            return false;
        }
        $host = $match[2];
        if ($host[0] === '[' && filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return false;
        }
        // Go revisa los «%» de la ruta y del fragmento, y no los de la consulta.
        $rest = explode('#', $match[3] ?? '', 2);
        $checked = explode('?', $rest[0], 2)[0] . '#' . ($rest[1] ?? '');
        if (preg_match('/%(?![0-9a-f]{2})/i', $checked)) {
            return false;
        }
        $scheme = strtolower($match[1]);
        return $scheme === 'https' || ($local && in_array($host, ['localhost', '127.0.0.1'], true));
    }

    /**
     * Si el backend acepta esta dirección del logo: la misma regla que
     * `parseInstitution` de samce-backend, hasta 512 letras, sin < ni > ni
     * caracteres de control, con https o con http solo para localhost o
     * 127.0.0.1 (la réplica local sirve el campus sin cifrar). El backend no
     * acepta host.docker.internal para el logo, porque lo pide el navegador.
     */
    public static function logo_url_ok(string $url): bool {
        if ($url === '' || mb_strlen($url) > self::LOGO_URL_MAX ||
                preg_match('/[<>\x00-\x1F\x7F-\x9F]/u', $url) !== 0) {
            return false;
        }
        return self::web_address_ok($url, true);
    }

    /**
     * Si un archivo sirve como logo: PNG o JPG por la extensión y por el tipo.
     * Deja afuera el SVG aunque venga con otro nombre (auditoría del Sprint 5, H5).
     *
     * @param string $filename El nombre del archivo.
     * @param string ...$mimetypes Los tipos que se conocen del archivo: el que guardó Moodle y el de su contenido.
     */
    public static function is_logo(string $filename, string ...$mimetypes): bool {
        $dot = strrpos($filename, '.');
        if ($dot === false || !in_array(strtolower(substr($filename, $dot)), self::LOGO_TYPES, true) || !$mimetypes) {
            return false;
        }
        foreach ($mimetypes as $mimetype) {
            if (!in_array(strtolower($mimetype), self::LOGO_MIMETYPES, true)) {
                return false;
            }
        }
        return true;
    }

    /**
     * El bloque `institution` del lanzamiento, sin los datos que faltan. Null si
     * no hay nombre: un sitio o un logo sueltos no dicen de quién son.
     *
     * El logo va solo si el backend lo acepta. Un campus servido por http:// con
     * un nombre que no es de la propia computadora (http://192.168.0.10), o un
     * archivo con un nombre muy largo, arman una dirección que el backend
     * rechaza, y con ella descartaría la institución entera, nombre incluido
     * (auditoría del Sprint 5, H1). Así se pierde solo el logo.
     *
     * Con el sitio y el contacto pasa lo mismo: uno que quedó guardado sin pasar
     * por el control de los ajustes (de una versión anterior, o puesto por
     * consola) no viaja, y el resto sí. Un nombre que no sirve deja sin bloque.
     */
    public static function claim(string $name, string $url, string $contact, string $logourl): ?array {
        $claim = array_filter([
            'name'     => self::error($name, self::NAME_MAX) === null ? self::trim_text($name) : '',
            'url'      => self::error($url, self::URL_MAX, true) === null ? self::trim_text($url) : '',
            'contact'  => self::error($contact, self::CONTACT_MAX) === null ? self::trim_text($contact) : '',
            'logo_url' => self::logo_url_ok($logourl) ? $logourl : '',
        ], function ($value) {
            return $value !== '';
        });
        return isset($claim['name']) ? $claim : null;
    }

    /**
     * Quién figura como responsable de los datos en el aviso al alumno: el que
     * se cargó a propósito para eso y, si no, la institución con su contacto.
     * Vacío si no hay ninguno.
     *
     * @param string $controllercontact El responsable cargado a propósito.
     * @param string $name El nombre de la institución.
     * @param string $contact Su contacto.
     * @param string $nocontact Qué decir cuando no hay contacto: el aviso manda al
     *                          alumno a ejercer sus derechos ante este responsable,
     *                          y sin eso no sabría a quién preguntarle.
     */
    public static function controller(string $controllercontact, string $name, string $contact, string $nocontact): string {
        $controllercontact = self::trim_text($controllercontact);
        $name = self::trim_text($name);
        $contact = self::trim_text($contact);
        if ($controllercontact !== '' || $name === '') {
            return $controllercontact;
        }
        return $contact !== '' ? $name . ', ' . $contact : $name . ' ' . $nocontact;
    }

    /**
     * Saca los espacios de las puntas, también los Unicode (el de no separación,
     * por ejemplo), igual que `strings.TrimSpace` del backend. Con `trim()`, un
     * nombre hecho solo de esos espacios se firmaba, y el backend lo veía vacío y
     * descartaba la institución entera.
     */
    private static function trim_text(string $value): string {
        return preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $value) ?? trim($value);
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
            self::setting('institutioncontact'), get_string('controllernocontact', 'local_samce'));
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
        if ($file === null || !self::is_logo($file->get_filename(), $file->get_mimetype())) {
            return '';
        }
        return \moodle_url::make_pluginfile_url($file->get_contextid(), 'local_samce', self::LOGO_AREA,
            $file->get_timemodified(), '/', $file->get_filename())->out(false);
    }

    private static function setting(string $name): string {
        return (string) get_config('local_samce', $name);
    }
}
