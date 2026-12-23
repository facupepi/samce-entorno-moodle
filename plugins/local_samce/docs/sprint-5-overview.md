# complemento de Moodle: estado al cierre del Sprint 5

El complemento de Moodle registra el comportamiento del alumno durante el examen y se lo manda al backend. En este sprint (01/12/2026 al 31/12/2026) pasó de la versión 0.3.29 a la **0.3.36**.

- **Los datos de la institución (TT_S5_05):** nombre, sitio web, contacto y logo, opcionales, en los ajustes del complemento. Viajan firmados en los dos lanzamientos y el panel los muestra en su barra y en su pie. Sin el nombre no viaja ninguno.
- **Se validan al guardarlos:** hasta 120, 255 y 200 caracteres, sin HTML, el sitio con `https://`, y el logo en PNG o JPG de hasta 200 KB. Un sitio, un contacto o un logo que el backend no aceptaría no viaja, y el resto sí.
- **Las direcciones exigen `https` (TT_S6_02):** la del backend y la del panel, al guardarlas y al usarlas, salvo `localhost`, `127.0.0.1` y `host.docker.internal`. Con una dirección del backend sin cifrar no se manda nada, y la página de ajustes lo avisa.
- **`panelurl` viene vacío:** mientras no se cargue, el ingreso al panel avisa que falta. El valor ya guardado no cambia al actualizar.
- **El aviso al alumno** informa el análisis automático con alertas y nivel de riesgo, quién accede, la descarga de los resultados y la huella que puede publicarse y no se borra. Si no se cargó un responsable de los datos, nombra a la institución.
- **El aviso no vuelve a salir** sobre un intento aceptado, tampoco desde otro navegador: alcanza con la constancia que guarda el servidor.
- **Los reintentos:** se repite solo lo que puede mejorar, no sale nada con la captura apagada y el nombre del alumno no queda en la cola de tareas de Moodle.
- **Los nombres de cursos y exámenes** viajan como texto y no como HTML.
- **El panel general** admite entre unos 80 y 150 cursos, según el largo de los nombres. La dirección del lanzamiento se corta en 13.000 caracteres (`MAX_LAUNCH_URL_CHARS`), porque el servidor del panel rechaza las de más de 14 KB. Si no entran, Moodle lo dice y propone entrar desde cada curso.
- **El registro de privacidad de Moodle** incluye los datos del docente que viajan al panel.

El porqué de cada cambio, desde la 0.3.32, está en `docs/decisions.md`.

## Pull requests del sprint

Los PR fusionados desde el cierre del Sprint 4 (`gh pr list --state merged`), en hora de Argentina:

- #48: los datos de la institución se cargan en el complemento, 0.3.30 (TT_S5_05, 13/12/2026)
- #49: las direcciones exigen https y el aviso informa la descarga de los resultados, 0.3.31 (TT_S6_02, 13/12/2026)
- #50: nombres de archivo de la documentación en minúsculas y en inglés (TT_S6_04, 15/12/2026)
- #51: correcciones de la revisión, 0.3.32 y 0.3.33 (18/12/2026)
- #52: el aviso al alumno ampliado, `panelurl` vacío y el registro de privacidad, 0.3.34 (18/12/2026)
- #53: los nombres como texto, los reintentos y el corte del lanzamiento general, 0.3.35 (18/12/2026)
- #54: el tope medido sobre la dirección entera y el control del sitio web de la institución, 0.3.36 (23/12/2026)

## Estado

- Versión `2026122200` (`0.3.36`), la misma que está copiada en la réplica del Campus Virtual (`facupepi/samce-entorno-moodle#45`) y que instala el Moodle de Railway.
- Casos CP38 a CP47 ejecutados y aprobados en la réplica local, y CP08 a CP37 repetidos y aprobados.
- La CI corre 243 pruebas de JavaScript y los doce archivos de pruebas de PHP (111 pruebas), en verde.
