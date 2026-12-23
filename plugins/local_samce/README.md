# samce-moodle-plugin

`local_samce`, el complemento que conecta el aula virtual con SAMCE. Abre el
panel docente sin pedir una segunda contraseña, avisa cuando un alumno empieza,
entrega o abandona un examen, le presenta el aviso de privacidad antes de
comenzar, le muestra un indicador mientras rinde y registra señales técnicas de
cómo rinde (cambios de foco, cadencia de tecleo, mouse, portapapeles, ventana).

Es la única pieza que corre dentro de Moodle, y está pensada para que lo que se
le pide al Campus Virtual sea lo mínimo posible: no habilita servicios web, no
emite tokens de alcance amplio y no crea tablas propias. Guarda solo la constancia
de que el alumno vio el aviso y las marcas de captura de cada intento, como
preferencias del usuario, y el logo de la institución. Si un aviso de examen no
puede salir, espera en la cola de tareas de Moodle, sin el nombre del alumno.

## Abrir el panel sin una segunda contraseña

El docente ya tiene su sesión de Moodle abierta. En vez de pedirle que se
registre otra vez en otro sistema, el complemento usa esa sesión como prueba de
identidad y se la pasa firmada al panel.

Hay dos puertas:

**Desde un curso.** `lib.php` agrega *Panel de supervisión SAMCE* a la
navegación del curso, y sólo lo ve quien tenga la capacidad
`local/samce:viewpanel`, que por defecto tienen los dos roles de profesor y el de
gestor. Los gestores y los administradores del sitio ven todos los cursos. Al
pulsarlo, `launch.php` vuelve a comprobar la capacidad, arma el token con la
identidad del docente y del curso, y redirige al panel.

**Desde el campus.** El mismo archivo agrega *Panel SAMCE (todos mis cursos)* a
la navegación general, para quien tenga esa capacidad en al menos un curso.
`launch_global.php` resuelve con `get_user_capability_course()` en qué materias
la tiene y arma el token con la lista completa en lugar de un curso único.

Esa lista se resuelve de nuevo en cada lanzamiento, así que la relación entre
docente y curso no se guarda en ninguna parte: Moodle sigue siendo el único que
la sabe. Con demasiados cursos (desde unos 80 a 150, según el largo de sus
nombres y los datos de la institución) la dirección del lanzamiento pasaría los
13.000 caracteres y el servidor del panel no la abriría: el complemento lo dice y
propone entrar desde cada curso.

El token lo firma `classes/token_signer.php` con HMAC-SHA256 y dura sesenta
segundos. Viaja en la URL del redirect, y una URL queda en el historial y en los
registros del servidor, así que conviene que valga poco tiempo. El backend lo
canjea en `POST /auth/moodle/verify` por su propia sesión. Lleva también los datos
de la institución, si se configuraron (`classes/institution.php`).

La contraseña del docente nunca sale de Moodle.

## Avisar cuando alguien rinde

`classes/observer.php` escucha tres eventos internos de Moodle:

| | |
|---|---|
| `attempt_started` | el alumno abrió el examen |
| `attempt_submitted` | lo entregó |
| `attempt_abandoned` | el intento venció sin entregarse |

En los tres casos arma un aviso con el intento, el alumno (id y nombre), el
curso y el examen, lo firma con el mismo mecanismo y el mismo secreto, y lo
manda por POST de servidor a servidor a `POST /sessions/moodle-event`. El
backend cifra tanto el id como el nombre del alumno antes de guardarlos
(ver architecture.md en samce-backend) — nunca quedan en texto plano.

Estos avisos no le agregan nada al alumno: lo que él ve, el aviso de monitoreo
antes de empezar y la franja al pie mientras rinde, está en «Antes de empezar y
mientras rinde». El docente no tiene que activar el examen: alcanza con que
exista. Con `capture_enabled` encendido, se monitorean todos los cuestionarios
del campus. El identificador del examen sale
de la instancia del módulo y no del identificador del recurso en el curso, que
son números distintos y fácilmente confundibles.

## Registrar cómo rinde el alumno

Mientras el alumno rinde, un módulo JS del complemento junta señales técnicas
de su interacción y las entrega, cada pocos segundos, al servidor de Moodle.
El complemento las valida, las firma con el mismo mecanismo y el mismo secreto,
y las reenvía a `POST /sessions/moodle-events`. **El navegador del alumno nunca
habla con SAMCE**: solo habla con Moodle, y es Moodle, con la identidad del
alumno ya verificada, quien firma y reenvía.

```
página del intento (JS)  ──►  Moodle: lib/ajax/service.php  ──►  samce-backend
   junta y agrega               local_samce_send_events           /sessions/moodle-events
   cola que sobrevive           valida el intento y el usuario,
   a la recarga                 firma el lote y lo reenvía
```

**Qué se registra**

| Requisito | Señales |
|---|---|
| RF07 | pérdida y recuperación de foco de la ventana; pestaña oculta y visible |
| RF08 | cadencia de tecleo agregada por pregunta: inserciones, borrados, de dónde vino lo insertado (tipeo, pegado, arrastre, autocompletado), tiempos entre entradas y pausas |
| RF09 | movimiento del mouse muestreado, inactividad, salida y entrada del cursor en la ventana, y tiempo que cada pregunta estuvo a la vista (se acumula y se informa cuando la pregunta sale de la vista, al cambiar o cerrar la página, o como mucho cada minuto) |
| RF10 | copiar, cortar y pegar (con la longitud, nunca el texto), pantalla completa y tamaño de ventana |
| RF11 | conexión perdida y recuperada: la que informa el navegador y, además, la que se deduce cuando dos pedidos seguidos no llegan a Moodle o no vuelven a tiempo, porque el navegador no siempre dispara `offline`. Que Moodle conteste "reintentá" (el backend tardó o no está) no es un corte, y un mismo corte no se informa dos veces aunque lo detecten los dos (versión 0.3.29); perfil del cliente (familia y versión mayor del navegador, si es táctil) una vez por intento |

**Privacidad.** No se guarda qué tecla se apretó ni el texto que hay en el
cuadro. Del tecleo se cuentan inserciones y borrados; del portapapeles, la
acción y la longitud. Los eventos no llevan ningún dato del alumno: solo el
intento, que el backend usa para ubicar la sesión que ya sabe quién es.

**Dónde corre.** Solo en la página de un intento propio y en curso
(`classes/hook_callbacks.php`, hook `before_standard_head_html_generation`).
No en las demás páginas del campus, ni en la revisión de un intento ya
entregado, ni en el intento de otro alumno, ni en la vista previa de un
docente. La función externa vuelve a comprobarlo del lado del servidor, así que
el JS no es la única barrera.

**Editores de texto.** Las preguntas de ensayo con editor enriquecido usan
TinyMCE, que dibuja lo que escribe el alumno dentro de un iframe; los eventos
de un iframe no llegan a un listener puesto en la página. `amd/src/frames.js`
engancha los detectores también dentro de esos iframes, y los vuelve a enganchar
si el editor reescribe su documento. Con ese mismo editor, hacer clic para
escribir hace que la ventana reciba un `blur` sin que el alumno haya salido
del examen, y al revés: con el foco dentro del editor, el `blur` del cambio de
aplicación le llega a la ventana del iframe y no a la principal. `sig_focus.js`
resuelve las dos cosas leyendo `document.hasFocus()` (que sigue siendo
verdadero mientras el foco está dentro de un iframe de la página, y falso
cuando la ventana pierde el foco de verdad), escuchando `blur` y `focus`
también dentro de los iframes de los editores, y sondeándolo una vez por
segundo por si algún evento no llega.

**Cambiar de página no es salir del examen.** En un cuestionario paginado,
cada pregunta es una página nueva, y al dejar una página el navegador la oculta
justo antes de descargarla: primero dispara `pagehide` y después
`visibilitychange`. `sig_focus.js` reconoce ese orden y no informa como pestaña
oculta a la página que se está yendo; si la página vuelve desde la caché del
navegador, la vigila de nuevo. Un cambio real de pestaña o de aplicación, o
minimizar la ventana, se informa igual que siempre. Sin esto, cada cambio de
página dejaba una salida sin regreso, y el análisis la leía como tiempo fuera
del examen hasta el cierre de la sesión (versión 0.3.28).

**Nada de esto puede afectar el examen.** Cada detector corre envuelto en un
`try/catch`; el envío tiene tiempo límite y no muestra mensajes; el hook ignora
cualquier excepción; la función externa devuelve un estado y no lanza errores
por fallas del monitoreo. Con el monitoreo caído, sin respuesta o mal
configurado, el alumno responde, navega y entrega igual. Antes de esperar al
backend, la función externa libera la sesión de Moodle: la llamada AJAX toma el
bloqueo de escritura de la sesión, y una demora de SAMCE trabaría la página
siguiente del alumno, que necesita esa misma sesión. Los avisos de inicio y
entrega del observer también tienen tiempos propios: esperan hasta 0,5 s para
conectar y 0,8 s en total. Si no alcanzan, los reintenta una tarea en segundo
plano, que espera hasta 2 s y 5 s. Un aviso que el backend rechaza por su contenido
no se reintenta, porque volvería a recibir la misma respuesta (versión 0.3.35).

**Qué pasa con lo que no salió.** Los eventos esperan en una cola guardada en
`sessionStorage`, que sobrevive a la recarga de la página (cada pregunta de un
cuestionario paginado la recarga). Un evento sale de la cola solo cuando Moodle
confirmó que llegó a SAMCE; si falla, se reintenta con espera creciente (de 2 a
30 s). Al ocultarse la pestaña o cerrarse la página se vacía con `keepalive`.
Cada evento lleva un `seq` creciente que sirve de clave de idempotencia en el
backend: un lote reenviado no duplica nada.

Los estados que devuelve la función externa son `ok`, `disabled` (la captura
está apagada o mal configurada: el cliente deja de capturar), `rejected` (el
lote no se puede aceptar: se descarta) y `retry` (se conserva y se reintenta).

**Lo que llega tarde sale de la cola de una vez.** El backend rechaza con 409
un lote que llega más de 10 minutos después del cierre de la sesión, y no lo
guarda. La función externa se lo contesta al navegador como `ok`, así el lote
sale de la cola en un solo envío y no se reintenta. Con `rejected`, el navegador
lo partía en mitades para aislar un evento malo y reenviaba cada evento decenas
de veces. El cambio es solo de PHP, así que vale también con un JS viejo en la
caché del navegador (versión 0.3.29). Por qué llegan eventos después de entregar
está en `docs/decisions.md`.

## Antes de empezar y mientras rinde

**El aviso de privacidad, antes de que exista el intento.** En la página del
cuestionario, «Comenzar intento» abre primero el aviso: qué se registra, adónde
van los datos, que un sistema automático los analiza y puede asignar alertas y un
nivel de riesgo, quién accede (y que puede descargar los resultados), que al
terminar puede publicarse una huella que no se borra, el responsable, el plazo de
conservación y los derechos del alumno. Solo con «Leí el aviso y continúo» se crea el intento; con
«Volver» no se crea nada. La constancia queda en el servidor, con la hora, y la
captura no arranca sin ella. El aviso se acepta una vez por intento: al entrar de
nuevo a un intento aceptado (tras un corte, o desde otro navegador) no vuelve a
salir.

**Una puerta del lado del servidor.** El aviso no es solo un cartel encima de la
página: en `startattempt.php`, `attempt.php` y `summary.php`, el complemento
frena y devuelve a la página del cuestionario a un alumno que no pasó por el
aviso, aunque haya borrado el cartel o desactivado JavaScript.

**Solo Chrome en una computadora.** Con `restrict_browser` encendido (es el valor
por defecto), un examen monitoreado no se puede rendir desde otro navegador ni
desde un teléfono o una tableta: el alumno ve un aviso y vuelve al cuestionario.

**El indicador de monitoreo.** Una franja fija al pie de cada página del intento
y del resumen previo a la entrega, fuera del formulario del examen. Desaparece al
cerrarse la sesión.

**Cuando la captura no pudo funcionar.** Si una página del examen se abre con
JavaScript desactivado, el complemento oculta el cuestionario y le explica el
motivo al alumno; si la página se entregó y la captura no arrancó, lo detecta.
En los dos casos el servidor de Moodle le avisa al backend (`capture_status`) y
el docente ve la sesión marcada.

## Qué se hace con lo registrado

El complemento registra lo que pasa en el intento y no lo interpreta. El
análisis ocurre fuera del campus: el backend le manda cada sesión al motor de
análisis (`samce-ml-engine`) mientras el alumno rinde y, enseguida, cuando el
intento se entrega o queda abandonado; guarda el resultado, y el docente ve en el panel
las alertas de la sesión, con su nivel de riesgo y una explicación en lenguaje
llano. El análisis trabaja con los mismos eventos, avisos de examen y marcas de
captura que el complemento ya enviaba, así que conectarlo no cambió nada de lo
que corre en Moodle. Cómo y cuándo se analiza está en `docs/architecture.md` de
`samce-backend`, sección «Comunicación con el motor de análisis».

## Configurar

En *Administración del sitio → Extensiones → Extensiones locales → SAMCE*:

| Ajuste | Qué es |
|---|---|
| `launchsecret` | el secreto compartido con el backend, que firma los dos tipos de aviso |
| `panelurl` | el callback del panel, `https://<panel>/auth/callback`. Viene **vacío**: mientras no se cargue, el ingreso al panel avisa que falta. Con `https://`, salvo en la propia computadora (`localhost`, `127.0.0.1` o `host.docker.internal`). Se controla al guardarla y en cada ingreso: con un valor viejo sin cifrar el lanzamiento se corta con un mensaje y los ajustes lo avisan |
| `backendurl` | el endpoint de eventos, `https://<backend>/sessions/moodle-event`; la URL de `/sessions/moodle-events` se deriva de ésta, así que tiene que terminar en `/sessions/moodle-event`. Con `https://`, salvo en la propia computadora (`localhost`, `127.0.0.1` o `host.docker.internal`): sin cifrar no se manda nada. Si lo guardado no sirve (por ejemplo, un `http://` de antes de la 0.3.31), la página de ajustes muestra arriba de este campo que el monitoreo está apagado |
| `capture_enabled` | enciende el registro de las señales de interacción. Viene **apagado** por defecto: con el ajuste apagado no se registra ni se envía ningún evento. Encendido, vale para **todos los cuestionarios del campus**: no hay un ajuste por curso ni por cuestionario |
| `restrict_browser` | exige Google Chrome en una computadora para rendir un examen monitoreado. Viene **encendido**: con `capture_enabled`, todos los cuestionarios del campus pasan a exigirlo |
| `controllercontact` | el responsable de la base de datos y su contacto, que el aviso le muestra al alumno |
| `retentionnotice` | el plazo de conservación que el aviso informa; sin cargar, el aviso dice que todavía no está definido |
| `institutionname` | el nombre de la institución que usa SAMCE, hasta 120 caracteres |
| `institutionurl` | su sitio web, con `https://`, hasta 255 caracteres |
| `institutioncontact` | su contacto, hasta 200 caracteres |
| `institutionlogo` | su logo: PNG o JPG, hasta 200 KB. Va sobre un fondo oscuro |

**Los datos de la institución son opcionales.** Viajan firmados en el lanzamiento
y el panel los muestra en su barra y en su pie, desde el próximo ingreso de cada
docente. Sin el nombre no viaja ninguno, y el panel dice solo SAMCE. Si
`controllercontact` está vacío, el aviso al alumno nombra como responsable de los
datos a esta institución, con su contacto, y si no lo tiene cargado le dice que
lo consulte con su docente; el resto del aviso es igual para todas. Un texto con
HTML, demasiado largo, o un sitio sin `https://` o que el backend no pueda leer
(un espacio en el nombre del servidor, un `%` suelto en la ruta) no se puede
guardar, porque el backend descartaría la institución entera. Si un valor así
quedó guardado de antes, no viaja. Por lo mismo, si
la dirección del logo no la acepta el backend (un campus servido por `http://`
que no es la propia computadora, o una dirección de más de 512 caracteres), el
lanzamiento lleva la institución sin el logo. El logo tiene que ser PNG o JPG
por el nombre, por el tipo y por el contenido: un SVG se rechaza al guardar y no
se sirve aunque haya quedado guardado. El logo se sirve
sin pedir ingreso (`local_samce_pluginfile()` en `lib.php`), porque el panel vive
en otro dominio: no hay que cargar una imagen que no sea pública.

El secreto tiene que coincidir exactamente con `MOODLE_LAUNCH_SECRET` en el
backend. Se genera con `openssl rand -hex 32` y no se versiona en ningún lado.

## Instalar

1. Copiar el contenido de este repositorio en `local/samce/` dentro de Moodle y
   correr `admin/cli/upgrade.php`, o usar la pantalla de extensiones.
   **No copiar la carpeta `dev/`**: son herramientas de desarrollo, no forman
   parte del complemento (ni tampoco `.github/`).
2. Configurar los ajustes (ver arriba): `launchsecret` (el mismo que
   `MOODLE_LAUNCH_SECRET` del backend, de 32 bytes o más), `panelurl` y
   `backendurl`.
3. **Prender `capture_enabled`.** Viene apagado, y instalar el complemento no
   alcanza: queda instalado, la configuración se ve completa y no se captura un
   solo evento, sin ningún aviso. Sin `launchsecret` o sin `backendurl` el
   complemento tampoco muestra el aviso de monitoreo ni captura: deja un
   `debugging()` con el motivo.
4. Verificar con un intento de prueba: aparece el aviso de monitoreo, la barra
   al pie de la página y, en el panel, la sesión con sus eventos.

**Si el backend está en la red interna o en otro puerto**, Moodle lo bloquea de
fábrica: su seguridad de cURL no deja salir pedidos a `localhost`, `127.0.0.0/8`,
`10.0.0.0/8`, `172.16.0.0/12` ni `192.168.0.0/16`, ni a puertos que no sean 80 y
443. Se cambia en *Administración del sitio → General → Seguridad → Seguridad HTTP*, sacando
de la lista de bloqueados solo lo que haga falta y agregando el puerto. Mientras
esté bloqueado no se abre ninguna sesión: con `debugging` activado, el motivo
queda escrito al empezar un intento.

Cada cambio del complemento sube `version.php`; sin eso Moodle no recarga los
observers ni los textos.

**Despliegue en conjunto con el backend: el backend primero.** Un complemento
que manda un tipo de evento nuevo contra un backend que todavía no lo conoce
pierde el lote entero de hasta cien eventos que lo contiene, sin que nadie se
entere. Ver `docs/deployment.md` en `samce-backend`.

Requiere Moodle 4.5.

## Tests

**PHP.** Los que no dependen de Moodle:

```bash
vendor/bin/phpunit local/samce/tests/token_signer_test.php local/samce/tests/event_batch_test.php
```

`token_signer_test` cubre la firma: que el token tenga sus dos partes, que el
contenido vuelva entero al decodificarlo, que se verifique con el mismo secreto
y no con otro, y que no lleve caracteres que se rompan al viajar en una URL.
`event_batch_test` cubre la validación del lote que entrega el navegador (tipos,
tamaños, `seq`, `data`), y que un `data` vacío siga siendo un objeto al volver
a serializarse: como lista, el backend rechazaría el lote entero.

Otros nueve cubren decisiones que se separaron de Moodle para poder
probarlas solas: `browser_check_test` (con qué navegador se puede rendir),
`gate_policy_test` (cuándo la puerta del servidor frena a un alumno),
`send_policy_test` (qué hace la función externa con cada respuesta del backend
y los topes de eventos por minuto y por intento), `backend_notifier_test` (el
envío de los avisos de examen), `capture_watch_test` (cuándo se marca que la
captura no estuvo), `preference_cleanup_test` (qué se borra junto con un
cuestionario), `institution_test` (qué datos de la institución se pueden guardar
y cuáles viajan), `plain_name_test` (los nombres de cursos y exámenes viajan como
texto) y `lang_test` (las cadenas de los dos idiomas).

`exam_event_test` sigue un aviso de punta a punta: lo que manda el observer, lo
que queda en la cola cuando falla y lo que hace la tarea al correr. Usa los
reemplazos mínimos de Moodle de `dev/moodle-stubs/`.

La integración continua los corre todos con
`dev/phpunit-bootstrap.php`, que espera el complemento en `local/samce` dentro
de un árbol de Moodle, y además revisa la sintaxis de todos los archivos PHP.

**JS.** Están en `dev/`, con Node 20:

```bash
cd dev
npm ci
npm test              # pruebas sobre amd/src
npm run build         # regenera amd/build
npm run check-build   # falla si amd/build no coincide con amd/src
npm run test:build    # las mismas pruebas sobre el JS compilado
```

Moodle 4.5 solo sirve los archivos de `amd/build/*.min.js` y nunca los de
`amd/src`, así que el JS compilado **se commitea junto con su fuente**. Se
compila con `terser`, sin clonar Moodle ni usar su grunt; las fuentes ya están
escritas como módulos AMD con nombre, que es lo que Moodle espera. La
integración continua (`.github/workflows/ci.yml`) falla si `amd/build` está
desactualizado.

## Estructura

```
lib.php               los dos enlaces, uno por curso y otro general, y el logo de la institución
launch.php            el lanzamiento desde un curso
launch_global.php     el lanzamiento con todas las materias del docente
nojs.php              lo que ve el alumno si abre el examen con JavaScript apagado
classes/
  token_signer.php    firma y verificación
  plain_name.php      el nombre de un curso o examen, como texto plano
  observer.php        los avisos de examen
  backend_notifier.php  firma y manda un aviso de examen al backend
  event_batch.php     validación del lote de eventos de interacción
  send_policy.php     topes y respuestas de la función que recibe los lotes
  hook_callbacks.php  carga la captura solo en el intento propio y en curso
  gate_policy.php     la puerta del servidor: cuándo se frena a un alumno
  browser_check.php   si el navegador es Chrome en una computadora
  capture_watch.php   detecta que una página se entregó sin captura
  preference_cleanup.php  qué se borra al borrar un cuestionario
  admin_setting_backendurl.php  el ajuste backendurl, que rechaza una URL mal formada o sin cifrar
  admin_setting_panelurl.php  el ajuste panelurl, que rechaza una sin cifrar
  institution.php     los datos de la institución: qué se puede guardar y qué viaja al panel
  admin_setting_institutiontext.php  sus ajustes de texto, que rechazan lo que no sirve
  admin_setting_institutionlogo.php  el del logo, que exige una imagen de hasta 200 KB
  external/
    send_events.php   recibe el lote, lo firma y lo reenvía a SAMCE
    accept_notice.php deja la constancia de que el alumno vio el aviso
  task/
    retry_exam_event.php     reintenta un aviso de examen que no llegó
    send_capture_status.php  avisa al backend que la captura no estuvo
  privacy/provider.php       el registro de privacidad del complemento
amd/
  src/                el JS de captura (una fuente por módulo)
  build/              el mismo JS compilado, que es el que sirve Moodle
db/access.php         la capacidad y qué roles la tienen
db/events.php         a qué eventos de Moodle se engancha el observer
db/hooks.php          el hook que carga la captura
db/services.php       la función externa, solo para AJAX
settings.php          los ajustes
lang/es, lang/en      los textos
tests/                las pruebas de PHP que no dependen de Moodle
dev/                  compilado y pruebas del JS (no se instala en Moodle)
docs/                 la bitácora de decisiones y el estado al cierre de cada sprint
```

## Lo que todavía no está

Los exámenes monitoreados se rinden solo con **Chrome en una computadora**; la
Moodle App no pasa por la página del examen, así que no muestra el aviso ni
captura.

Tampoco escucha la eliminación de un intento. Si el docente borra uno desde el
aula virtual, el aviso no sale y la sesión queda registrada del lado del
sistema: los dos lados dejan de coincidir. El Sprint 2 sumó el abandono
(`attempt_abandoned`), no la eliminación. El evento existe (`attempt_deleted`),
así que es cuestión de engancharlo en `db/events.php` y decidir qué hacer con la
sesión ya abierta.
