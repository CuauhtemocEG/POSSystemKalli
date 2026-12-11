<?php
/**
 * Logos del restaurante (Configuración).
 *   POST accion=subir    tipo=app|ticket  logo=<archivo>
 *   POST accion=eliminar tipo=app|ticket
 * Requiere permiso configuracion.editar.
 */
require_once __DIR__ . '/../auth-check.php';
require_once __DIR__ . '/../includes/ConfiguracionSistema.php';

use POS\Branding\Logos;

header('Content-Type: application/json; charset=utf-8');

if (!hasPermission('configuracion', 'editar')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Solo un administrador puede cambiar los logos.']);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}

$tipo = (string) ($_POST['tipo'] ?? '');
$accion = (string) ($_POST['accion'] ?? '');
if (!isset(Logos::TYPES[$tipo])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Tipo de logo no válido.']);
    exit;
}
$clave = Logos::TYPES[$tipo];

try {
    $pdo = conexion();
    $config = new ConfiguracionSistema($pdo);
    $anterior = (string) $config->obtener($clave, '');

    if ($accion === 'subir') {
        $rel = Logos::store($_FILES['logo'] ?? [], $tipo);
        $config->establecer($clave, $rel, $tipo === 'app' ? 'Logo del sistema (menú e inicio de sesión)' : 'Imagen del logo para tickets');
        if ($tipo === 'ticket') {
            $config->establecer('logo_activado', '1', 'Logo activado en tickets');
        }
        if ($anterior !== $rel) {
            Logos::delete($anterior);
        }
        echo json_encode(['success' => true, 'message' => 'Logo actualizado.', 'path' => $rel, 'url' => Logos::url($rel)]);
    } elseif ($accion === 'eliminar') {
        $config->establecer($clave, '', $tipo === 'app' ? 'Logo del sistema (menú e inicio de sesión)' : 'Imagen del logo para tickets');
        if ($tipo === 'ticket') {
            $config->establecer('logo_activado', '0', 'Logo activado en tickets');
        }
        Logos::delete($anterior);
        echo json_encode(['success' => true, 'message' => 'Logo eliminado.']);
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Acción no válida.']);
    }
} catch (RuntimeException $e) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('[logo] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudo guardar el logo.']);
}
