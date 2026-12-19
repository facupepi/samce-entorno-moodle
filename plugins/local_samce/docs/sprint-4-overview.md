# complemento de Moodle: estado al cierre del Sprint 4

El complemento de Moodle registra el comportamiento del alumno durante el examen y se lo manda al backend. En este sprint pasó a la versión **0.3.29**.

- **Un servicio lento no es un corte:** el corte deducido de los envíos sale de dos pedidos seguidos que no llegan a Moodle o no vuelven en 10 s; la respuesta de Moodle que pide reintentar no cuenta.
- **Un corte, una vez:** el corte que ya avisó el navegador no se vuelve a informar por el lado de los envíos, y el estado del corte se guarda con la cola.
- **El 409 de un lote tardío** (más de 10 minutos después del cierre de la sesión) se contesta al navegador como `ok`, y el lote sale de la cola en un solo envío.
- **Pruebas de punta a punta de los cortes**, con el transporte real y un Moodle simulado, y el compilado con fin de línea LF también en Windows.
- **Por qué llegan eventos después de entregar:** el diagnóstico está en `docs/decisions.md`; la captura no cambia.
- Las historias del panel del sprint (HU03, HU04 y HU05) no pidieron cambios en el complemento: trabajan con los mismos datos que ya enviaba.

## Pull requests del sprint

El PR fusionado desde el cierre del Sprint 3 (`gh pr list --state merged`), en hora de Argentina:

- #46: complemento 0.3.29, un servicio lento no es un corte y cada corte se informa una vez (TT_S5_04, 30/11/2026)

## Estado

- Versión `2026102202` (`0.3.29`), la misma que está copiada en la réplica del Campus Virtual (`facupepi/samce-entorno-moodle#37`) y que muestra el Moodle de Railway.
- La validación inicial del 26/11/2026 se capturó con la 0.3.28, la versión publicada ese día: 18 de 18 sesiones registradas sin interrupciones.
- La CI corre 238 pruebas de JavaScript y los ocho archivos de pruebas de PHP, en verde.
