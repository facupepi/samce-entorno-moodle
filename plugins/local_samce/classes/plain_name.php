<?php

namespace local_samce;

defined('MOODLE_INTERNAL') || die();

/**
 * Pasa a texto plano el nombre de un curso o de un cuestionario.
 *
 * `format_string()` aplica los filtros (multilang), pero devuelve HTML: un «&»
 * sale como «&amp;». El backend y el panel esperan texto, y lo escribían tal
 * cual en el historial y en los archivos exportados. Se decodifica el resultado
 * en vez de pasarle `escape => false`, porque con `formatstringstriptags`
 * apagado Moodle limpia el HTML y puede escapar igual.
 *
 * No usa ninguna API de Moodle, para poder probarla sin él.
 *
 * @package local_samce
 */
class plain_name {

    /**
     * @param string $html Lo que devolvió `format_string()`.
     * @return string El mismo nombre, como se lee en el campus.
     */
    public static function from_html(string $html): string {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
