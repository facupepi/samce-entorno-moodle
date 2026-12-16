# réplica del Campus Virtual: estado al cierre del Sprint 4

La réplica publicada fue el campus de la validación inicial con personas, y la réplica local, el lugar donde se ejecutaron los casos de prueba del sprint.

- **El examen de prueba (TT_S5_01):** en la réplica publicada, un curso con tres cuestionarios iguales, uno por ronda, con cinco preguntas de desarrollo, un solo intento y 30 minutos, y quince cuentas de alumno sin datos personales. Se creó desde la administración de Moodle, sin cambios en el repositorio.
- **La validación inicial (TT_S5_02 y TT_S5_03):** el 26/11/2026, seis personas rindieron las 18 sesiones y tres docentes las supervisaron desde el panel. Las 18 se capturaron, se cerraron y se analizaron, con el complemento 0.3.28.
- **El complemento 0.3.29:** copiado en `plugins/local_samce` con el #37; la réplica publicada lo muestra con la versión 2026102202.
- **Pasos en PowerShell:** las migraciones se aplican dentro del contenedor de MySQL y la actualización del complemento, dentro del de Moodle, con las cachés purgadas después.
- **Casos del sprint:** CP27 a CP37 sobre la réplica local, con `rend01` a `rend07`, aprobados; los de los sprints anteriores, repetidos y aprobados.

## Pull requests del sprint

El PR fusionado desde el cierre del Sprint 3 (`gh pr list --state merged`), en hora de Argentina:

- #37: copia del complemento 0.3.29 y pasos de la réplica en PowerShell (TT_S5_04, 30/11/2026)
