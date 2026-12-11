<?php
require_once __DIR__ . '/conexion.php'; // config + sesión con cookie segura

// Si ya hay una sesión válida no tiene caso mostrar el formulario
if (!empty($_SESSION['authenticated']) && !empty($_SESSION['user_data'])) {
    header('Location: ' . APP_BASE_PATH . '/index.php');
    exit;
}

// Token CSRF del formulario: auth/login.php solo acepta peticiones que lo traigan
if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}
$csrf  = $_SESSION['login_csrf'];
$nonce = base64_encode(random_bytes(16));

// Cabeceras de seguridad: sin caché, sin incrustar en otros sitios y solo scripts propios
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$nonce}'; style-src 'self' 'nonce-{$nonce}'; img-src 'self' data:; font-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'; object-src 'none'");

$aviso = match ($_GET['message'] ?? '') {
    'logout_success' => ['ok', 'bi-check-circle-fill', 'Cerraste sesión correctamente.'],
    'expired'        => ['warn', 'bi-clock-history', 'Tu sesión expiró por inactividad. Vuelve a entrar.'],
    default          => null,
};
$e = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

// Marca del restaurante: logo subido en Configuración; si no hay, los logos originales
// (instalación propia) o el nombre del negocio en texto (modo SaaS).
$lgLogo = null;
$lgName = APP_NAME;
try {
    $lgLogo = \POS\Branding\Logos::customAppLogo();
    $lgName = \POS\Branding\Logos::businessName();
} catch (Throwable $err) {
    error_log('[login] marca: ' . $err->getMessage());
}
$lgDefault = !\POS\Branding\Logos::saasMode() && is_file(__DIR__ . '/assets/img/logo-login-blanco.png');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#1a1a1a">
    <title>Iniciar sesión · <?= $e(APP_NAME) ?></title>
    <script nonce="<?= $nonce ?>">
        try { if (localStorage.getItem('kalli-theme') === 'light') document.documentElement.dataset.theme = 'light'; } catch (err) {}
    </script>
    <link rel="stylesheet" href="<?= asset('vendor/fonts/fonts.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= asset('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
    <style nonce="<?= $nonce ?>">
        *, *::before, *::after { box-sizing: border-box; }
        html, body { margin: 0; }
        [hidden] { display: none !important; }

        body {
            min-height: 100vh;
            min-height: 100dvh;
            display: grid;
            place-items: center;
            padding: max(24px, env(safe-area-inset-top)) 16px max(24px, env(safe-area-inset-bottom));
            background:
                radial-gradient(1100px 520px at 85% -10%, rgb(var(--accent-500) / 0.16), transparent 60%),
                radial-gradient(800px 480px at -10% 110%, rgb(var(--accent-700) / 0.18), transparent 60%),
                rgb(var(--k-900));
            color: rgb(var(--k-200));
            font-family: var(--font-sans);
            font-size: 15px;
            -webkit-font-smoothing: antialiased;
        }

        /* ── Contenedor dividido ─────────────────────────── */
        .lg-shell {
            width: min(980px, 100%);
            display: grid;
            grid-template-columns: 1.05fr 1fr;
            border-radius: 22px;
            overflow: hidden;
            background: rgb(var(--k-800));
            border: 1px solid rgb(var(--k-700));
            box-shadow: 0 30px 80px rgb(0 0 0 / 0.35);
        }
        html[data-theme="light"] .lg-shell { box-shadow: 0 30px 70px rgb(30 50 60 / 0.14); }

        /* ── Panel de marca (siempre oscuro) ─────────────── */
        .lg-brand {
            position: relative;
            display: flex;
            flex-direction: column;
            gap: 28px;
            padding: 44px 42px 36px;
            color: #f1f5f6;
            background: linear-gradient(155deg, rgb(var(--accent-700)) 0%, rgb(var(--accent-900)) 55%, #10181b 100%);
            isolation: isolate;
        }
        .lg-brand::before {
            content: '';
            position: absolute;
            inset: 0;
            z-index: -1;
            background-image: radial-gradient(rgb(255 255 255 / 0.07) 1px, transparent 1px);
            background-size: 22px 22px;
            mask-image: linear-gradient(180deg, #000 0%, transparent 85%);
            -webkit-mask-image: linear-gradient(180deg, #000 0%, transparent 85%);
        }
        .lg-brand-logo { width: 190px; max-width: 70%; height: auto; display: block; }
        .lg-brand-copy { margin-top: auto; }
        .lg-brand h2 {
            margin: 0 0 10px;
            font-size: 1.7rem;
            line-height: 1.2;
            font-weight: 700;
            letter-spacing: -0.01em;
            color: #fff;
        }
        .lg-brand p { margin: 0; color: rgb(255 255 255 / 0.72); line-height: 1.55; font-size: 0.95rem; }
        .lg-feats { list-style: none; margin: 22px 0 0; padding: 0; display: grid; gap: 12px; }
        .lg-feats li { display: flex; align-items: center; gap: 12px; font-size: 0.9rem; color: rgb(255 255 255 / 0.86); }
        .lg-feats i {
            width: 34px; height: 34px; flex: none;
            display: grid; place-items: center;
            border-radius: 10px;
            background: rgb(255 255 255 / 0.08);
            border: 1px solid rgb(255 255 255 / 0.10);
            font-size: 1rem;
            color: rgb(var(--accent-200));
        }
        html[data-theme="light"] .lg-feats i { color: rgb(184 210 218); }
        .lg-brand-foot {
            display: flex; align-items: center; gap: 8px;
            font-size: 0.78rem; color: rgb(255 255 255 / 0.5);
        }
        .lg-brand-foot i { color: rgb(var(--c-emerald)); }

        /* ── Panel del formulario ────────────────────────── */
        .lg-main { padding: 48px 46px 36px; display: flex; flex-direction: column; }
        .lg-logo-mobile { display: none; }
        .lg-brand-logo--custom { width: auto; max-width: 220px; max-height: 120px; object-fit: contain; }
        .lg-brand .lg-brand-name { margin: 0; font-family: 'Montserrat', 'Inter', system-ui, sans-serif; font-size: 1.9rem; font-weight: 700; color: #fff; line-height: 1.15; }
        .lg-main h1 { margin: 0; font-size: 1.6rem; font-weight: 700; color: rgb(var(--k-50)); letter-spacing: -0.01em; }
        .lg-sub { margin: 6px 0 26px; color: rgb(var(--k-400)); font-size: 0.92rem; line-height: 1.5; }

        .lg-note {
            display: flex; align-items: flex-start; gap: 10px;
            padding: 12px 14px; margin-bottom: 18px;
            border-radius: 12px; font-size: 0.88rem; line-height: 1.45;
            border: 1px solid;
        }
        .lg-note i { font-size: 1.05rem; line-height: 1.3; }
        .lg-note--ok   { color: rgb(var(--t-emerald)); background: rgb(var(--c-emerald) / 0.10); border-color: rgb(var(--c-emerald) / 0.28); }
        .lg-note--warn { color: rgb(var(--t-amber));   background: rgb(var(--c-amber) / 0.10);   border-color: rgb(var(--c-amber) / 0.30); }
        .lg-note--err  { color: rgb(var(--t-rose));    background: rgb(var(--c-rose) / 0.10);    border-color: rgb(var(--c-rose) / 0.30); }
        .lg-note a, .lg-note button.lg-link { color: inherit; font-weight: 600; }

        form { display: grid; gap: 18px; }
        .lg-field label {
            display: block; margin-bottom: 7px;
            font-size: 0.84rem; font-weight: 600; color: rgb(var(--k-300));
        }
        .lg-input { position: relative; }
        .lg-input > i {
            position: absolute; left: 14px; top: 50%; transform: translateY(-50%);
            color: rgb(var(--k-500)); font-size: 1.05rem; pointer-events: none;
            transition: color .15s ease;
        }
        .lg-input input {
            width: 100%; height: 50px;
            padding: 0 14px 0 44px;
            border-radius: 12px;
            border: 1px solid rgb(var(--k-700));
            background: rgb(var(--k-850));
            color: rgb(var(--k-50));
            font: inherit; font-size: 0.97rem;
            transition: border-color .15s ease, box-shadow .15s ease, background-color .15s ease;
        }
        .lg-input input::placeholder { color: rgb(var(--k-500)); }
        .lg-input input:hover { border-color: rgb(var(--k-600)); }
        .lg-input input:focus {
            outline: none;
            border-color: rgb(var(--accent-500));
            box-shadow: 0 0 0 4px rgb(var(--accent-500) / 0.18);
            background: rgb(var(--k-800));
        }
        .lg-input:focus-within > i { color: rgb(var(--accent-400)); }
        .lg-input input[aria-invalid="true"] { border-color: rgb(var(--c-rose) / 0.7); }
        .lg-input--pass input { padding-right: 52px; }
        .lg-eye {
            position: absolute; right: 6px; top: 50%; transform: translateY(-50%);
            width: 40px; height: 40px; border: 0; border-radius: 10px;
            background: transparent; color: rgb(var(--k-400)); cursor: pointer;
            display: grid; place-items: center; font-size: 1.1rem;
        }
        .lg-eye:hover { color: rgb(var(--k-100)); background: rgb(var(--k-700) / 0.6); }
        .lg-hint {
            display: flex; align-items: center; gap: 6px;
            margin-top: 7px; font-size: 0.8rem; color: rgb(var(--t-amber));
        }

        .lg-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        .lg-check { display: inline-flex; align-items: center; gap: 9px; cursor: pointer; font-size: 0.88rem; color: rgb(var(--k-300)); user-select: none; }
        .lg-check input { width: 18px; height: 18px; margin: 0; accent-color: rgb(var(--accent-500)); cursor: pointer; }
        .lg-link {
            border: 0; background: none; padding: 0; cursor: pointer;
            font: inherit; font-size: 0.88rem; font-weight: 600;
            color: rgb(var(--accent-300)); text-decoration: none;
        }
        .lg-link:hover { text-decoration: underline; }
        .lg-help {
            padding: 12px 14px; border-radius: 12px;
            background: rgb(var(--k-850)); border: 1px dashed rgb(var(--k-600));
            font-size: 0.85rem; line-height: 1.5; color: rgb(var(--k-300));
        }
        .lg-help strong { color: rgb(var(--k-100)); }

        .lg-submit {
            height: 52px; margin-top: 4px;
            display: inline-flex; align-items: center; justify-content: center; gap: 10px;
            border: 0; border-radius: 12px; cursor: pointer;
            background: rgb(var(--accent-500));
            color: #fff; font: inherit; font-size: 1rem; font-weight: 700;
            box-shadow: 0 10px 24px rgb(var(--accent-600) / 0.35);
            transition: background-color .15s ease, transform .15s ease, box-shadow .15s ease;
        }
        .lg-submit:hover:not(:disabled) { background: rgb(var(--accent-600)); transform: translateY(-1px); }
        .lg-submit:active:not(:disabled) { transform: translateY(0); }
        .lg-submit:disabled { cursor: not-allowed; opacity: 0.7; box-shadow: none; }
        .lg-submit.is-ok { background: rgb(var(--c-emerald)); opacity: 1; }
        .lg-spin { width: 18px; height: 18px; border-radius: 50%; border: 2px solid rgb(255 255 255 / 0.35); border-top-color: #fff; animation: lg-spin .7s linear infinite; }
        @keyframes lg-spin { to { transform: rotate(360deg); } }

        .lg-foot {
            margin-top: auto; padding-top: 28px;
            display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap;
            font-size: 0.76rem; color: rgb(var(--k-500));
        }
        .lg-foot span { display: inline-flex; align-items: center; gap: 6px; }

        .lg-theme {
            position: fixed; z-index: 5;
            top: max(16px, env(safe-area-inset-top)); right: 16px;
            width: 42px; height: 42px; display: grid; place-items: center;
            border-radius: 12px; cursor: pointer;
            border: 1px solid rgb(var(--k-700));
            background: rgb(var(--k-800) / 0.9);
            color: rgb(var(--k-300)); font-size: 1.05rem;
            backdrop-filter: blur(10px);
        }
        .lg-theme:hover { color: rgb(var(--k-50)); }

        .lg-shake { animation: lg-shake .38s ease; }
        @keyframes lg-shake { 20%, 60% { transform: translateX(-6px); } 40%, 80% { transform: translateX(6px); } }
        @media (prefers-reduced-motion: reduce) {
            .lg-shake, .lg-spin { animation: none; }
            .lg-submit { transition: none; }
        }

        /* ── Tablet y móvil ──────────────────────────────── */
        @media (max-width: 859.98px) {
            .lg-shell { grid-template-columns: 1fr; max-width: 460px; }
            .lg-brand { display: none; }
            .lg-main { padding: 34px 26px 26px; }
            .lg-logo-mobile { display: block; width: 150px; height: auto; margin: 0 0 26px; }
            .lg-logo-mobile--custom { width: auto; max-width: 170px; max-height: 90px; object-fit: contain; }
            .lg-logo-mobile--light { display: none; }
            html[data-theme="light"] .lg-logo-mobile--dark { display: none; }
            html[data-theme="light"] .lg-logo-mobile--light { display: block; }
        }
        @media (max-width: 420px) {
            body { padding-left: 12px; padding-right: 12px; place-items: start center; padding-top: 72px; }
            .lg-main { padding: 28px 20px 22px; }
            .lg-shell { border-radius: 18px; }
        }
    </style>
</head>
<body>
    <button type="button" class="lg-theme" id="lg-theme" aria-label="Cambiar a tema claro">
        <i class="bi bi-moon-stars-fill" aria-hidden="true"></i>
    </button>

    <div class="lg-shell">
        <aside class="lg-brand" aria-hidden="true">
            <?php if ($lgLogo !== null): ?>
                <img class="lg-brand-logo lg-brand-logo--custom" src="<?= $e(\POS\Branding\Logos::url($lgLogo)) ?>" alt="">
            <?php elseif ($lgDefault): ?>
                <img class="lg-brand-logo" src="<?= asset('img/logo-login-blanco.png') ?>" alt="">
            <?php else: ?>
                <p class="lg-brand-name"><?= $e($lgName) ?></p>
            <?php endif; ?>
            <div class="lg-brand-copy">
                <h2>Todo el servicio,<br>en un solo lugar.</h2>
                <p>Mesas, comandas, cocina y cortes de caja conectados en tiempo real.</p>
                <ul class="lg-feats">
                    <li><i class="bi bi-grid-3x3-gap-fill"></i>Mesas y órdenes al momento</li>
                    <li><i class="bi bi-fire"></i>Cocina, bar y desayunos sincronizados</li>
                    <li><i class="bi bi-shield-lock-fill"></i>Cancelaciones con PIN del administrador</li>
                </ul>
            </div>
            <div class="lg-brand-foot"><i class="bi bi-circle-fill"></i> <?= $e(APP_SHORT_NAME) ?> · v<?= $e(APP_VERSION) ?></div>
        </aside>

        <main class="lg-main">
            <?php if ($lgLogo !== null): ?>
                <img class="lg-logo-mobile lg-logo-mobile--custom" src="<?= $e(\POS\Branding\Logos::url($lgLogo)) ?>" alt="<?= $e($lgName) ?>">
            <?php elseif ($lgDefault): ?>
                <img class="lg-logo-mobile lg-logo-mobile--dark" src="<?= asset('img/logo-login-blanco.png') ?>" alt="<?= $e(APP_NAME) ?>">
                <img class="lg-logo-mobile lg-logo-mobile--light" src="<?= asset('img/logo-login-negro.png') ?>" alt="<?= $e(APP_NAME) ?>">
            <?php endif; ?>

            <h1>Iniciar sesión</h1>
            <p class="lg-sub">Entra con el usuario que te asignó el administrador.</p>

            <?php if ($aviso): ?>
                <div class="lg-note lg-note--<?= $aviso[0] ?>" role="status">
                    <i class="bi <?= $aviso[1] ?>" aria-hidden="true"></i><span><?= $e($aviso[2]) ?></span>
                </div>
            <?php endif; ?>

            <div class="lg-note lg-note--err" id="lg-error" role="alert" hidden>
                <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i><span id="lg-error-text"></span>
            </div>

            <form id="lg-form" novalidate>
                <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">

                <div class="lg-field">
                    <label for="login">Usuario o correo</label>
                    <div class="lg-input">
                        <i class="bi bi-person" aria-hidden="true"></i>
                        <input type="text" id="login" name="login" required maxlength="100"
                               autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false"
                               placeholder="ej. jperez" autofocus>
                    </div>
                </div>

                <div class="lg-field">
                    <label for="password">Contraseña</label>
                    <div class="lg-input lg-input--pass">
                        <i class="bi bi-lock" aria-hidden="true"></i>
                        <input type="password" id="password" name="password" required maxlength="256"
                               autocomplete="current-password" placeholder="Tu contraseña"
                               aria-describedby="lg-caps">
                        <button type="button" class="lg-eye" id="lg-eye" aria-label="Mostrar contraseña" aria-pressed="false">
                            <i class="bi bi-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div class="lg-hint" id="lg-caps" hidden><i class="bi bi-capslock-fill" aria-hidden="true"></i>Bloq Mayús está activado</div>
                </div>

                <div class="lg-row">
                    <label class="lg-check">
                        <input type="checkbox" id="lg-remember">
                        Recordar mi usuario
                    </label>
                    <button type="button" class="lg-link" id="lg-forgot" aria-expanded="false" aria-controls="lg-help">¿Olvidaste tu contraseña?</button>
                </div>

                <div class="lg-help" id="lg-help" hidden>
                    Por seguridad la contraseña no se recupera por correo. <strong>Pide al administrador</strong> que te asigne una nueva desde <strong>Usuarios</strong>.
                </div>

                <button type="submit" class="lg-submit" id="lg-submit">
                    <span id="lg-submit-text">Entrar</span>
                    <i class="bi bi-arrow-right" id="lg-submit-icon" aria-hidden="true"></i>
                </button>
            </form>

            <div class="lg-foot">
                <span><i class="bi bi-shield-check" aria-hidden="true"></i>La sesión se cierra tras <?= SESSION_TIMEOUT >= 3600 ? (int) round(SESSION_TIMEOUT / 3600) . ' h' : max(1, (int) round(SESSION_TIMEOUT / 60)) . ' min' ?> sin uso</span>
                <span>© <?= date('Y') ?> <?= $e(APP_SHORT_NAME) ?></span>
            </div>
        </main>
    </div>

    <script nonce="<?= $nonce ?>">
    (function () {
        'use strict';
        var KEEP = ['kalli-theme', 'kalli-login-user'];
        var $ = function (id) { return document.getElementById(id); };
        var store = {
            get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
            set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) {} },
            del: function (k) { try { localStorage.removeItem(k); } catch (e) {} }
        };

        // Limpia datos de la sesión anterior (equipos compartidos), conservando tema y usuario recordado
        function limpiarNavegador() {
            try {
                var keep = {};
                KEEP.forEach(function (k) { var v = localStorage.getItem(k); if (v !== null) keep[k] = v; });
                localStorage.clear();
                Object.keys(keep).forEach(function (k) { localStorage.setItem(k, keep[k]); });
                sessionStorage.clear();
            } catch (e) {}
            if ('caches' in window) {
                caches.keys().then(function (names) { names.forEach(function (n) { caches.delete(n); }); }).catch(function () {});
            }
        }
        limpiarNavegador();

        // ── Tema ──
        var themeBtn = $('lg-theme');
        function pintarTema() {
            var light = document.documentElement.dataset.theme === 'light';
            themeBtn.querySelector('i').className = light ? 'bi bi-sun-fill' : 'bi bi-moon-stars-fill';
            themeBtn.setAttribute('aria-label', light ? 'Cambiar a tema oscuro' : 'Cambiar a tema claro');
        }
        themeBtn.addEventListener('click', function () {
            var light = document.documentElement.dataset.theme !== 'light';
            if (light) document.documentElement.dataset.theme = 'light';
            else delete document.documentElement.dataset.theme;
            store.set('kalli-theme', light ? 'light' : 'dark');
            pintarTema();
        });
        pintarTema();

        var form = $('lg-form'), login = $('login'), pass = $('password');
        var btn = $('lg-submit'), btnText = $('lg-submit-text'), btnIcon = $('lg-submit-icon');
        var errBox = $('lg-error'), errText = $('lg-error-text');
        var remember = $('lg-remember');
        var bloqueoTimer = null;

        // ── Usuario recordado (solo el nombre de usuario, nunca la contraseña) ──
        var recordado = store.get('kalli-login-user');
        if (recordado) {
            login.value = recordado;
            remember.checked = true;
            pass.focus();
        }

        // ── Mostrar / ocultar contraseña ──
        $('lg-eye').addEventListener('click', function () {
            var ver = pass.type === 'password';
            pass.type = ver ? 'text' : 'password';
            this.setAttribute('aria-pressed', ver ? 'true' : 'false');
            this.setAttribute('aria-label', ver ? 'Ocultar contraseña' : 'Mostrar contraseña');
            this.querySelector('i').className = ver ? 'bi bi-eye-slash' : 'bi bi-eye';
            pass.focus();
        });

        // ── Aviso de Bloq Mayús ──
        function revisarCaps(ev) {
            if (ev.getModifierState) $('lg-caps').hidden = !ev.getModifierState('CapsLock');
        }
        pass.addEventListener('keydown', revisarCaps);
        pass.addEventListener('keyup', revisarCaps);
        pass.addEventListener('blur', function () { $('lg-caps').hidden = true; });

        // ── Ayuda de contraseña ──
        $('lg-forgot').addEventListener('click', function () {
            var help = $('lg-help');
            help.hidden = !help.hidden;
            this.setAttribute('aria-expanded', help.hidden ? 'false' : 'true');
        });

        function mostrarError(msg, recargar) {
            errText.textContent = msg;
            if (recargar) {
                var b = document.createElement('button');
                b.type = 'button';
                b.className = 'lg-link';
                b.textContent = ' Recargar página';
                b.addEventListener('click', function () { location.reload(); });
                errText.appendChild(document.createTextNode(' '));
                errText.appendChild(b);
            }
            errBox.hidden = false;
            errBox.classList.remove('lg-shake');
            void errBox.offsetWidth;
            errBox.classList.add('lg-shake');
        }
        function ocultarError() { errBox.hidden = true; login.removeAttribute('aria-invalid'); pass.removeAttribute('aria-invalid'); }

        function estadoBoton(modo, texto) {
            btn.classList.remove('is-ok');
            btnIcon.className = 'bi bi-arrow-right';
            btnIcon.hidden = false;
            var spin = btn.querySelector('.lg-spin');
            if (spin) spin.remove();
            btn.disabled = modo !== 'idle';
            btn.setAttribute('aria-busy', modo === 'loading' ? 'true' : 'false');
            if (modo === 'loading') {
                btnIcon.hidden = true;
                var s = document.createElement('span');
                s.className = 'lg-spin';
                s.setAttribute('aria-hidden', 'true');
                btn.insertBefore(s, btnText);
            } else if (modo === 'ok') {
                btn.classList.add('is-ok');
                btnIcon.className = 'bi bi-check-lg';
            } else if (modo === 'locked') {
                btnIcon.className = 'bi bi-hourglass-split';
            }
            btnText.textContent = texto || 'Entrar';
        }

        function bloquear(segundos) {
            clearInterval(bloqueoTimer);
            var fin = Date.now() + segundos * 1000;
            function tick() {
                var rest = Math.max(0, Math.round((fin - Date.now()) / 1000));
                if (rest <= 0) {
                    clearInterval(bloqueoTimer);
                    estadoBoton('idle');
                    ocultarError();
                    return;
                }
                var m = Math.floor(rest / 60), s = rest % 60;
                estadoBoton('locked', 'Intenta de nuevo en ' + m + ':' + (s < 10 ? '0' : '') + s);
            }
            tick();
            bloqueoTimer = setInterval(tick, 1000);
        }

        [login, pass].forEach(function (el) {
            el.addEventListener('input', function () { el.removeAttribute('aria-invalid'); });
        });

        form.addEventListener('submit', async function (ev) {
            ev.preventDefault();
            if (btn.disabled) return;
            ocultarError();

            var usuario = login.value.trim();
            if (!usuario || !pass.value) {
                if (!usuario) login.setAttribute('aria-invalid', 'true');
                if (!pass.value) pass.setAttribute('aria-invalid', 'true');
                mostrarError('Escribe tu usuario y tu contraseña.');
                (usuario ? pass : login).focus();
                return;
            }

            estadoBoton('loading', 'Verificando…');
            var res, data;
            try {
                res = await fetch('auth/login.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    credentials: 'same-origin',
                    body: JSON.stringify({ login: usuario, password: pass.value, csrf: form.elements.csrf.value })
                });
                data = await res.json().catch(function () { return {}; });
            } catch (e) {
                estadoBoton('idle');
                mostrarError('No hay conexión con el servidor. Revisa la red e inténtalo de nuevo.');
                return;
            }

            if (res.ok && data.success) {
                if (remember.checked) store.set('kalli-login-user', usuario);
                else store.del('kalli-login-user');
                pass.value = '';
                limpiarNavegador();
                var nombre = (data.user && data.user.nombre_completo) ? String(data.user.nombre_completo).split(' ')[0] : '';
                estadoBoton('ok', nombre ? '¡Hola, ' + nombre + '!' : '¡Bienvenido!');
                setTimeout(function () { location.replace((data.redirect || 'index.php') + '?t=' + Date.now()); }, 650);
                return;
            }

            pass.value = '';
            if (res.status === 429 || data.code === 'locked') {
                mostrarError(data.message || 'Demasiados intentos. Espera unos minutos.');
                bloquear(parseInt(data.retry_after, 10) || 60);
                return;
            }
            estadoBoton('idle');
            if (data.code === 'csrf') {
                mostrarError(data.message || 'La página expiró.', true);
                return;
            }
            if (res.status === 401) {
                pass.setAttribute('aria-invalid', 'true');
                pass.focus();
            }
            mostrarError(data.message || 'No se pudo iniciar sesión. Inténtalo de nuevo.');
        });
    })();
    </script>
</body>
</html>
