# Bitácora de decisiones del complemento

Qué se decidió en `local_samce`, por qué, y qué se descartó. La lista de tipos de
evento y los topes de tamaño se acuerdan con `samce-backend` (ver su
`docs/deployment.md`).

## El registro es autoinformado

Los eventos de interacción los arma el JavaScript que corre en el navegador del
alumno, y llegan a Moodle por una función AJAX que el alumno puede llamar con su
propia sesión. El servidor comprueba **quién** es y **de qué intento** se trata
(dueño, no vista previa, en curso, capacidad `mod/quiz:attempt`, aviso visto),
pero del **contenido** solo la forma. La firma que agrega el complemento garantiza
el origen del lote (salió de este Moodle), no la veracidad de lo que dice: nada
distingue un evento que generó la captura de uno escrito con dos líneas de
`fetch` en la consola. No tiene arreglo de fondo, porque el código corre en la
máquina del alumno.

Lo que se hace para acotar el daño: forma y tipos validados, tope de tamaño por
evento y por lote, tope de eventos por minuto y por intento (`send_policy`), y
el backend rechaza horas de evento absurdas. Cualquier análisis que se apoye en
estos datos tiene que tratarlos como lo que son.

## El aviso previo, y qué es (y qué no es) el "consentimiento"

El alumno ve un aviso antes de comenzar el intento y no puede rendir sin
haberlo leído. Eso es una **condición para rendir**, no un consentimiento libre
en el sentido del art. 5 de la Ley 25.326: negarse cuesta el examen. La base
sobre la que se propone sostener el tratamiento es la función evaluativa de la
institución, con el aviso como información previa obligatoria (art. 6). Los
nombres del proyecto (HU11, RF05, el evento `consent_accepted`) siguen diciendo
"consentimiento" por historia; el texto que ve el alumno ya no. La decisión
final sobre la base legal es de la institución (ver `docs/privacy.md` en
`samce-backend`).

La constancia de que el alumno vio el aviso se guarda **en el servidor**, como
una preferencia de usuario por intento (`local_samce_notice_<intento>`), y
`local_samce_send_events` la exige antes de aceptar el primer lote. Se exporta
con los datos del usuario y Moodle la borra cuando borra al usuario.

## Solo Chrome, en computadora

Los exámenes con captura se rinden con Google Chrome de escritorio. Se decide
con el User-Agent (falseable). `HeadlessChrome` pasa a propósito, para que los
casos de prueba automatizados puedan rendir; hay un test que lo fija. Brave y
otros basados en Chromium pasan: no se pueden distinguir de forma fiable.

## Qué se avisa al backend y cuándo

Con `capture_enabled` apagado no sale nada: ni la captura del navegador ni los
avisos de inicio, entrega y abandono (antes el observer no miraba el ajuste).
`backendurl` viene vacía: instalar el complemento no manda nada a ningún lado
hasta que alguien la configure a propósito.

## Reintentos

- Los avisos de inicio, entrega y abandono desde el observer esperan 800 ms; si
  fallan, una tarea en segundo plano los reintenta con esperas más largas. Moodle
  la corre hasta 12 veces, unas 34 horas: con el backend caído más que eso, el
  aviso se pierde. Si al correr falta el secreto o la dirección no sirve, se
  descarta, aunque después se corrijan.
- Un 404 al mandar eventos significa "el intento todavía no tiene sesión": durante
  los primeros 10 minutos del intento se conserva el lote y se reintenta.
- Lo que un lote rechazado se lleva puesto se acota partiéndolo en mitades para
  aislar el evento que falla.
- Un 409 al mandar eventos es un lote tardío (ver «Qué llega después de
  entregar»): no se reintenta ni se parte, y sale de la cola en un solo envío.

## Descartado

- Un ajuste por cuestionario para elegir qué exámenes se monitorean: hoy el
  interruptor es global (`capture_enabled`).
- Emitir `mouse_activity` y `key_activity` como mucho una vez por minuto: se
  perdería granularidad para el motor de análisis. Queda como decisión abierta.

## Datos que se guardan y cómo se leen (revisión del 24/09/2026)

- `interval_ms` de `key_activity` **no se manda** cuando no hubo intervalos que
  medir (una tecla, o todos los huecos fueron pausas de 2 s o más). Antes salía
  `{0,0,0}` y un alumno lento quedaba igual que un pegado instantáneo. La pausa
  se lee de `pauses`, `max_pause_ms` y `gap_before_ms`.
- `window_ms` es, en teclado y mouse, el tiempo desde el vaciado anterior de esa
  señal. En `mouse_activity`, `idle_ms` es la pausa más larga dentro de la
  ventana (incluida la del final) y `gap_before_ms` es el hueco desde el
  último movimiento de una ventana anterior.
- `context_id` identifica la **pestaña** (sessionStorage), no cada carga de
  página. Duplicar una pestaña copia el almacenamiento y las dos comparten el id.
- El perfil, el tamaño inicial de la ventana (`resize` con `initial: true`) y la
  aceptación no se descartan al desbordarse la cola mientras haya otros eventos
  que sí.
- Un pegado de un archivo o una imagen sale con `non_text: true` y sin `length`.
- Lo que queda en la cola al entregar el examen y no entra en el último envío
  (40 eventos con `keepalive`, por el límite de 64 KB de Chrome) se pierde: la
  página siguiente ya no tiene captura. No se resuelve con más `keepalive` en
  paralelo porque el límite es del navegador para el total de envíos de cierre.
- Un `seq` repetido con el mismo intento no es un error: es un reenvío, y el
  backend lo ignora a propósito (idempotencia por sesión y `seq`).

## JavaScript apagado: se detecta y se marca, no se bloquea

Un alumno que acepta el aviso y después apaga o bloquea el JavaScript no se puede
frenar del lado del navegador: el JS corre en su máquina, y cualquier cosa que
calcule el JS la puede calcular él leyendo el código. Se descartó bloquear el avance
con un "latido" o una firma al navegar (riesgo para el alumno honesto si la captura
falla, y falsificable igual). En cambio se detecta y se le marca al docente:

- **`nojs.php`**: un bloque `<noscript>` en la página del examen enlaza una hoja de
  estilos que el navegador pide SOLO con JavaScript apagado. Oculta el examen con un
  cartel y le avisa al servidor. No es un bloqueo real (editar el CSS lo saltea).
- **La página se entregó y la captura no arrancó**: el servidor anota cuándo entrega
  cada página del intento y la captura anota cuándo arranca; si la entrega es anterior
  y no hubo arranque, esa página corrió sin captura (`capture_watch`).
- Ambos casos mandan al backend un `capture_status` (lo genera el servidor de Moodle),
  y el backend además marca las sesiones sin eventos o con un silencio de 10 minutos o
  más. El panel muestra "Sin captura". Es una señal y no una prueba.
- Sin ningún pedido periódico: no hay latido.

## El latido de "sigo acá" no depende de que haya preguntas visibles

En la página del intento, `question_time` funciona como latido: mientras haya una
pregunta a la vista, emite al menos un evento por minuto (`MAX_HOLD_MS`), y eso es
lo que evita que el backend marque "Sin señales" a un alumno que está pensando.
Pero `mod-quiz-summary` (la pantalla de repaso antes de entregar) no tiene
preguntas, y antes el único aviso posible ahí era el de mouse quieto, que salía
una sola vez y no se repetía. Un alumno que repasa diez minutos sin tocar el
mouse —el comportamiento más prudente que puede tener— quedaba con la misma
marca que un silencio real (revisión externa del 25/09/2026, punto 4.1).

Se corrigió repitiendo el aviso de mouse quieto cada minuto mientras siga sin
moverse, en vez de una sola vez. No depende de que haya preguntas y cubre las dos
páginas por igual, sin agregar ningún pedido de red nuevo: viaja en el próximo
vaciado que de todas formas ya iba a salir.

## `backendurl` rechaza una URL mal formada al guardarse

El ajuste solo exigía una URL sintácticamente válida (`PARAM_URL`), pero
`event_batch::events_url()` necesita que termine exactamente en
`/sessions/moodle-event`. Un typo, una barra de más o cualquier otro desvío
hacía que `events_url()` devolviera `''`, y eso apaga TODO el monitoreo —aviso,
captura, puerta del servidor, avisos de captura— en silencio: la casilla
`capture_enabled` sigue tildada y no queda ningún error visible (revisión
externa del 28/09/2026, punto 1). El ajuste ahora rechaza guardarse si no tiene
esa forma exacta (`classes/admin_setting_backendurl.php`), con un mensaje
explícito. Vacío sigue siendo válido: es el valor por defecto.

## Las preferencias del complemento se limpian al borrar un cuestionario

`mdl_user_preferences` no tiene columna de curso ni de cuestionario, así que
borrar un curso (o solo el cuestionario) no tocaba las marcas que el
complemento deja por intento (aviso visto, página entregada, captura vista,
alertas) ni la autorización de comienzo por cuestionario: quedaban huérfanas
para siempre (revisión externa del 28/09/2026, punto 8). Se limpian con
`local_samce_pre_course_module_delete` (`lib.php`), un callback legado de
Moodle que corre ANTES de que `quiz_delete_instance()` borre los intentos —
tiene que ser ése y no un observer de `course_module_deleted`, que se dispara
después, cuando ya no queda de dónde leer los intentos del cuestionario.

## "Vio el aviso" no es lo mismo que "la captura arrancó"

La constancia de que el alumno vio el aviso (`accept_notice`) y la marca de que
la captura realmente arrancó en una página (`capture_watch::SEEN_PREFIX`) son
dos hechos distintos. Antes el servidor anotaba el segundo en el mismo request
que registraba el primero, sin condición: si `Capture.init()` arrancaba después
y tiraba una excepción (una extensión que bloquea `sessionStorage` o
`MutationObserver` dentro de un iframe de editor, por ejemplo), el servidor ya
daba la sesión por "con captura" sin que llegara un solo evento (revisión
externa del 28/09/2026, punto 3).

Se corrigió moviendo esa marca a `send_events.php`, cuando efectivamente llega
un lote de eventos de ese intento: `capture.js` ya manda uno apenas arranca
(`flush({force: true})`), así que si la captura corrió de verdad, llega a los
pocos segundos por el mismo camino que ya existe. No agrega ningún pedido de
red nuevo.

## Una respuesta de red vieja no pisa el estado que dejó una más nueva

El vaciado periódico y el de "la página se está yendo de verdad" (keepalive)
pueden estar en vuelo al mismo tiempo a propósito, para no perder lo acumulado
al cerrar. Si el más nuevo respondía primero con éxito y el más viejo, que
venía colgado por una red lenta, respondía después con una falla, esa
respuesta tardía pisaba el estado de reintento (`failures`, `retryAt`,
`isLost`) que el más nuevo acababa de confirmar bueno (revisión externa del
28/09/2026, punto 6). Se corrigió guardando cuándo arrancó cada envío: importa
cuál arrancó último, no cuál termina último. Lo que confirma el servidor sobre
qué eventos recibió (`dropUpTo`) se sigue aplicando siempre, venga de la
respuesta que venga: es un hecho sobre ese envío puntual, no un estado
compartido.

## Un corte, una vez (0.3.29, TT_S5_04)

Hasta la 0.3.28 la captura informaba cortes de conexión que no eran del alumno,
y a veces el mismo corte dos veces. Los dos problemas se vieron en los datos de
noviembre: 21 cortes deducidos de 4 a 20 s en sesiones rendidas con Chrome y
Moodle en la misma PC, y un corte real informado dos veces.

**Qué es un corte.** El corte que se deduce de los envíos (`source: 'send'`)
sale de dos pedidos seguidos que no llegan a Moodle o no vuelven dentro de su
plazo de 10 s. Antes salía de dos `retry` seguidos, y Moodle contesta `retry`
también cuando el backend tarda más de 3 s, no está o responde 429 o 5xx: la red
del alumno anda, y aun así quedaba un corte. Ahora el transporte separa los dos
casos (`unreachable` es el pedido que no llegó; `retry` es Moodle que contestó).
Los dos conservan el lote y hacen crecer la espera igual que antes; solo el
primero cuenta para el corte, y cualquier respuesta de Moodle corta la racha.

**Un mismo corte se informa una sola vez.** Un corte real lo pueden ver los dos
lados: el navegador dispara `offline` y los envíos fallan. Se informa por el
primero que lo detecta; mientras ese corte siga abierto, el otro no informa
nada, y la vuelta se informa solo por el lado que informó el corte. Cerrado el
corte, cualquiera de los dos puede informar el siguiente. Los pedidos que fallan
con el corte del navegador abierto son parte de ese corte y no cuentan para el
siguiente: si la placa de red vuelve antes que la ruta o el DNS y el primer
pedido después del `online` falla, todavía no hay corte nuevo; hacen falta dos
seguidos, como siempre. El corte del
navegador se guarda con la cola (`sessionStorage`), como el deducido, para que
cambiar de pregunta en medio del corte no lo duplique; si la página siguiente
carga con red, se cierra al arrancar, porque el `online` le llegó a la página
anterior.

**Lo que se dejó como estaba.** El corte deducido se sigue cerrando con el
primer envío que sale (`ok` o `rejected`), no con un `retry`, aunque un `retry`
también prueba que la red anda. El motor no cambia: sigue contando cada par de
corte y vuelta (decisión 24).

## Qué llega después de entregar (punto 2 del Sprint 4)

En la réplica local, la sesión 587 tiene 302 eventos posteriores a su cierre, y
se pidió ver por qué el complemento seguía emitiendo después de entregar. No lo
hace, y la captura no cambia por esto; lo único que cambia es cómo `send_policy`
traduce el 409 del backend (B7, M3), más abajo:

- **Lo de la 587 no salió del complemento.** Sus contextos son «carrera»,
  «pestana-A», «pestana-B» y «prueba-orden»; `capture.js` genera solo ids de 12
  caracteres en minúscula y dígitos, y su cola numera `seq` a partir de la hora
  en milisegundos por 1000, mientras que entre esos eventos hay uno con `seq` 1.
  Llegaron entre 929 y 1001 s después de entregar, y `send_events.php` rechaza
  todo lo que llega más de 120 s después de la entrega
  (`LATE_GRACE_SECONDS`). Se inyectaron directo contra el backend; esa sesión
  no sirve como ejemplo ni para entrenar.
- **Lo que sí manda el complemento después de entregar es el último vaciado.**
  Moodle 4.5 entrega con `form.submit()` desde la página de resumen
  (`mod/quiz/amd/src/submission_confirmation.js`), que sigue viva y capturando
  hasta que el navegador carga la página siguiente; su `pagehide` vacía la
  cola. En las 57 sesiones cerradas de la réplica eso da 35 eventos en 31
  sesiones, a lo sumo 5 s después del cierre según el navegador y 8 s según el
  servidor.
- **Después no hay de dónde salir más.** La revisión del intento no carga la
  captura (`hook_callbacks.php`, solo `mod-quiz-attempt` y `mod-quiz-summary`
  con el intento en curso), y no hay ningún `beforeunload`. El caso más largo
  posible es otra pestaña del mismo intento que quedó abierta: Moodle le
  acepta lotes hasta 120 s después de la entrega y después los rechaza.

**El 409 del backend.** Lo que filtra los lotes tardíos es el backend: responde
409 a los que llegan más de 10 minutos después del cierre de la sesión, medido
con su propio reloj, y no los guarda. Desde el complemento es raro, porque
Moodle ya rechaza lo que llega más de 120 s después de la entrega: hace falta
que el backend haya cerrado la sesión por vencida con el intento todavía abierto
en Moodle. `send_policy` le contesta `ok` al navegador, que para él es «sacalo de la
cola»: el lote sale en un solo envío. Con `rejected`, como cualquier rechazo
definitivo, el navegador lo partía en mitades para aislar el evento malo, y como
todas las mitades son tardías reenviaba cada evento decenas de veces: en la
prueba, 100 eventos tardíos costaban 1280 pedidos. Contarlo como descartado no
sirve, porque el aviso de descartes también llegaría tarde. En Moodle queda la
traza con `debugging()`.

## Lo que corrigió la auditoría del Sprint 5 (0.3.32)

La auditoría del 15/12/2026 sobre la 0.3.30 y la 0.3.31 dejó cinco arreglos en
el complemento:

- **El logo que el backend rechaza no viaja (H1).** El backend descarta la
  institución entera si `logo_url` no es https (o http de `localhost` o
  `127.0.0.1`) o pasa de 512 caracteres. La dirección la arma Moodle desde su
  `wwwroot`, así que el administrador no la puede corregir al guardar.
  `institution::claim()` la omite cuando no pasa esa regla, y el nombre, el
  sitio y el contacto siguen viajando.
- **La dirección del panel se controla también al usarla (H3).** Igual que
  `backendurl`: los dos lanzamientos cortan con `panelurlinsecure` si lo
  guardado no es https. Un valor de antes de la 0.3.31 no pasó por el control
  al guardar.
- **Un `backendurl` que no sirve se ve en los ajustes (H4).** La regla de la
  0.3.31 se mantiene: sin https no se manda nada. Pero un campus que actualiza
  con un `http://` guardado quedaba sin monitoreo y sin ninguna señal visible.
  Ahora la página de ajustes muestra un aviso de error arriba del campo, y lo
  mismo con `panelurl`.
- **El SVG se rechaza por su tipo (H5).** `is_valid_image()` de Moodle da por
  buena una imagen SVG, y la extensión la filtraba solo el selector de
  archivos. Ahora el logo tiene que ser PNG o JPG por el nombre, por el tipo y
  por el contenido al guardarlo, y `local_samce_pluginfile()` sirve solo esos
  dos tipos.
- **El mensaje de https nombra los tres hosts aceptados (H7):** `localhost`,
  `127.0.0.1` y `host.docker.internal`, que es el que usa la réplica local.

## El aviso no vuelve a salir sobre un intento aceptado (0.3.33, N4)

En la ejecución del 15/12/2026 el aviso de monitoreo volvió a tapar un intento
que el alumno ya había aceptado, al entrar de nuevo, y trabó al rendidor a mitad
de la sesión 1009.

**Por qué pasaba.** El servidor guarda la constancia del aviso por intento
(`local_samce_notice_<intento>`) y la puerta del servidor deja pasar con ella.
Pero las dos páginas que muestran el aviso decidían solo con la marca del
navegador (`local_samce:consent:<intento>` en `localStorage`): `consent.js` en
la página del intento, y `consent_gate.js` en la del cuestionario, que además de
`unfinishedattemptid` exigía esa marca. Sin ella (otro navegador, un perfil nuevo
de Chrome, como el que abre el rendidor en cada sesión, o los datos del sitio
borrados) el servidor dejaba entrar y el navegador volvía a pedir el aviso.

**Qué cambió.** Manda la constancia del servidor:

- `hook_callbacks` le pasa a `consent.js` si el intento ya tiene la constancia
  (`accepted`). Con ella no se muestra el aviso, se repone la marca del
  navegador y arranca la captura. La aceptación pendiente de la página del
  cuestionario se sigue mirando antes, así que el camino normal no cambia.
- `consent_accepted` no se repite: con la constancia del servidor se emite solo
  si todavía no llegó ningún lote del intento (`firstcapture`, la marca
  `capture_watch::SEEN_PREFIX` que pone `send_events.php`). Así cubre el caso
  en que se perdió la aceptación pendiente antes de la primera página.
- `consent_gate.js` no pregunta al continuar un intento cuando llega
  `unfinishedattemptid`, que el servidor manda solo si tiene la constancia.

Sin la constancia del servidor el aviso se sigue pidiendo igual que antes.

## Lo que dice el aviso, y otros hallazgos de la revisión (0.3.34)

- **El aviso informa lo que antes faltaba (F040, F041, F045).** Que un sistema
  automático analiza las señales y puede asignar alertas y un nivel de riesgo,
  que se ven junto al nombre; que acceden los docentes del curso y el personal
  autorizado a supervisar, no solo «el docente responsable», porque la capacidad
  del panel también la tiene el gestor; y que al terminar puede publicarse una
  huella que no se borra. Sin un plazo de conservación cargado, dice además que
  los datos pueden usarse para mejorar el análisis. Un intento ya aceptado no lo
  vuelve a pedir.
- **`panelurl` viene vacío (F044).** Traía el panel del equipo: un campus que se
  olvidaba de cambiarlo mandaba a sus docentes, con sus datos, a un sitio ajeno.
  El valor ya guardado no cambia al actualizar.
- **Un aviso bloqueado por Moodle se reintenta (F042).** Su seguridad de cURL no
  manda nada y no informa error: se tomaba por enviado y la sesión no se abría.
  Ahora, sin código HTTP no hubo respuesta.
- **El registro de privacidad de Moodle incluye al docente (F043):** lo que viaja
  de él al abrir el panel.

## Los hallazgos de gravedad baja de la revisión (0.3.35)

- **Los nombres de cursos y exámenes viajan como texto (F186).** `format_string()`
  devuelve HTML, y «Física & Química» llegaba como «Física &amp; Química» a los
  archivos exportados. Los filtros (multilang) se siguen aplicando, ahora también
  al entrar desde un curso.
- **Un lanzamiento general que el backend no puede leer se corta en Moodle (F188)**,
  con el motivo y la otra forma de entrar. Antes el panel decía que el enlace
  había vencido. No se recorta la lista: al docente le faltarían cursos sin saberlo.
- **Solo se reintenta lo que puede mejorar (F191, F192).** Un 400, un 409 o un 413
  se descartan y quedan en el registro de la tarea. El aviso «Sin captura» repite
  su `seq` en cada reintento, así no se duplica. Si llega más de 10 minutos
  después del cierre se pierde: el backend sella la sesión, y no puede sumarle
  nada después.
- **Lo que espera en la cola respeta el ajuste y no lleva el nombre (F193, F198).**
  Con `capture_enabled` apagado, una tarea ya encolada termina sin enviar nada. El
  nombre del alumno se lee al correr la tarea. No se usó `set_userid()`: Moodle
  cancela la tarea si la cuenta está suspendida, y se perdería la entrega.
- **Sin contacto de la institución, el aviso lo dice (F195)** y manda al alumno a
  consultarlo con su docente.
- **Un nombre de institución hecho solo de espacios Unicode es un nombre vacío
  (F197)**, como para el backend.

## El tope del lanzamiento es el de la dirección, y el sitio se controla como en el backend (0.3.36)

- **El lanzamiento general se corta por el largo de la dirección (F188).** El tope
  anterior, 16.000 caracteres de token, era el del cuerpo que lee el backend,
  pero antes el token viaja en la dirección del panel, y Vercel contesta 414 a
  partir de 14 KB. `token_signer::fits_launch()` mide ahora la dirección entera,
  con el dominio y los parámetros, y admite hasta 13.000 caracteres.
- **El sitio web que el backend no puede leer no se guarda ni viaja (F197).**
  `parse_url` de PHP acepta direcciones que `url.Parse` de Go rechaza, como
  `https://exa mple.com` o `https://campus.example/%zz`, y con ellas el backend
  descartaba la institución entera. `institution` controla además el host, el
  puerto y los `%`, para el sitio y para el logo. `claim()` aplica las reglas de
  los ajustes a lo que ya estaba guardado.
