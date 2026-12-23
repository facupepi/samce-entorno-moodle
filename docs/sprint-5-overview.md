# réplica del Campus Virtual: estado al cierre del Sprint 5

En este sprint (01/12/2026 al 31/12/2026) la réplica publicada pasó a tener su propia institución y el complemento 0.3.36, y la réplica local fue el lugar donde se ejecutaron los casos de prueba y las pruebas de extremo a extremo.

- **La institución de la réplica (TT_S5_05):** `scripts/4_institucion.php` carga el nombre, el sitio, el contacto y el logo en el complemento. En Railway corre en cada arranque, carga los textos una sola vez y repone el logo si el archivo se perdió. En la réplica local se corre a mano, con los pasos del README.
- **El complemento 0.3.36:** copiado en `plugins/local_samce` con el #45, versión `2026122200`. Son 94 archivos idénticos a los del complemento, ahora también en el README y en `docs/`. Quedan afuera solo `dev/` y `.github/`.
- **Las contraseñas de la primera instalación:** la versión publicada exige `MOODLE_ADMIN_PASS`, no acepta la del entorno local, crea las cuentas de prueba con `SAMCE_DEMO_PASS` y no muestra claves en los registros. Un campus ya instalado no cambia.
- **Los pasos de la cadena local:** el README pide todas las migraciones del backend, hasta la 015, dice cómo comprobar cuáles están y suma la cuarta causa de que no se capture nada, una dirección del backend que no sirve.
- **Casos del sprint:** CP38 a CP47 sobre la réplica local, aprobados. Los de los sprints anteriores, CP08 a CP37, repetidos y aprobados.
- **Pruebas de extremo a extremo (TT_S6_01):** corridas el 15/12/2026 sobre la réplica local, con el panel probado con una institución cargada y sin ninguna.

## Pull requests del sprint

Los PR fusionados desde el cierre del Sprint 4 (`gh pr list --state merged`), en hora de Argentina:

- #39: complemento 0.3.30 y la institución de la réplica (TT_S5_05, 13/12/2026)
- #40: copia del complemento 0.3.31 (TT_S6_02, 13/12/2026)
- #41: nombres de archivo de la documentación en minúsculas y en inglés (TT_S6_04, 15/12/2026)
- #42: copia del complemento 0.3.33 y la institución en la réplica local (18/12/2026)
- #43: copia del complemento 0.3.34, las migraciones y las contraseñas de la primera instalación (18/12/2026)
- #44: copia del complemento 0.3.35 y la marca de la institución al final (18/12/2026)
- #45: copia del complemento 0.3.36 (23/12/2026)
