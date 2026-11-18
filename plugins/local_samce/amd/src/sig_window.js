/**
 * Señales de la ventana (RF10): pantalla completa y tamaño de ventana; y la
 * conexión (perdida y recuperada) y el perfil del cliente.
 *
 * PANTALLA COMPLETA. El evento fullscreenchange solo se dispara cuando la
 * pantalla completa se pide desde un script; con F11 el navegador no avisa.
 * Por eso además se compara el tamaño de la ventana con el de la pantalla, y
 * cada cambio lleva su origen: "api" o "size".
 *
 * CONEXIÓN. Explica los huecos de eventos, y evita leer como sospechosa una
 * pausa que en realidad fue una caída de red. Acá solo se informa lo que dice
 * el navegador (source "browser"), que no es confiable: no dispara "offline" si
 * la máquina conserva otra interfaz de red o si lo que se perdió es internet y
 * no la conexión local. Por eso capture.js además lo deduce de los envíos
 * fallidos (source "send").
 *
 * PERFIL. Una sola vez por intento, para trazabilidad: familia y versión mayor
 * del navegador, y si el dispositivo es táctil. No se guarda el user agent
 * completo (RNF02).
 *
 * @module     local_samce/sig_window
 * @copyright  SAMCE
 */
define('local_samce/sig_window', [], function() {
    'use strict';

    var RESIZE_DEBOUNCE_MS = 300;

    /**
     * Familia y versión mayor del navegador a partir del user agent.
     *
     * @param {string} userAgent
     * @return {Object} {browser_family, browser_major}
     */
    var browserOf = function(userAgent) {
        // El orden importa: Edge y Opera también dicen "Chrome"; Chrome también dice "Safari".
        var candidates = [
            ['Edge', /Edg\/(\d+)/],
            ['Opera', /OPR\/(\d+)/],
            ['Firefox', /Firefox\/(\d+)/],
            ['Chrome', /Chrome\/(\d+)/],
            ['Safari', /Version\/(\d+).*Safari/]
        ];
        for (var i = 0; i < candidates.length; i++) {
            var match = candidates[i][1].exec(userAgent || '');
            if (match) {
                return {browser_family: candidates[i][0], browser_major: parseInt(match[1], 10)};
            }
        }
        return {browser_family: 'Other', browser_major: 0};
    };

    /**
     * @param {Window} win
     * @return {Object} datos del evento client_profile.
     */
    var profileOf = function(win) {
        var navigatorRef = win.navigator || {};
        var profile = browserOf(navigatorRef.userAgent);
        profile.is_touch = (navigatorRef.maxTouchPoints || 0) > 0;
        // is_touch da verdadero en cualquier notebook con pantalla táctil, así
        // que no separa una tablet. El puntero principal (grueso = dedo) y si
        // hay algún puntero fino (mouse, trackpad) sí. Solo se agregan si el
        // navegador sabe responder; es un dato de control, no una huella.
        if (typeof win.matchMedia === 'function') {
            profile.pointer_coarse = !!win.matchMedia('(pointer: coarse)').matches;
            profile.any_pointer_fine = !!win.matchMedia('(any-pointer: fine)').matches;
        }
        return profile;
    };

    var fillsScreen = function(win) {
        var screen = win.screen;
        if (!screen) {
            return false;
        }
        return Math.abs(win.innerWidth - screen.width) <= 1 && Math.abs(win.innerHeight - screen.height) <= 1;
    };

    /**
     * @param {Object} env entorno de la captura (win, doc, now, emit, safe).
     * @return {Object} {stop, flush}
     */
    var start = function(env) {
        var win = env.win;
        var doc = env.doc;
        var resizeTimer = null;
        var sizeFullscreen = fillsScreen(win);

        var emitResize = env.safe(function() {
            resizeTimer = null;
            env.emit('resize', {w: win.innerWidth, h: win.innerHeight});

            var filled = fillsScreen(win);
            if (filled !== sizeFullscreen && !doc.fullscreenElement) {
                env.emit('fullscreen', {on: filled, source: 'size'});
            }
            sizeFullscreen = filled;
        });

        var onResize = env.safe(function() {
            if (resizeTimer !== null) {
                win.clearTimeout(resizeTimer);
            }
            resizeTimer = win.setTimeout(emitResize, RESIZE_DEBOUNCE_MS);
        });

        var onFullscreen = env.safe(function() {
            env.emit('fullscreen', {on: !!doc.fullscreenElement, source: 'api'});
        });

        // Un mismo corte real se informa una sola vez (TT_S5_04). capture.js comparte
        // en env.connection qué corte está abierto: si ya dedujo uno de los envíos,
        // el offline del navegador es el mismo corte. Y la vuelta del navegador se
        // informa solo si se informó su corte. Sin env.connection (pruebas de este
        // módulo solo), lleva la cuenta propia.
        var connection = env.connection || (function() {
            var open = false;
            return {
                sendOpen: function() {
                    return false;
                },
                browserOpen: function() {
                    return open;
                },
                setBrowserOpen: function(value) {
                    open = value === true;
                }
            };
        })();

        var onOnline = env.safe(function() {
            if (!connection.browserOpen()) {
                return;
            }
            connection.setBrowserOpen(false);
            env.emit('connection', {online: true, source: 'browser'});
        });
        var onOffline = env.safe(function() {
            if (connection.browserOpen() || connection.sendOpen()) {
                return;
            }
            connection.setBrowserOpen(true);
            env.emit('connection', {online: false, source: 'browser'});
        });

        // El corte del navegador quedó abierto en la página anterior (se navegó sin
        // red y el online le llegó a otra página): si ahora hay red, se cierra, para
        // que no tape los cortes que vengan después.
        env.safe(function() {
            var navigatorRef = win.navigator || {};
            if (connection.browserOpen() && navigatorRef.onLine !== false) {
                onOnline();
            }
        })();

        win.addEventListener('resize', onResize);
        doc.addEventListener('fullscreenchange', onFullscreen);
        win.addEventListener('online', onOnline);
        win.addEventListener('offline', onOffline);

        return {
            stop: function() {
                if (resizeTimer !== null) {
                    win.clearTimeout(resizeTimer);
                }
                win.removeEventListener('resize', onResize);
                doc.removeEventListener('fullscreenchange', onFullscreen);
                win.removeEventListener('online', onOnline);
                win.removeEventListener('offline', onOffline);
            },

            /** Un cambio de tamaño que todavía espera su pausa se informa antes de que salga el lote. */
            flush: function() {
                if (resizeTimer !== null) {
                    win.clearTimeout(resizeTimer);
                    emitResize();
                }
            }
        };
    };

    return {start: start, browserOf: browserOf, profileOf: profileOf};
});
