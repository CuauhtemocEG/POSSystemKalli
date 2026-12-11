<?php
/**
 * Prueba de correo desde Configuración → Email.
 *
 * POST JSON { email, config?: {use_smtp, smtp_host, smtp_port, smtp_username, smtp_password, email_from, email_from_name} }
 * Usa los datos escritos en el formulario (sin guardarlos); los campos vacíos toman lo guardado.
 * Paso 1: inicia sesión en el servidor SMTP (sin enviar). Paso 2: envía el correo de prueba.
 */
require_once __DIR__ . '/../auth-check.php';
require_once __DIR__ . '/../includes/ConfiguracionSistema.php';
require_once __DIR__ . '/../includes/EmailSender.php';

header('Content-Type: application/json; charset=utf-8');

// Solo quien administra la configuración puede enviar correos de prueba
if (!hasPermission('configuracion', 'editar')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Sin permiso']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}

$input = json_decode((string) file_get_contents('php://input'), true) ?: [];
$email_destino = trim((string) ($input['email'] ?? ''));

if ($email_destino === '' || !filter_var($email_destino, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Escribe un correo de destino válido.']);
    exit;
}

try {
    $emailSender = new EmailSender(conexion());

    if (isset($input['config']) && is_array($input['config'])) {
        $c = $input['config'];
        $emailSender->usarConfiguracion([
            'use_smtp'        => !empty($c['use_smtp']),
            'smtp_host'       => (string) ($c['smtp_host'] ?? ''),
            'smtp_port'       => (int) ($c['smtp_port'] ?? 0),
            'smtp_username'   => (string) ($c['smtp_username'] ?? ''),
            'smtp_password'   => (string) ($c['smtp_password'] ?? ''),
            'email_from'      => (string) ($c['email_from'] ?? ''),
            'email_from_name' => (string) ($c['email_from_name'] ?? ''),
        ]);
    }

    $usaSmtp = !isset($input['config']) || !empty($input['config']['use_smtp']);
    if ($usaSmtp) {
        $chk = $emailSender->verificarSMTP();
        if (empty($chk['success'])) {
            echo json_encode([
                'success' => false,
                'paso'    => 'conexion',
                'message' => $chk['message'],
                'detalle' => $chk['detalle'] ?? null,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    echo json_encode($emailSender->enviarEmailPrueba($email_destino) + ['paso' => 'envio'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('probar_email: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error interno al probar el correo.']);
}
