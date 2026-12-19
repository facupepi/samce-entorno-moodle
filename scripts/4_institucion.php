<?php
/**
 * Carga en el complemento local_samce los datos de la institución de esta réplica,
 * que el panel docente muestra en su barra y en su pie.
 *
 * Los textos y el logo se cargan una sola vez: después manda lo que se cambie en la
 * administración del complemento. La excepción es el archivo del logo: el contenedor
 * de Railway no conserva moodledata entre despliegues, así que la base recuerda un
 * archivo que ya no está. En ese caso se vuelve a poner el de la réplica.
 *
 * Requiere las imágenes en /tmp/imagenes_cvg, igual que 2_aplicar_identidad.php.
 * Uso: php 4_institucion.php (en la réplica local, ver «La institución en la
 * réplica local» en el README).
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

use local_samce\institution;

const LOGO_DE_LA_REPLICA = '/tmp/imagenes_cvg/logo_blanco.png';

echo "=== INSTITUCIÓN EN LOCAL_SAMCE ===\n";
if (!class_exists(institution::class)) {
    echo "  El complemento instalado es anterior a la 0.3.30: no hay nada que cargar.\n";
    exit(0);
}

$primeravez = !get_config('local_samce', 'replica_institution');

// Antes de cargar nada: si falta la imagen, se avisa cómo copiarla (auditoría del
// Sprint 5, H6).
if ($primeravez && !is_readable(LOGO_DE_LA_REPLICA)) {
    fwrite(STDERR, "  Falta " . LOGO_DE_LA_REPLICA . ". Copiá las imágenes con:\n"
        . "  docker cp ..\\imagenes moodle-docker-webserver-1:/tmp/imagenes_cvg\n");
    exit(1);
}

if ($primeravez) {
    $datos = [
        'institutionname'    => 'Universidad Tecnológica Nacional, Facultad Regional San Francisco',
        'institutionurl'     => 'https://sanfrancisco.utn.edu.ar',
        'institutioncontact' => 'Av. de la Universidad 501, San Francisco, Córdoba',
    ];
    foreach ($datos as $ajuste => $valor) {
        if ((string) get_config('local_samce', $ajuste) === '') {
            set_config($ajuste, $valor, 'local_samce');
        }
        printf("  %-20s %s\n", $ajuste, get_config('local_samce', $ajuste));
    }
}

$fs = get_file_storage();
$actual = institution::logo_file();
$perdido = $actual !== null && !$fs->get_file_system()->is_file_readable_locally_by_storedfile($actual);
if (($actual === null && $primeravez) || $perdido) {
    $contexto = context_system::instance()->id;
    // Sin la marca mientras el logo se repone: si se corta entre el borrado y la
    // copia, el próximo arranque lo vuelve a intentar.
    set_config('replica_institution', 0, 'local_samce');
    $fs->delete_area_files($contexto, 'local_samce', institution::LOGO_AREA);
    $fs->create_file_from_pathname([
        'contextid' => $contexto, 'component' => 'local_samce', 'filearea' => institution::LOGO_AREA,
        'itemid' => 0, 'filepath' => '/', 'filename' => 'logo.png',
    ], LOGO_DE_LA_REPLICA);
    set_config('institutionlogo', '/logo.png', 'local_samce');
    echo $perdido ? "  El logo no estaba en el disco: se volvió a cargar.\n" : "  Logo cargado.\n";
} else {
    echo "  Logo: sin cambios.\n";
}

// Recién ahora, con los textos y el logo cargados: marcado antes, un arranque
// cortado en la copia del logo dejaba la réplica sin logo para siempre.
set_config('replica_institution', 1, 'local_samce');
