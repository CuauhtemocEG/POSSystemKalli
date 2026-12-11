<?php
// Verificar si ya hay una sesión activa antes de iniciar una nueva
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

include_once 'auth-check.php';
include_once 'includes/ConfiguracionSistema.php';
include_once 'conexion.php';

// Verificar que el usuario tenga permisos de administrador para configuración
if (!hasPermission('configuracion', 'editar')) {
    // Si no tiene permisos, mostrar página de error 403
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Acceso Denegado - Kalli Jaguar POS</title>
        <link rel="stylesheet" href="<?= asset('css/tokens.css') ?>">
        <link rel="stylesheet" href="<?= asset('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
        <link rel="stylesheet" href="<?= asset('vendor/tailwind/tailwind.css') ?>">
    </head>
    <body class="bg-slate-900 text-white min-h-screen">
        <?php include 'views/navbar.php'; ?>
        
        <div class="container mx-auto px-4 py-8">
            <div class="max-w-2xl mx-auto text-center">
                <div class="bg-red-900/20 border border-red-500 rounded-2xl p-8 mb-6">
                    <i class="bi bi-shield-exclamation text-6xl text-red-400 mb-4"></i>
                    <h1 class="text-3xl font-bold text-red-400 mb-4">Acceso Denegado</h1>
                    <p class="text-slate-300 mb-6">No tienes permisos para acceder a la configuración del sistema.</p>
                    <p class="text-slate-400 text-sm mb-6">Solo los administradores pueden modificar la configuración del sistema.</p>
                    <div class="flex justify-center space-x-4">
                        <a href="index.php" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-3 rounded-xl font-semibold transition-colors">
                            <i class="bi bi-house mr-2"></i>Volver al Inicio
                        </a>
                        <button onclick="history.back()" class="bg-slate-600 hover:bg-slate-700 text-white px-6 py-3 rounded-xl font-semibold transition-colors">
                            <i class="bi bi-arrow-left mr-2"></i>Regresar
                        </button>
                    </div>
                </div>
                
                <!-- Información del usuario actual -->
                <?php $user = getUserInfo(); ?>
                <div class="bg-slate-800 rounded-xl p-4 text-sm">
                    <p class="text-slate-400">Usuario actual: <span class="text-white"><?= htmlspecialchars($user['username']) ?></span></p>
                    <p class="text-slate-400">Rol: <span class="text-white capitalize"><?= htmlspecialchars($user['rol']) ?></span></p>
                </div>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit();
}

$pdo = conexion();
$config = new ConfiguracionSistema($pdo);
$cfg = $config->obtenerTodasConfiguraciones();
$v = static fn(string $k, $d = '') => (string)($cfg[$k] ?? $d);
$on = static fn(string $k, string $d = '0') => (string)($cfg[$k] ?? $d) === '1';
$h = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

// ── Estado del correo ──
$correoActivo = $on('email_habilitado', '1');
$usaSmtp = $on('use_smtp');
$smtpHost = $v('smtp_host');
$smtpListo = $usaSmtp && $smtpHost !== '' && $v('smtp_username') !== '' && $v('smtp_password') !== '';
$envios = [];
try {
    $envios = $pdo->query("SELECT fecha_envio, tipo, destino, estado FROM notificaciones_log WHERE tipo LIKE 'EMAIL%' ORDER BY fecha_envio DESC, id DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { /* sin tabla de registro */ }
$ultimo = $envios[0] ?? null;
$ultimoOk = $ultimo && $ultimo['estado'] === 'EXITOSO';
$tiposEnvio = ['EMAIL_PIN' => 'PIN de cancelación', 'EMAIL_TICKET' => 'Ticket', 'EMAIL_PRUEBA' => 'Prueba'];
$pinMin = max(1, (int)round(((int)$v('email_pin_expiracion', '600')) / 60));

// ── Impresión ──
$impAuto = $on('impresion_automatica');
$impNombre = $v('nombre_impresora');
$metodo = $v('metodo_impresion', 'local');
$logoOn = $on('logo_activado', '1');
$logoImg = $v('logo_imagen', (string) \POS\Branding\Logos::ticketDefault());
$logoTam = $v('logo_tamaño', 'grande');
// Solo los logos de este restaurante (en modo SaaS, su carpeta; nunca los de otro negocio)
$logos = \POS\Branding\Logos::available();
$logoImgOk = \POS\Branding\Logos::exists($logoImg);
$logoApp = \POS\Branding\Logos::customAppLogo($pdo);

// ── Sistema ──
$mysqlVersion = '';
try { $mysqlVersion = (string)$pdo->query('SELECT VERSION()')->fetchColumn(); } catch (Throwable $e) {}
$accesos = [];
try {
    $accesos = $pdo->query("
        SELECT s.creado_en, s.expires_at, s.revocado, s.ip_address, s.user_agent,
               u.username, u.nombre_completo, r.nombre AS rol
        FROM sesiones s
        LEFT JOIN usuarios u ON u.id = s.usuario_id
        LEFT JOIN roles r ON r.id = u.rol_id
        ORDER BY s.id DESC LIMIT 12")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
$dispositivo = static function (string $ua): string {
    $os = match (true) {
        str_contains($ua, 'iPad') => 'iPad',
        str_contains($ua, 'iPhone') => 'iPhone',
        str_contains($ua, 'Android') => 'Android',
        str_contains($ua, 'Windows') => 'Windows',
        str_contains($ua, 'Mac OS') => 'Mac',
        str_contains($ua, 'Linux') => 'Linux',
        default => 'Otro',
    };
    $nav = match (true) {
        str_contains($ua, 'Edg/') => 'Edge',
        str_contains($ua, 'Chrome/') => 'Chrome',
        str_contains($ua, 'Firefox/') => 'Firefox',
        str_contains($ua, 'Safari/') => 'Safari',
        default => '',
    };
    return trim($os . ($nav ? ' · ' . $nav : ''));
};
$horasSesion = SESSION_TIMEOUT >= 3600 ? round(SESSION_TIMEOUT / 3600) . ' h' : round(SESSION_TIMEOUT / 60) . ' min';
?>

<div class="ui-page cfg-page">
  <?php renderToolbar([
      'meta' => '<span class="app-actionbar-label"><i class="bi bi-sliders"></i>&nbsp;Ajustes del sistema</span>',
      'actions' => '<span class="ui-badge ui-badge--neutral"><i class="bi bi-person-gear"></i> Solo administración</span>',
  ]); ?>

  <!-- Resumen -->
  <section class="ui-stats cfg-stats" aria-label="Estado de la configuración">
    <div class="ui-stat">
      <div>
        <p class="ui-stat-label">Correo</p>
        <p class="ui-stat-value"><?= !$correoActivo ? 'Apagado' : ($smtpListo ? 'SMTP' : ($usaSmtp ? 'Incompleto' : 'Sin SMTP')) ?></p>
        <p class="ui-stat-hint"><?= $correoActivo ? ($usaSmtp ? $h($smtpHost ?: 'falta servidor') : 'Activa SMTP para enviar') : 'No se envían PIN por correo' ?></p>
      </div>
      <span class="ui-stat-icon <?= $correoActivo && $smtpListo ? 'ui-tone-success' : 'ui-tone-warning' ?>"><i class="bi bi-envelope"></i></span>
    </div>
    <div class="ui-stat">
      <div>
        <p class="ui-stat-label">Último envío</p>
        <p class="ui-stat-value"><?= !$ultimo ? 'Sin envíos' : ($ultimoOk ? 'Enviado' : 'Falló') ?></p>
        <p class="ui-stat-hint"><?= $ultimo ? $h(($tiposEnvio[$ultimo['tipo']] ?? $ultimo['tipo']) . ' · ' . date('d/m H:i', strtotime($ultimo['fecha_envio']))) : 'Haz una prueba' ?></p>
      </div>
      <span class="ui-stat-icon <?= !$ultimo ? 'ui-tone-accent' : ($ultimoOk ? 'ui-tone-success' : 'ui-tone-danger') ?>"><i class="bi bi-send"></i></span>
    </div>
    <div class="ui-stat">
      <div>
        <p class="ui-stat-label">Impresión automática</p>
        <p class="ui-stat-value"><?= $impAuto ? 'Activa' : 'Apagada' ?></p>
        <p class="ui-stat-hint"><?= $impAuto ? $h($impNombre ?: 'Sin impresora elegida') : 'Los tickets se imprimen a mano' ?></p>
      </div>
      <span class="ui-stat-icon <?= $impAuto ? 'ui-tone-success' : 'ui-tone-accent' ?>"><i class="bi bi-printer"></i></span>
    </div>
    <div class="ui-stat">
      <div>
        <p class="ui-stat-label">Seguridad de acceso</p>
        <p class="ui-stat-value"><?= $h($horasSesion) ?></p>
        <p class="ui-stat-hint">sin uso cierra sesión · <?= (int)MAX_LOGIN_ATTEMPTS ?> intentos</p>
      </div>
      <span class="ui-stat-icon ui-tone-accent"><i class="bi bi-shield-lock"></i></span>
    </div>
  </section>

  <!-- Pestañas -->
  <nav class="cfg-tabs" role="tablist" aria-label="Secciones de configuración">
    <button type="button" role="tab" class="cfg-tab" id="tab-correo" data-tab="correo" aria-controls="panel-correo"><i class="bi bi-envelope"></i><span>Correo</span></button>
    <button type="button" role="tab" class="cfg-tab" id="tab-empresa" data-tab="empresa" aria-controls="panel-empresa"><i class="bi bi-shop"></i><span>Negocio</span></button>
    <button type="button" role="tab" class="cfg-tab" id="tab-impresion" data-tab="impresion" aria-controls="panel-impresion"><i class="bi bi-printer"></i><span>Impresión</span></button>
    <button type="button" role="tab" class="cfg-tab" id="tab-sistema" data-tab="sistema" aria-controls="panel-sistema"><i class="bi bi-cpu"></i><span>Sistema</span></button>
  </nav>

  <!-- ═══════════════ CORREO ═══════════════ -->
  <section class="cfg-panel" id="panel-correo" role="tabpanel" aria-labelledby="tab-correo" hidden>
    <form id="form-email" class="cfg-form" data-cfg-form novalidate autocomplete="off">
      <input type="hidden" name="accion" value="actualizar_email">
      <div class="cfg-layout">
        <div class="cfg-col">
          <div class="ui-card">
            <div class="ui-card-header">
              <h2><i class="bi bi-shield-lock"></i>PIN de cancelación</h2>
              <small>Quién recibe los códigos para autorizar cancelaciones</small>
            </div>
            <div class="ui-card-body cfg-stack">
              <label class="cfg-toggle">
                <span class="cfg-toggle-text">
                  <strong>Enviar PIN por correo</strong>
                  <small>Si lo apagas, el PIN solo se ve en Autorizaciones.</small>
                </span>
                <input type="checkbox" name="email_habilitado" class="cfg-switch" <?= $correoActivo ? 'checked' : '' ?>>
              </label>
              <div class="cfg-grid">
                <div class="cfg-field">
                  <label for="f-admin1">Administrador principal <em>*</em></label>
                  <input id="f-admin1" type="email" name="admin_email_1" class="cfg-input" value="<?= $h($v('admin_email_1')) ?>" placeholder="admin@turestaurante.com" required>
                </div>
                <div class="cfg-field">
                  <label for="f-admin2">Administrador secundario</label>
                  <input id="f-admin2" type="email" name="admin_email_2" class="cfg-input" value="<?= $h($v('admin_email_2')) ?>" placeholder="Opcional">
                </div>
                <div class="cfg-field">
                  <label for="f-pinexp">Vigencia del PIN</label>
                  <div class="cfg-input-suffix">
                    <input id="f-pinexp" type="number" name="pin_expiracion" class="cfg-input" min="1" max="60" step="1" value="<?= $pinMin ?>">
                    <span>min</span>
                  </div>
                  <small class="cfg-hint">Entre 1 y 60 minutos.</small>
                </div>
              </div>
            </div>
          </div>

          <div class="ui-card">
            <div class="ui-card-header">
              <h2><i class="bi bi-person-badge"></i>Remitente</h2>
              <small>Cómo aparece el correo en la bandeja</small>
            </div>
            <div class="ui-card-body">
              <div class="cfg-grid">
                <div class="cfg-field">
                  <label for="f-fromname">Nombre <em>*</em></label>
                  <input id="f-fromname" type="text" name="email_from_name" class="cfg-input" value="<?= $h($v('email_from_name', APP_NAME)) ?>" placeholder="Kalli Jaguar" required>
                </div>
                <div class="cfg-field">
                  <label for="f-from">Correo remitente <em>*</em></label>
                  <input id="f-from" type="email" name="email_from" class="cfg-input" value="<?= $h($v('email_from')) ?>" placeholder="avisos@turestaurante.com" required>
                  <small class="cfg-hint" id="from-hint">Con SMTP debe ser el mismo correo del usuario SMTP.</small>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="cfg-col">
          <div class="ui-card">
            <div class="ui-card-header">
              <h2><i class="bi bi-hdd-network"></i>Servidor de correo (SMTP)</h2>
              <span class="ui-badge <?= $smtpListo ? 'ui-badge--success' : 'ui-badge--warning' ?>"><?= $smtpListo ? 'Configurado' : ($usaSmtp ? 'Faltan datos' : 'Apagado') ?></span>
            </div>
            <div class="ui-card-body cfg-stack">
              <label class="cfg-toggle">
                <span class="cfg-toggle-text">
                  <strong>Usar SMTP</strong>
                  <small>Necesario para que los correos salgan de verdad.</small>
                </span>
                <input type="checkbox" name="use_smtp" id="use_smtp_toggle" class="cfg-switch" <?= $usaSmtp ? 'checked' : '' ?>>
              </label>

              <div id="smtp_config" class="cfg-stack" <?= $usaSmtp ? '' : 'hidden' ?>>
                <div class="cfg-presets" role="group" aria-label="Proveedores comunes">
                  <span>Proveedor:</span>
                  <button type="button" class="cfg-chip" data-smtp="smtp.titan.email" data-port="465">Titan</button>
                  <button type="button" class="cfg-chip" data-smtp="smtp.gmail.com" data-port="587">Gmail</button>
                  <button type="button" class="cfg-chip" data-smtp="smtp.office365.com" data-port="587">Outlook</button>
                  <button type="button" class="cfg-chip" data-smtp="smtp.zoho.com" data-port="465">Zoho</button>
                </div>
                <div class="cfg-grid cfg-grid--host">
                  <div class="cfg-field">
                    <label for="f-host">Servidor</label>
                    <input id="f-host" type="text" name="smtp_host" class="cfg-input" value="<?= $h($smtpHost) ?>" placeholder="smtp.tudominio.com" spellcheck="false" autocapitalize="none">
                  </div>
                  <div class="cfg-field">
                    <label for="f-port">Puerto</label>
                    <select id="f-port" name="smtp_port" class="cfg-input">
                      <?php foreach ([465 => '465 · SSL', 587 => '587 · TLS', 25 => '25', 2525 => '2525'] as $p => $txt): ?>
                        <option value="<?= $p ?>" <?= (int)$v('smtp_port', '465') === $p ? 'selected' : '' ?>><?= $txt ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>
                <div class="cfg-field">
                  <label for="f-user">Usuario (correo completo)</label>
                  <input id="f-user" type="email" name="smtp_username" class="cfg-input" value="<?= $h($v('smtp_username')) ?>" placeholder="avisos@turestaurante.com" autocomplete="off" spellcheck="false">
                </div>
                <div class="cfg-field">
                  <label for="f-pass">Contraseña</label>
                  <div class="cfg-pass">
                    <input id="f-pass" type="password" name="smtp_password" class="cfg-input" value="" autocomplete="new-password"
                           placeholder="<?= $v('smtp_password') !== '' ? '•••••••• guardada · escribe para cambiarla' : 'Contraseña del buzón' ?>">
                    <button type="button" class="cfg-eye" data-eye="f-pass" aria-label="Mostrar contraseña"><i class="bi bi-eye"></i></button>
                  </div>
                  <small class="cfg-hint" id="pass-hint">Déjala vacía para conservar la guardada. Gmail exige una «contraseña de aplicación».</small>
                </div>
              </div>
            </div>
          </div>

          <div class="ui-card">
            <div class="ui-card-header">
              <h2><i class="bi bi-clock-history"></i>Envíos recientes</h2>
              <small>Últimos <?= count($envios) ?: '' ?> correos</small>
            </div>
            <?php if (!$envios): ?>
              <div class="ui-empty cfg-empty"><i class="bi bi-inbox"></i>Todavía no hay envíos registrados.</div>
            <?php else: ?>
              <ul class="cfg-log">
                <?php foreach ($envios as $e):
                    $ok = $e['estado'] === 'EXITOSO';
                    $detalle = $ok ? $e['destino'] : preg_replace('/^ERROR:\s*/', '', $e['estado']); ?>
                  <li class="<?= $ok ? 'is-ok' : 'is-err' ?>">
                    <i class="bi <?= $ok ? 'bi-check-circle-fill' : 'bi-x-circle-fill' ?>" aria-hidden="true"></i>
                    <div>
                      <strong><?= $h($tiposEnvio[$e['tipo']] ?? $e['tipo']) ?></strong>
                      <span title="<?= $h($detalle) ?>"><?= $h(mb_strimwidth((string)$detalle, 0, 90, '…')) ?></span>
                    </div>
                    <time><?= $h(date('d/m H:i', strtotime($e['fecha_envio']))) ?></time>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="cfg-savebar">
        <span class="cfg-dirty" data-dirty hidden><i class="bi bi-circle-fill"></i>Cambios sin guardar</span>
        <div class="cfg-savebar-actions">
          <button type="button" class="ui-btn" id="btn-probar-email"><i class="bi bi-send-check"></i>Probar correo</button>
          <button type="submit" class="ui-btn ui-btn--primary"><i class="bi bi-check2"></i>Guardar correo</button>
        </div>
      </div>
    </form>
  </section>

  <!-- ═══════════════ NEGOCIO ═══════════════ -->
  <section class="cfg-panel" id="panel-empresa" role="tabpanel" aria-labelledby="tab-empresa" hidden>
    <form id="form-empresa" class="cfg-form" data-cfg-form novalidate>
      <input type="hidden" name="accion" value="actualizar_empresa">
      <div class="cfg-layout">
        <div class="cfg-col">
          <div class="ui-card">
            <div class="ui-card-header">
              <h2><i class="bi bi-shop"></i>Datos del negocio</h2>
              <small>Aparecen en tickets impresos y por correo</small>
            </div>
            <div class="ui-card-body">
              <div class="cfg-grid">
                <div class="cfg-field cfg-span-2">
                  <label for="f-emp-nombre">Nombre comercial <em>*</em></label>
                  <input id="f-emp-nombre" type="text" name="empresa_nombre" class="cfg-input" data-preview="nombre" value="<?= $h($v('empresa_nombre', 'Restaurante POS')) ?>" required maxlength="120">
                </div>
                <div class="cfg-field">
                  <label for="f-emp-tel">Teléfono</label>
                  <input id="f-emp-tel" type="tel" name="empresa_telefono" class="cfg-input" data-preview="telefono" value="<?= $h($v('empresa_telefono')) ?>" placeholder="55 1234 5678" maxlength="40">
                </div>
                <div class="cfg-field">
                  <label for="f-emp-rfc">RFC</label>
                  <input id="f-emp-rfc" type="text" name="empresa_rfc" class="cfg-input" data-preview="rfc" value="<?= $h($v('empresa_rfc')) ?>" placeholder="Opcional" maxlength="20" autocapitalize="characters">
                </div>
                <div class="cfg-field cfg-span-2">
                  <label for="f-emp-mail">Correo del negocio</label>
                  <input id="f-emp-mail" type="email" name="empresa_email" class="cfg-input" value="<?= $h($v('empresa_email')) ?>" placeholder="contacto@turestaurante.com" maxlength="160">
                  <small class="cfg-hint">Recibe los PIN solo si no hay correos de administrador.</small>
                </div>
                <div class="cfg-field cfg-span-2">
                  <label for="f-emp-dir">Dirección</label>
                  <textarea id="f-emp-dir" name="empresa_direccion" class="cfg-input cfg-textarea" data-preview="direccion" rows="3" placeholder="Calle, número, colonia, ciudad" maxlength="300"><?= $h($v('empresa_direccion')) ?></textarea>
                </div>
              </div>
            </div>
          </div>
        </div>
        <div class="cfg-col">
          <div class="ui-card">
            <div class="ui-card-header">
              <h2><i class="bi bi-stars"></i>Logo del sistema</h2>
              <small>Menú lateral e inicio de sesión</small>
            </div>
            <div class="ui-card-body cfg-stack">
              <div class="cfg-logo-preview cfg-logo-preview--app" id="app_logo_preview">
                <?php if ($logoApp !== null): ?>
                  <img src="<?= $h(\POS\Branding\Logos::url($logoApp)) ?>" alt="Logo del sistema">
                <?php else: ?>
                  <span class="cfg-logo-empty"><i class="bi bi-image"></i>Sin logo propio</span>
                <?php endif; ?>
              </div>
              <small class="cfg-hint">PNG con fondo transparente, de al menos 256 px. Se muestra sobre fondo oscuro.</small>
              <div class="cfg-logo-actions">
                <button type="button" class="ui-btn ui-btn--primary" data-logo-upload="app"><i class="bi bi-upload"></i><?= $logoApp ? 'Cambiar logo' : 'Subir logo' ?></button>
                <?php if ($logoApp !== null): ?>
                  <button type="button" class="ui-btn" data-logo-remove="app"><i class="bi bi-trash"></i>Quitar</button>
                <?php endif; ?>
              </div>
            </div>
          </div>
          <div class="ui-card">
            <div class="ui-card-header">
              <h2><i class="bi bi-receipt"></i>Vista previa del ticket</h2>
              <small>Encabezado</small>
            </div>
            <div class="ui-card-body">
              <div class="cfg-ticket" aria-live="polite">
                <?php if ($logoOn && $logoImgOk): ?>
                  <img src="<?= $h(\POS\Branding\Logos::url($logoImg)) ?>" alt="" class="cfg-ticket-logo">
                <?php endif; ?>
                <strong data-out="nombre"><?= $h($v('empresa_nombre', 'Restaurante POS')) ?></strong>
                <span data-out="direccion"><?= $h($v('empresa_direccion')) ?></span>
                <span data-out="telefono"><?= $v('empresa_telefono') !== '' ? 'Tel. ' . $h($v('empresa_telefono')) : '' ?></span>
                <span data-out="rfc"><?= $v('empresa_rfc') !== '' ? 'RFC ' . $h($v('empresa_rfc')) : '' ?></span>
                <hr>
                <div class="cfg-ticket-row"><span>1 × Producto</span><span>$0.00</span></div>
                <div class="cfg-ticket-row cfg-ticket-total"><span>TOTAL</span><span>$0.00</span></div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="cfg-savebar">
        <span class="cfg-dirty" data-dirty hidden><i class="bi bi-circle-fill"></i>Cambios sin guardar</span>
        <div class="cfg-savebar-actions">
          <button type="submit" class="ui-btn ui-btn--primary"><i class="bi bi-check2"></i>Guardar datos</button>
        </div>
      </div>
    </form>
  </section>

  <!-- ═══════════════ IMPRESIÓN ═══════════════ -->
  <section class="cfg-panel" id="panel-impresion" role="tabpanel" aria-labelledby="tab-impresion" hidden>
    <form id="form-impresoras" class="cfg-form" data-cfg-form novalidate>
      <input type="hidden" name="accion" value="actualizar_impresoras">
      <div class="cfg-layout">
        <div class="cfg-col">
          <div class="ui-card">
            <div class="ui-card-header">
              <h2><i class="bi bi-printer"></i>Impresora térmica</h2>
              <span class="ui-badge <?= $impAuto ? 'ui-badge--success' : 'ui-badge--neutral' ?>"><?= $impAuto ? 'Automática' : 'Manual' ?></span>
            </div>
            <div class="ui-card-body cfg-stack">
              <label class="cfg-toggle">
                <span class="cfg-toggle-text">
                  <strong>Impresión automática</strong>
                  <small>Envía los tickets a la impresora sin preguntar.</small>
                </span>
                <input type="checkbox" name="impresion_automatica" id="impresion_automatica" class="cfg-switch" <?= $impAuto ? 'checked' : '' ?>>
              </label>
              <div id="config_impresora" class="cfg-stack" <?= $impAuto ? '' : 'hidden' ?>>
                <div class="cfg-grid">
                  <div class="cfg-field">
                    <label for="metodo_impresion">Conexión</label>
                    <select name="metodo_impresion" id="metodo_impresion" class="cfg-input">
                      <option value="local" <?= $metodo === 'local' ? 'selected' : '' ?>>Local (USB / red)</option>
                      <option value="compartida" <?= $metodo === 'compartida' ? 'selected' : '' ?>>Compartida</option>
                      <option value="cups" <?= $metodo === 'cups' ? 'selected' : '' ?>>CUPS</option>
                    </select>
                  </div>
                  <div class="cfg-field">
                    <label for="f-imp-nombre">Nombre en el sistema</label>
                    <div class="cfg-input-btn">
                      <input id="f-imp-nombre" type="text" name="nombre_impresora" class="cfg-input" value="<?= $h($impNombre) ?>" placeholder="ThermalPrinter80mm">
                      <button type="button" class="ui-btn" id="btn-detectar" title="Detectar impresoras"><i class="bi bi-search"></i><span>Detectar</span></button>
                    </div>
                  </div>
                  <div class="cfg-field">
                    <label for="f-imp-ip">IP (si es de red)</label>
                    <input id="f-imp-ip" type="text" name="ip_impresora" class="cfg-input" value="<?= $h($v('ip_impresora')) ?>" placeholder="192.168.1.100" inputmode="decimal">
                  </div>
                  <div class="cfg-field">
                    <label for="f-imp-port">Puerto</label>
                    <input id="f-imp-port" type="number" name="puerto_impresora" class="cfg-input" value="<?= $h($v('puerto_impresora', '9100')) ?>" placeholder="9100">
                  </div>
                </div>
                <div id="resultado_deteccion" class="cfg-detect" hidden>
                  <p class="cfg-detect-title" id="detect-title"></p>
                  <div id="lista_impresoras" class="cfg-detect-list"></div>
                </div>
              </div>
            </div>
          </div>

          <div class="ui-card">
            <div class="ui-card-header">
              <h2><i class="bi bi-file-earmark-text"></i>Formato del ticket</h2>
            </div>
            <div class="ui-card-body">
              <div class="cfg-grid cfg-grid--3">
                <div class="cfg-field">
                  <label for="f-ancho">Ancho de papel</label>
                  <select id="f-ancho" name="ancho_papel" class="cfg-input">
                    <?php foreach (['58' => '58 mm', '80' => '80 mm'] as $k => $txt): ?>
                      <option value="<?= $k ?>" <?= $v('ancho_papel', '80') === (string)$k ? 'selected' : '' ?>><?= $txt ?></option>
                    <?php endforeach; ?>
                    <?php if (!in_array($v('ancho_papel', '80'), ['58', '80'], true)): ?>
                      <option value="<?= $h($v('ancho_papel')) ?>" selected><?= $h($v('ancho_papel')) ?> mm</option>
                    <?php endif; ?>
                  </select>
                </div>
                <div class="cfg-field">
                  <label for="f-copias">Copias</label>
                  <input id="f-copias" type="number" name="copias_ticket" class="cfg-input" min="1" max="5" value="<?= $h($v('copias_ticket', '1')) ?>">
                </div>
                <div class="cfg-field">
                  <label for="f-corte">Corte de papel</label>
                  <select id="f-corte" name="corte_automatico" class="cfg-input">
                    <option value="1" <?= $v('corte_automatico', '1') === '1' ? 'selected' : '' ?>>Automático</option>
                    <option value="0" <?= $v('corte_automatico', '1') === '0' ? 'selected' : '' ?>>Manual</option>
                  </select>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="cfg-col">
          <div class="ui-card">
            <div class="ui-card-header">
              <h2><i class="bi bi-image"></i>Logo del ticket</h2>
            </div>
            <div class="ui-card-body cfg-stack">
              <label class="cfg-toggle">
                <span class="cfg-toggle-text">
                  <strong>Mostrar logo</strong>
                  <small>Se imprime arriba del ticket.</small>
                </span>
                <input type="checkbox" name="logo_activado" id="logo_activado" class="cfg-switch" <?= $logoOn ? 'checked' : '' ?>>
              </label>
              <div id="config_logo" class="cfg-stack" <?= $logoOn ? '' : 'hidden' ?>>
                <div class="cfg-grid">
                  <div class="cfg-field">
                    <label for="logo_imagen">Imagen</label>
                    <select name="logo_imagen" id="logo_imagen" class="cfg-input">
                      <option value="">Seleccionar…</option>
                      <?php foreach ($logos as $a): ?>
                        <option value="<?= $h($a) ?>" <?= $a === $logoImg ? 'selected' : '' ?>><?= $h(preg_match('#/logo-ticket-#', $a) ? 'Logo subido (' . basename($a) . ')' : basename($a)) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="cfg-field">
                    <label for="f-logo-tam">Tamaño</label>
                    <select id="f-logo-tam" name="logo_tamaño" class="cfg-input">
                      <option value="pequeño" <?= $logoTam === 'pequeño' ? 'selected' : '' ?>>Pequeño</option>
                      <option value="mediano" <?= $logoTam === 'mediano' ? 'selected' : '' ?>>Mediano</option>
                      <option value="grande" <?= $logoTam === 'grande' ? 'selected' : '' ?>>Grande</option>
                    </select>
                  </div>
                </div>
                <div id="logo_preview" class="cfg-logo-preview" data-size="<?= $h($logoTam) ?>">
                  <?php if ($logoImgOk): ?>
                    <img src="<?= $h(\POS\Branding\Logos::url($logoImg)) ?>" alt="Vista previa del logo" id="img_preview">
                  <?php else: ?>
                    <span class="cfg-logo-empty"><i class="bi bi-image"></i>Elige una imagen</span>
                  <?php endif; ?>
                </div>
                <div class="cfg-logo-actions">
                  <button type="button" class="ui-btn ui-btn--primary" data-logo-upload="ticket"><i class="bi bi-upload"></i>Subir logo del ticket</button>
                  <button type="button" class="ui-btn" id="btn-probar-logo"><i class="bi bi-printer"></i>Imprimir prueba con logo</button>
                </div>
                <small class="cfg-hint">Para impresora térmica funciona mejor un logo en blanco y negro, horizontal.</small>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="cfg-savebar">
        <span class="cfg-dirty" data-dirty hidden><i class="bi bi-circle-fill"></i>Cambios sin guardar</span>
        <div class="cfg-savebar-actions">
          <button type="button" class="ui-btn" id="btn-probar-impresion"><i class="bi bi-printer"></i>Probar impresión</button>
          <button type="submit" class="ui-btn ui-btn--primary"><i class="bi bi-check2"></i>Guardar impresión</button>
        </div>
      </div>
    </form>
  </section>

  <!-- ═══════════════ SISTEMA ═══════════════ -->
  <section class="cfg-panel" id="panel-sistema" role="tabpanel" aria-labelledby="tab-sistema" hidden>
    <div class="cfg-layout">
      <div class="cfg-col">
        <div class="ui-card">
          <div class="ui-card-header"><h2><i class="bi bi-info-circle"></i>Información</h2></div>
          <div class="ui-card-body">
            <dl class="ui-kv">
              <div><dt>Sistema</dt><dd><?= $h(APP_NAME) ?> v<?= $h(APP_VERSION) ?></dd></div>
              <div><dt>Negocio</dt><dd><?= $h($v('empresa_nombre', '—')) ?></dd></div>
              <div><dt>Zona horaria</dt><dd><?= $h(date_default_timezone_get()) ?> · <?= date('H:i') ?></dd></div>
              <div><dt>PHP</dt><dd><?= $h(PHP_VERSION) ?></dd></div>
              <div><dt>Base de datos</dt><dd>MySQL <?= $h(preg_replace('/-.*$/', '', $mysqlVersion)) ?></dd></div>
              <div><dt>Entorno</dt><dd><?= $h(APP_ENV) ?><?= APP_DEBUG ? ' · depuración' : '' ?></dd></div>
            </dl>
          </div>
        </div>
        <div class="ui-card">
          <div class="ui-card-header"><h2><i class="bi bi-shield-check"></i>Seguridad de acceso</h2><small>Se cambian en el archivo .env</small></div>
          <div class="ui-card-body">
            <dl class="ui-kv">
              <div><dt>Cierre por inactividad</dt><dd><?= $h($horasSesion) ?></dd></div>
              <div><dt>Intentos antes de bloquear</dt><dd><?= (int)MAX_LOGIN_ATTEMPTS ?></dd></div>
              <div><dt>Duración del bloqueo</dt><dd><?= (int)round(LOGIN_LOCKOUT_TIME / 60) ?> min</dd></div>
              <div><dt>Conexión</dt><dd><?= app_is_https() ? '<span class="ui-badge ui-badge--success">HTTPS</span>' : '<span class="ui-badge ui-badge--warning">HTTP sin cifrar</span>' ?></dd></div>
            </dl>
          </div>
        </div>
      </div>
      <div class="cfg-col">
        <div class="ui-card">
          <div class="ui-card-header"><h2><i class="bi bi-person-check"></i>Inicios de sesión recientes</h2><small>Últimos <?= count($accesos) ?></small></div>
          <?php if (!$accesos): ?>
            <div class="ui-empty cfg-empty"><i class="bi bi-person-x"></i>Sin registros.</div>
          <?php else: ?>
            <ul class="cfg-sessions">
              <?php foreach ($accesos as $s):
                  $vigente = !(int)$s['revocado'] && strtotime($s['expires_at']) > time();
                  $estado = (int)$s['revocado'] ? ['Cerró sesión', 'neutral'] : ($vigente ? ['Vigente', 'success'] : ['Expiró', 'neutral']);
                  $nombre = $s['nombre_completo'] ?: ($s['username'] ?: 'Usuario eliminado');
                  $ini = mb_strtoupper(mb_substr(preg_replace('/[^\p{L}]/u', '', $nombre), 0, 1)) ?: '?'; ?>
                <li>
                  <span class="cfg-avatar" aria-hidden="true"><?= $h($ini) ?></span>
                  <div class="cfg-session-main">
                    <strong><?= $h($nombre) ?></strong>
                    <span><?= $h(ucfirst((string)$s['rol'])) ?> · <?= $h($dispositivo((string)$s['user_agent'])) ?> · <?= $h($s['ip_address']) ?></span>
                  </div>
                  <div class="cfg-session-side">
                    <span class="ui-badge ui-badge--<?= $estado[1] ?>"><?= $estado[0] ?></span>
                    <time><?= $h(date('d/m H:i', strtotime($s['creado_en']))) ?></time>
                  </div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>
</div>

<script>
(function () {
  'use strict';
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));
  const esc = t => String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const toast = (icon, title) => Swal.fire({ toast: true, position: 'top-end', icon, title, timer: 2200, showConfirmButton: false, timerProgressBar: true });
  const ACCENT = 'rgb(var(--accent-500))';

  // ── Pestañas (se recuerdan en la URL: #correo, #empresa…) ──
  const tabs = $$('.cfg-tab');
  function abrir(id, foco) {
    if (!$('#panel-' + id)) id = 'correo';
    tabs.forEach(t => {
      const act = t.dataset.tab === id;
      t.classList.toggle('is-active', act);
      t.setAttribute('aria-selected', act ? 'true' : 'false');
      t.tabIndex = act ? 0 : -1;
      $('#panel-' + t.dataset.tab).hidden = !act;
    });
    if (foco) $('#tab-' + id).focus();
    history.replaceState(null, '', '#' + id);
  }
  tabs.forEach((t, i) => {
    t.addEventListener('click', () => abrir(t.dataset.tab));
    t.addEventListener('keydown', e => {
      if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
      const n = tabs[(i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
      abrir(n.dataset.tab, true);
    });
  });
  abrir((location.hash || '#correo').slice(1));
  window.addEventListener('hashchange', () => abrir((location.hash || '#correo').slice(1)));

  // ── Mostrar u ocultar secciones según un interruptor ──
  [['use_smtp_toggle', 'smtp_config'], ['impresion_automatica', 'config_impresora'], ['logo_activado', 'config_logo']].forEach(([sw, box]) => {
    $('#' + sw).addEventListener('change', e => { $('#' + box).hidden = !e.target.checked; });
  });

  // ── Cambios sin guardar ──
  const forms = $$('[data-cfg-form]');
  const snap = f => new URLSearchParams(new FormData(f)).toString();
  forms.forEach(f => {
    f.dataset.inicial = snap(f);
    const marcar = () => { const d = snap(f) !== f.dataset.inicial; f.classList.toggle('is-dirty', d); $('[data-dirty]', f).hidden = !d; };
    f.addEventListener('input', marcar);
    f.addEventListener('change', marcar);
  });
  window.addEventListener('beforeunload', e => {
    if (forms.some(f => f.classList.contains('is-dirty'))) { e.preventDefault(); e.returnValue = ''; }
  });

  // ── Guardar (los tres formularios usan el mismo controlador) ──
  forms.forEach(f => f.addEventListener('submit', async e => {
    e.preventDefault();
    const invalido = $$('[required]', f).find(i => !i.value.trim() || !i.checkValidity());
    if (invalido) {
      const panel = invalido.closest('.cfg-panel');
      if (panel && panel.hidden) abrir(panel.id.replace('panel-', ''));
      invalido.focus();
      invalido.reportValidity();
      return;
    }
    const btn = $('button[type="submit"]', f);
    const txt = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="cfg-spin"></span>Guardando…';
    try {
      const r = await fetch('controllers/actualizar_configuracion.php', { method: 'POST', body: new FormData(f), headers: { 'Accept': 'application/json' } });
      const data = await r.json();
      if (data.success) {
        f.classList.remove('is-dirty');
        f.dataset.inicial = snap(f);
        toast('success', data.message || 'Guardado');
        setTimeout(() => location.reload(), 900);
      } else {
        Swal.fire({ icon: 'error', title: 'No se guardó', text: data.message || 'Revisa los datos', confirmButtonColor: ACCENT });
      }
    } catch (err) {
      Swal.fire({ icon: 'error', title: 'Sin conexión', text: 'No se pudo comunicar con el servidor.', confirmButtonColor: ACCENT });
    } finally {
      btn.disabled = false;
      btn.innerHTML = txt;
    }
  }));

  // ── Ver contraseña ──
  $$('[data-eye]').forEach(b => b.addEventListener('click', () => {
    const i = $('#' + b.dataset.eye);
    const ver = i.type === 'password';
    i.type = ver ? 'text' : 'password';
    b.setAttribute('aria-label', ver ? 'Ocultar contraseña' : 'Mostrar contraseña');
    $('i', b).className = ver ? 'bi bi-eye-slash' : 'bi bi-eye';
  }));

  // ── Proveedores SMTP: rellenan servidor y puerto ──
  const host = $('#f-host'), port = $('#f-port'), user = $('#f-user'), from = $('#f-from');
  function marcarProveedor() {
    $$('.cfg-chip').forEach(c => c.classList.toggle('is-active', c.dataset.smtp === host.value.trim().toLowerCase()));
    const gmail = host.value.includes('gmail');
    $('#pass-hint').textContent = gmail
      ? 'Gmail: usa una «contraseña de aplicación» de 16 letras, no tu contraseña normal.'
      : (host.value.includes('titan') ? 'Titan: la misma contraseña con la que entras a Titan Webmail.' : 'Déjala vacía para conservar la guardada.');
  }
  $$('.cfg-chip').forEach(c => c.addEventListener('click', () => {
    host.value = c.dataset.smtp;
    port.value = c.dataset.port;
    host.dispatchEvent(new Event('input', { bubbles: true }));
    marcarProveedor();
  }));
  host.addEventListener('input', marcarProveedor);
  marcarProveedor();

  // Aviso si el remitente no coincide con el usuario SMTP
  function revisarRemitente() {
    const distinto = $('#use_smtp_toggle').checked && user.value.trim() && from.value.trim() && user.value.trim().toLowerCase() !== from.value.trim().toLowerCase();
    $('#from-hint').classList.toggle('is-warn', !!distinto);
    $('#from-hint').textContent = distinto
      ? 'No coincide con el usuario SMTP: el servidor puede rechazar el envío.'
      : 'Con SMTP debe ser el mismo correo del usuario SMTP.';
  }
  [user, from, $('#use_smtp_toggle')].forEach(el => el.addEventListener('input', revisarRemitente));
  $('#use_smtp_toggle').addEventListener('change', revisarRemitente);
  revisarRemitente();

  // ── Probar correo con lo escrito en el formulario ──
  $('#btn-probar-email').addEventListener('click', async () => {
    const f = $('#form-email');
    const val = n => (f.querySelector(`[name="${n}"]`)?.value || '').trim();
    const pedir = await Swal.fire({
      title: 'Enviar correo de prueba',
      html: '<p style="font-size:.9rem;margin:0 0 6px">Se usan los datos escritos en el formulario, aunque no estén guardados.</p>',
      input: 'email', inputLabel: 'Enviar a', inputValue: val('admin_email_1'), inputPlaceholder: 'correo@ejemplo.com',
      showCancelButton: true, confirmButtonText: 'Enviar prueba', cancelButtonText: 'Cancelar', confirmButtonColor: ACCENT,
      inputValidator: v => (!v ? 'Escribe un correo' : null)
    });
    if (!pedir.isConfirmed) return;
    Swal.fire({ title: 'Probando…', text: 'Conectando con el servidor de correo', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
    const config = {
      use_smtp: $('#use_smtp_toggle').checked, smtp_host: val('smtp_host'), smtp_port: val('smtp_port'),
      smtp_username: val('smtp_username'), smtp_password: f.querySelector('[name="smtp_password"]').value,
      email_from: val('email_from'), email_from_name: val('email_from_name')
    };
    try {
      const r = await fetch('controllers/probar_email.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ email: pedir.value, config }) });
      const data = await r.json();
      if (data.success && data.warning) {
        Swal.fire({ icon: 'warning', title: 'No se puede confirmar el envío', text: data.message, confirmButtonColor: ACCENT });
      } else if (data.success) {
        Swal.fire({ icon: 'success', title: 'Correo enviado', html: `${esc(data.message)}<br><small>Destino: ${esc(pedir.value)}</small>`, confirmButtonColor: ACCENT });
      } else {
        const titulo = data.paso === 'conexion' ? 'No se pudo iniciar sesión en el servidor de correo' : 'No se pudo enviar el correo';
        const det = data.detalle ? `<details style="margin-top:10px;text-align:left;font-size:.78rem;opacity:.8"><summary>Detalle técnico</summary><code style="white-space:pre-wrap;word-break:break-word">${esc(data.detalle)}</code></details>` : '';
        Swal.fire({ icon: 'error', title: titulo, html: `<p style="font-size:.92rem">${esc(data.message || 'Error desconocido')}</p>${det}`, confirmButtonColor: ACCENT });
      }
    } catch (err) {
      Swal.fire({ icon: 'error', title: 'Error', text: 'Error de conexión con el sistema', confirmButtonColor: ACCENT });
    }
  });

  // ── Vista previa del ticket (negocio) ──
  $$('[data-preview]').forEach(i => i.addEventListener('input', () => {
    const k = i.dataset.preview, val = i.value.trim();
    const pref = { telefono: 'Tel. ', rfc: 'RFC ' }[k] || '';
    $(`[data-out="${k}"]`).textContent = val ? pref + val : (k === 'nombre' ? 'Nombre del negocio' : '');
  }));

  // ── Logo ──
  const logoSel = $('#logo_imagen'), logoBox = $('#logo_preview');
  logoSel.addEventListener('change', () => {
    logoBox.innerHTML = '';
    if (!logoSel.value) { logoBox.innerHTML = '<span class="cfg-logo-empty"><i class="bi bi-image"></i>Elige una imagen</span>'; return; }
    const img = new Image();
    img.alt = 'Vista previa del logo';
    img.id = 'img_preview';
    img.onerror = () => { logoBox.innerHTML = '<span class="cfg-logo-empty is-err"><i class="bi bi-exclamation-triangle"></i>No se pudo cargar la imagen</span>'; };
    img.src = 'assets/img/' + logoSel.value.split('/').map(encodeURIComponent).join('/');
    logoBox.appendChild(img);
  });
  $('#f-logo-tam').addEventListener('change', e => { logoBox.dataset.size = e.target.value; });

  // ── Subir / quitar logos (controllers/logo.php) ──
  const logoFile = document.createElement('input');
  logoFile.type = 'file';
  logoFile.accept = 'image/png,image/jpeg,image/webp,image/gif';
  logoFile.hidden = true;
  document.body.appendChild(logoFile);   // fuera de los formularios: no marca "cambios sin guardar"
  let logoTipo = null;
  async function enviarLogo(fd) {
    Swal.fire({ title: 'Guardando logo…', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
    try {
      const r = await fetch('controllers/logo.php', { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } });
      const data = await r.json();
      if (!data.success) throw new Error(data.message || 'No se pudo guardar el logo');
      await Swal.fire({ icon: 'success', title: data.message, timer: 1200, showConfirmButton: false });
      location.reload();
    } catch (err) {
      Swal.fire({ icon: 'error', title: 'Logo', text: err.message, confirmButtonColor: ACCENT });
    }
  }
  $$('[data-logo-upload]').forEach(b => b.addEventListener('click', () => { logoTipo = b.dataset.logoUpload; logoFile.value = ''; logoFile.click(); }));
  logoFile.addEventListener('change', () => {
    const f = logoFile.files[0];
    if (!f || !logoTipo) return;
    if (f.size > 4 * 1024 * 1024) { Swal.fire({ icon: 'warning', title: 'Imagen muy pesada', text: 'El máximo es 4 MB.', confirmButtonColor: ACCENT }); return; }
    const fd = new FormData();
    fd.append('accion', 'subir'); fd.append('tipo', logoTipo); fd.append('logo', f);
    enviarLogo(fd);
  });
  $$('[data-logo-remove]').forEach(b => b.addEventListener('click', async () => {
    const ok = await Swal.fire({ icon: 'question', title: '¿Quitar el logo?', showCancelButton: true, confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', confirmButtonColor: ACCENT });
    if (!ok.isConfirmed) return;
    const fd = new FormData();
    fd.append('accion', 'eliminar'); fd.append('tipo', b.dataset.logoRemove);
    enviarLogo(fd);
  }));

  $('#btn-probar-logo').addEventListener('click', async () => {
    if (!logoSel.value) { Swal.fire({ icon: 'warning', title: 'Sin imagen', text: 'Elige una imagen para probar.', confirmButtonColor: ACCENT }); return; }
    Swal.fire({ title: 'Generando ticket de prueba…', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
    try {
      const r = await fetch('controllers/imprimir_termica.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ tipo: 'prueba_logo', logo_imagen: logoSel.value, logo_tamaño: $('#f-logo-tam').value, logo_activado: true })
      });
      const data = await r.json();
      Swal.fire(data.success
        ? { icon: 'success', title: 'Ticket enviado', text: 'Revisa la impresora.', confirmButtonColor: ACCENT }
        : { icon: 'error', title: 'No se pudo imprimir', text: data.error || 'Error al generar el ticket de prueba', confirmButtonColor: ACCENT });
    } catch (err) {
      Swal.fire({ icon: 'error', title: 'Sin conexión', text: 'No se pudo conectar con el servidor.', confirmButtonColor: ACCENT });
    }
  });

  // ── Impresoras ──
  const impNombre = $('#f-imp-nombre');
  $('#btn-probar-impresion').addEventListener('click', () => {
    if (!impNombre.value.trim()) {
      if (!$('#impresion_automatica').checked) { $('#impresion_automatica').click(); }
      Swal.fire({ icon: 'warning', title: 'Falta la impresora', text: 'Escribe o detecta el nombre de la impresora primero.', confirmButtonColor: ACCENT })
        .then(() => impNombre.focus());
      return;
    }
    imprimirPruebaTermica(impNombre.value.trim());
  });

  $('#btn-detectar').addEventListener('click', async () => {
    const btn = $('#btn-detectar'), box = $('#resultado_deteccion'), list = $('#lista_impresoras');
    btn.disabled = true;
    btn.innerHTML = '<span class="cfg-spin"></span><span>Buscando…</span>';
    try {
      const r = await fetch('controllers/detectar_impresoras.php', { method: 'POST', headers: { 'Content-Type': 'application/json' } });
      const data = await r.json();
      list.innerHTML = '';
      box.hidden = false;
      const lista = (data.success && Array.isArray(data.impresoras)) ? data.impresoras : [];
      $('#detect-title').textContent = lista.length
        ? `${lista.length} impresora(s) en ${data.sistema_operativo || 'el sistema'} · elige una`
        : `No se encontraron impresoras en ${data.sistema_operativo || 'el sistema'}. Revisa que esté encendida e instalada, o escribe el nombre a mano.`;
      lista.forEach(p => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'cfg-detect-item' + (p.nombre === impNombre.value ? ' is-active' : '');
        b.innerHTML = `<i class="bi ${String(p.tipo || '').includes('Térmica') ? 'bi-printer-fill' : 'bi-printer'}"></i>
          <span><strong>${esc(p.nombre)}</strong><small>${esc(p.tipo || '')}${p.estado ? ' · ' + esc(p.estado) : ''}</small></span>
          <span class="ui-badge ui-badge--neutral">${esc(p.puerto || '')}</span>`;
        b.addEventListener('click', () => {
          impNombre.value = p.nombre;
          impNombre.dispatchEvent(new Event('input', { bubbles: true }));
          $$('.cfg-detect-item', list).forEach(x => x.classList.toggle('is-active', x === b));
        });
        list.appendChild(b);
      });
    } catch (err) {
      box.hidden = false;
      $('#detect-title').textContent = 'No se pudo detectar: el servidor no respondió.';
    } finally {
      btn.disabled = false;
      btn.innerHTML = '<i class="bi bi-search"></i><span>Detectar</span>';
    }
  });
})();
</script>

<!-- Sistema de impresión térmica (imprimirPruebaTermica) -->
<script src="js/impresion-termica.js"></script>
