# complemento de Moodle: estado al cierre del Sprint 3

El complemento de Moodle registra el comportamiento del alumno durante el examen y se lo manda al backend.

- En este sprint entró un solo arreglo: cada cambio de página dejaba un `visibility_hidden` huérfano, porque el navegador dispara `pagehide` antes que `visibilitychange`. Con eso, la versión vigente es la **0.3.28**.
- No hubo cambios del complemento durante el cierre del sprint.

## Pull requests del sprint

El único PR mergeado desde el 15/10/2026 (`gh pr list --state merged`):

- #43: fix: cada cambio de página dejaba un visibility_hidden huérfano (orden real: pagehide y después visibilitychange) (2026-10-22)

## Completado después de este cierre

Después del #44 solo entró el #45, que deja este archivo con el estado final del sprint.

## Estado final

- Versión `2026102201` (`0.3.28`), la misma que está vendorizada en la réplica del Campus Virtual (`facupepi/samce-entorno-moodle#33`).
- La 0.3.28 es la versión con la que se rindieron las sesiones del Sprint 3, tanto en el Moodle de Railway como en la réplica local: las que sirven para entrenar y validar el modelo (TT_S3_03, HU06_T05) y las de los casos CP21 a CP26 y las pruebas de integración (TT_S4_03).
- El análisis de las sesiones no requirió cambios en el complemento: el backend se lo pide al motor con los mismos eventos, avisos de examen y marcas de captura que el complemento ya enviaba.
- El README quedó al día con el cambio de página que no cuenta como salida, con lo que se hace con lo registrado y con la estructura y las pruebas vigentes.
