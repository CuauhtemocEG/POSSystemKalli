/**
 * Vigilancia de sesión del lado cliente.
 *
 * La fuente de verdad es la sesión PHP (auth-check.php), no el JWT: el token tiene
 * una vida fija de 8 h y podía caducar mientras la sesión seguía viva, lo que
 * provocaba un ciclo login.php → index.php → login.php con el aviso repitiéndose.
 *
 * Cuando la sesión expira se muestra UN solo aviso, se detienen las comprobaciones
 * y se cierra la sesión en el servidor (auth/logout.php borra cookies httpOnly).
 */
(function () {
    'use strict';

    const BASE = ((window.APP_CONFIG && window.APP_CONFIG.basePath) || '').replace(/\/$/, '');
    const STATUS_URL = BASE + '/auth/session-status.php';
    const LOGOUT_URL = BASE + '/auth/logout.php?motivo=inactividad';
    const CHECK_MS = 30 * 1000;

    let expirada = false;   // evita avisos y redirecciones repetidas
    let timer = null;

    function sesionExpirada() {
        if (expirada) return;
        expirada = true;
        if (timer) { clearInterval(timer); timer = null; }

        const salir = () => { window.location.replace(LOGOUT_URL); };

        if (window.Swal && typeof Swal.fire === 'function') {
            Swal.fire({
                icon: 'warning',
                title: 'Sesión expirada',
                text: 'Tu sesión ha expirado. Por favor, inicia sesión nuevamente.',
                confirmButtonText: 'Ir al login',
                allowOutsideClick: false,
                allowEscapeKey: false,
            }).then(salir);
            // Si nadie toca la pantalla, salir solo después de unos segundos
            setTimeout(salir, 8000);
        } else {
            salir();
        }
    }

    async function verificarSesion() {
        if (expirada) return;
        try {
            const r = await originalFetch(STATUS_URL, { credentials: 'same-origin', cache: 'no-store' });
            if (r.status === 401) sesionExpirada();
            // Otros errores (500, sin red) no cierran la sesión: se reintenta en la siguiente vuelta
        } catch (e) {
            /* sin conexión: no hacer nada */
        }
    }

    function esMismoOrigen(input) {
        try {
            const url = typeof input === 'string' ? input : (input && input.url) || '';
            return new URL(url, window.location.href).origin === window.location.origin;
        } catch (e) {
            return true;
        }
    }

    // Interceptor: cualquier 401 de una petición propia marca la sesión como expirada
    const originalFetch = window.fetch.bind(window);
    window.fetch = function (input, init) {
        return originalFetch(input, init).then(function (response) {
            if (response.status === 401 && esMismoOrigen(input)) sesionExpirada();
            return response;
        });
    };

    // Exponer para código existente que quiera forzar el aviso
    window.handleUnauthorized = sesionExpirada;

    document.addEventListener('DOMContentLoaded', verificarSesion);
    timer = setInterval(function () { if (!document.hidden) verificarSesion(); }, CHECK_MS);
    // Al volver a la pestaña (p. ej. tablet que estuvo bloqueada) comprobar de inmediato
    document.addEventListener('visibilitychange', function () { if (!document.hidden) verificarSesion(); });
})();
