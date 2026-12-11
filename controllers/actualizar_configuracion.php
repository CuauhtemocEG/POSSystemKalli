<?php
// Verificar si ya hay una sesión activa antes de iniciar una nueva
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once '../auth-check.php';
require_once '../includes/ConfiguracionSistema.php';
require_once '../conexion.php';

// Verificar que es administrador usando la función del sistema
if (!hasPermission('configuracion', 'editar')) {
    http_response_code(403);
    echo json_encode([
        'success' => false, 
        'message' => 'Acceso denegado. Solo los administradores pueden modificar la configuración del sistema.'
    ]);
    exit;
}

header('Content-Type: application/json');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Método no permitido');
    }

    // Obtener conexión a la base de datos
    $pdo = conexion();
    $config = new ConfiguracionSistema($pdo);
    $accion = $_POST['accion'] ?? '';

    switch ($accion) {
        case 'actualizar_email':
            // Validar emails requeridos
            $email1 = $_POST['admin_email_1'] ?? '';
            $email_from = $_POST['email_from'] ?? '';
            $email_from_name = $_POST['email_from_name'] ?? '';
            
            if (empty($email1)) {
                throw new Exception('El email del administrador principal es requerido');
            }
            
            if (empty($email_from)) {
                throw new Exception('El email remitente es requerido');
            }
            
            if (empty($email_from_name)) {
                throw new Exception('El nombre del remitente es requerido');
            }
            
            // Validar formato de emails
            if (!filter_var($email1, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('El email del administrador principal no tiene un formato válido');
            }
            
            if (!filter_var($email_from, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('El email remitente no tiene un formato válido');
            }
            
            $email2 = $_POST['admin_email_2'] ?? '';
            if (!empty($email2) && !filter_var($email2, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('El email del administrador secundario no tiene un formato válido');
            }
            
            // Actualizar configuración de email
            $config->establecer('email_habilitado', isset($_POST['email_habilitado']) ? '1' : '0', 'Email habilitado para códigos PIN');
            $config->establecer('admin_email_1', $email1, 'Email administrador principal');
            $config->establecer('admin_email_2', $email2, 'Email administrador secundario');
            $config->establecer('email_from', $email_from, 'Email remitente del sistema');
            $config->establecer('email_from_name', $email_from_name, 'Nombre remitente del sistema');
            
            // Configuración SMTP
            $useSmtp = isset($_POST['use_smtp']);
            $smtpHost = strtolower(trim((string)($_POST['smtp_host'] ?? '')));
            $smtpPort = (int)($_POST['smtp_port'] ?? 587);
            if ($useSmtp) {
                if ($smtpHost === '' || !preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $smtpHost)) {
                    throw new Exception('Escribe un servidor SMTP válido (por ejemplo smtp.gmail.com)');
                }
                if (!in_array($smtpPort, [25, 465, 587, 2525], true)) {
                    throw new Exception('Puerto SMTP no válido: usa 465 (SSL) o 587 (TLS)');
                }
                // Si hay internet y el servidor no existe, es un error de escritura
                $resolves = static fn(string $h): bool => gethostbyname($h) !== $h;
                if (!$resolves($smtpHost) && $resolves('smtp.gmail.com')) {
                    $sugerencias = ['gmail' => 'smtp.gmail.com', 'titan' => 'smtp.titan.email', 'outlook' => 'smtp.office365.com', 'hotmail' => 'smtp.office365.com', 'office365' => 'smtp.office365.com', 'yahoo' => 'smtp.mail.yahoo.com', 'zoho' => 'smtp.zoho.com'];
                    $sugerencia = '';
                    foreach ($sugerencias as $clave => $host) {
                        if (str_contains($smtpHost, $clave)) {
                            $sugerencia = " ¿Quisiste decir {$host}?";
                            break;
                        }
                    }
                    throw new Exception("El servidor SMTP «{$smtpHost}» no existe.{$sugerencia}");
                }
            }
            $config->establecer('use_smtp', $useSmtp ? '1' : '0', 'Usar SMTP personalizado');
            $config->establecer('smtp_host', $smtpHost !== '' ? $smtpHost : 'smtp.gmail.com', 'Servidor SMTP');
            $config->establecer('smtp_port', (string)$smtpPort, 'Puerto SMTP');
            $config->establecer('smtp_username', trim((string)($_POST['smtp_username'] ?? '')), 'Usuario SMTP');
            // La contraseña ya no se muestra en la página: vacía = conservar la guardada
            $smtpPassword = (string)($_POST['smtp_password'] ?? '');
            if ($smtpPassword !== '') {
                $config->establecer('smtp_password', $smtpPassword, 'Contraseña SMTP');
            }
            
            // Convertir minutos a segundos para almacenar
            // Entre 1 y 60 minutos (igual que el campo del formulario)
            $expiracion_minutos = max(1, min(60, intval($_POST['pin_expiracion'] ?? 10) ?: 10));
            $config->establecer('email_pin_expiracion', $expiracion_minutos * 60, 'Tiempo de expiración de códigos PIN en segundos');
            
            echo json_encode([
                'success' => true, 
                'message' => 'Configuración de email actualizada correctamente'
            ]);
            break;
            
        case 'actualizar_empresa':
            // Actualizar información de empresa
            // Solo se guardan los campos que llegan: antes un campo ausente en el formulario
            // (correo, RFC) se sobrescribía con vacío.
            if (trim((string)($_POST['empresa_nombre'] ?? '')) === '') {
                throw new Exception('El nombre del negocio es requerido');
            }
            $empresaEmail = trim((string)($_POST['empresa_email'] ?? ''));
            if ($empresaEmail !== '' && !filter_var($empresaEmail, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('El correo del negocio no tiene un formato válido');
            }
            $camposEmpresa = [
                'empresa_nombre'    => 'Nombre de la empresa',
                'empresa_direccion' => 'Dirección de la empresa',
                'empresa_telefono'  => 'Teléfono de la empresa',
                'empresa_email'     => 'Email de la empresa',
                'empresa_rfc'       => 'RFC de la empresa',
            ];
            foreach ($camposEmpresa as $clave => $desc) {
                if (array_key_exists($clave, $_POST)) {
                    $valor = trim((string)$_POST[$clave]);
                    $config->establecer($clave, $clave === 'empresa_rfc' ? mb_strtoupper($valor) : $valor, $desc);
                }
            }
            
            echo json_encode([
                'success' => true, 
                'message' => 'Información de la empresa actualizada correctamente'
            ]);
            break;
            
        case 'actualizar_impresoras':
            // Actualizar configuración de impresoras térmicas
            $config->establecer('impresion_automatica', isset($_POST['impresion_automatica']) ? '1' : '0', 'Impresión automática térmica habilitada');
            $config->establecer('metodo_impresion', $_POST['metodo_impresion'] ?? 'local', 'Método de impresión térmica');
            $config->establecer('nombre_impresora', $_POST['nombre_impresora'] ?? '', 'Nombre de la impresora térmica');
            $config->establecer('ip_impresora', $_POST['ip_impresora'] ?? '', 'IP de la impresora térmica');
            $config->establecer('puerto_impresora', $_POST['puerto_impresora'] ?? '9100', 'Puerto de la impresora térmica');
            $config->establecer('ancho_papel', $_POST['ancho_papel'] ?? '80', 'Ancho de papel térmico en mm');
            $config->establecer('copias_ticket', $_POST['copias_ticket'] ?? '1', 'Número de copias por ticket');
            $config->establecer('corte_automatico', $_POST['corte_automatico'] ?? '1', 'Corte automático de papel');
            
            // 🔥 NUEVA CONFIGURACIÓN DEL LOGO
            $config->establecer('logo_activado', isset($_POST['logo_activado']) ? '1' : '0', 'Logo activado en tickets');
            // Solo logos permitidos para este restaurante (nada de rutas "../" ni archivos de otro)
            $logoImagen = trim((string) ($_POST['logo_imagen'] ?? ''));
            if ($logoImagen !== '' && !\POS\Branding\Logos::isAllowed($logoImagen)) {
                throw new Exception('La imagen del logo no es válida.');
            }
            $config->establecer('logo_imagen', $logoImagen, 'Imagen del logo para tickets');
            $config->establecer('logo_tamaño', $_POST['logo_tamaño'] ?? 'grande', 'Tamaño del logo en tickets');
            
            echo json_encode([
                'success' => true, 
                'message' => 'Configuración de impresoras térmicas actualizada correctamente'
            ]);
            break;
            
        default:
            throw new Exception('Acción no válida: ' . $accion);
    }

} catch (Exception $e) {
    echo json_encode([
        'success' => false, 
        'message' => $e->getMessage()
    ]);
} catch (PDOException $e) {
    error_log("Error de base de datos en actualizar_configuracion.php: " . $e->getMessage());
    echo json_encode([
        'success' => false, 
        'message' => 'Error de base de datos'
    ]);
}
?>
