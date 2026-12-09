<?php
/**
 * Gestión de usuarios.
 *
 *   GET  controllers/usuarios.php                         → lista + roles
 *   POST controllers/usuarios.php  (JSON {action, ...})
 *        create          nombre_completo, username, email?, rol_id, password, activo?
 *        update          id, nombre_completo, username, email?, rol_id, password?
 *        toggle          id                      (activar / desactivar)
 *        reset_password  id                      → devuelve una contraseña temporal (se muestra una vez)
 *        delete          id                      (solo usuarios sin historial)
 *
 * Reglas: nadie puede desactivarse ni eliminarse a sí mismo y siempre debe quedar
 * al menos un administrador activo. Al desactivar se revocan sus sesiones.
 */
require_once __DIR__ . '/../auth-check.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $code, array $body): void
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = conexion();
$me = (int)(getUserInfo()['id'] ?? 0);
$method = $_SERVER['REQUEST_METHOD'];
$input = $method === 'POST' ? (json_decode(file_get_contents('php://input'), true) ?: $_POST) : $_GET;
$action = $method === 'GET' ? 'list' : (string)($input['action'] ?? '');

$permission = ['list' => 'ver', 'create' => 'crear', 'update' => 'editar', 'toggle' => 'editar',
               'reset_password' => 'editar', 'delete' => 'eliminar'][$action] ?? null;
if ($permission === null) {
    respond(400, ['success' => false, 'message' => 'Acción no válida']);
}
if (!hasPermission('usuarios', $permission)) {
    respond(403, ['success' => false, 'message' => 'No tienes permiso para esta acción']);
}

/** Id del rol administrador */
function adminRoleId(PDO $pdo): int
{
    return (int)$pdo->query("SELECT id FROM roles WHERE nombre = 'administrador' LIMIT 1")->fetchColumn();
}

/** ¿Quedaría algún administrador activo si este usuario deja de serlo/estarlo? */
function isLastActiveAdmin(PDO $pdo, int $userId): bool
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE rol_id = ? AND activo = 1 AND id <> ?");
    $stmt->execute([adminRoleId($pdo), $userId]);
    $others = (int)$stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT rol_id = ? AND activo = 1 FROM usuarios WHERE id = ?");
    $stmt->execute([adminRoleId($pdo), $userId]);
    return (bool)$stmt->fetchColumn() && $others === 0;
}

/** Cantidad de registros que dependen del usuario (órdenes, pagos, cancelaciones…) */
function historyCount(PDO $pdo, int $userId): int
{
    $checks = [
        "SELECT COUNT(*) FROM ordenes WHERE usuario_id = ? OR cerrada_por_usuario_id = ?",
        "SELECT COUNT(*) FROM orden_productos WHERE agregado_por_usuario_id = ? OR preparado_por_usuario_id = ? OR cancelado_por_usuario_id = ?",
        "SELECT COUNT(*) FROM pagos_parciales WHERE usuario_id = ?",
        "SELECT COUNT(*) FROM codigos_cancelacion WHERE solicitado_por = ? OR autorizado_por = ?",
    ];
    $total = 0;
    foreach ($checks as $sql) {
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_fill(0, substr_count($sql, '?'), $userId));
            $total += (int)$stmt->fetchColumn();
        } catch (Throwable $e) {
            // Tabla o columna ausente en instalaciones antiguas: no bloquea
        }
    }
    return $total;
}

/** Valida y normaliza los datos del formulario */
function validated(PDO $pdo, array $in, ?int $id): array
{
    $nombre = trim((string)($in['nombre_completo'] ?? ''));
    $username = trim((string)($in['username'] ?? ''));
    $email = trim((string)($in['email'] ?? ''));
    $rolId = (int)($in['rol_id'] ?? 0);
    $password = (string)($in['password'] ?? '');

    $errors = [];
    if ($nombre === '' || mb_strlen($nombre) > 100) {
        $errors['nombre_completo'] = 'Escribe el nombre completo (máximo 100 caracteres)';
    }
    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        $errors['username'] = 'De 3 a 50 caracteres: letras, números, punto, guion o guion bajo';
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Correo no válido';
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM roles WHERE id = ?");
    $stmt->execute([$rolId]);
    if (!$stmt->fetchColumn()) {
        $errors['rol_id'] = 'Selecciona un rol';
    }
    if ($id === null || $password !== '') {
        if (mb_strlen($password) < PASSWORD_MIN_LENGTH) {
            $errors['password'] = 'La contraseña debe tener al menos ' . PASSWORD_MIN_LENGTH . ' caracteres';
        }
    }

    // Únicos (username / email)
    $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE username = ? AND id <> ?");
    $stmt->execute([$username, $id ?? 0]);
    if ($stmt->fetchColumn()) {
        $errors['username'] = 'Ese nombre de usuario ya está en uso';
    }
    if ($email !== '') {
        $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = ? AND id <> ?");
        $stmt->execute([$email, $id ?? 0]);
        if ($stmt->fetchColumn()) {
            $errors['email'] = 'Ese correo ya está en uso';
        }
    }

    if ($errors) {
        respond(422, ['success' => false, 'message' => 'Revisa los campos marcados', 'errors' => $errors]);
    }
    return [
        'nombre_completo' => $nombre,
        'username'        => $username,
        'email'           => $email === '' ? null : $email,
        'rol_id'          => $rolId,
        'password'        => $password,
    ];
}

function findUser(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?");
    $stmt->execute([$id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        respond(404, ['success' => false, 'message' => 'Usuario no encontrado']);
    }
    return $user;
}

function revokeSessions(PDO $pdo, int $id): void
{
    try {
        $pdo->prepare("UPDATE sesiones SET revocado = 1 WHERE usuario_id = ?")->execute([$id]);
    } catch (Throwable $e) {
        // tabla de sesiones JWT opcional
    }
}

try {
    switch ($action) {
        case 'list':
            $users = $pdo->query("
                SELECT u.id, u.username, u.email, u.nombre_completo, u.rol_id, r.nombre AS rol,
                       COALESCE(u.activo, 1) AS activo, u.ultimo_login, u.creado_en
                FROM usuarios u
                JOIN roles r ON u.rol_id = r.id
                ORDER BY u.activo DESC, u.nombre_completo
            ")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($users as &$u) {
                $u['id'] = (int)$u['id'];
                $u['rol_id'] = (int)$u['rol_id'];
                $u['activo'] = (bool)$u['activo'];
                // Correos de relleno heredados ("--", "-") se tratan como vacíos
                if ($u['email'] !== null && strpos($u['email'], '@') === false) {
                    $u['email'] = null;
                }
                $u['es_yo'] = $u['id'] === $me;
            }
            unset($u);
            $roles = $pdo->query("SELECT id, nombre, descripcion FROM roles ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
            respond(200, ['success' => true, 'usuarios' => $users, 'roles' => $roles, 'password_min' => PASSWORD_MIN_LENGTH]);

        case 'create':
            $data = validated($pdo, $input, null);
            $stmt = $pdo->prepare("
                INSERT INTO usuarios (username, email, password_hash, nombre_completo, rol_id, activo)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $data['username'], $data['email'], password_hash($data['password'], PASSWORD_DEFAULT),
                $data['nombre_completo'], $data['rol_id'], isset($input['activo']) ? (int)(bool)$input['activo'] : 1,
            ]);
            respond(201, ['success' => true, 'message' => 'Usuario creado', 'id' => (int)$pdo->lastInsertId()]);

        case 'update':
            $id = (int)($input['id'] ?? 0);
            $user = findUser($pdo, $id);
            $data = validated($pdo, $input, $id);
            if ((int)$user['rol_id'] === adminRoleId($pdo) && $data['rol_id'] !== adminRoleId($pdo) && isLastActiveAdmin($pdo, $id)) {
                respond(409, ['success' => false, 'message' => 'Es el único administrador activo: asigna otro administrador antes de cambiarle el rol']);
            }
            $fields = 'username = ?, email = ?, nombre_completo = ?, rol_id = ?';
            $params = [$data['username'], $data['email'], $data['nombre_completo'], $data['rol_id']];
            if ($data['password'] !== '') {
                $fields .= ', password_hash = ?';
                $params[] = password_hash($data['password'], PASSWORD_DEFAULT);
            }
            $params[] = $id;
            $pdo->prepare("UPDATE usuarios SET $fields WHERE id = ?")->execute($params);
            respond(200, ['success' => true, 'message' => 'Usuario actualizado']);

        case 'toggle':
            $id = (int)($input['id'] ?? 0);
            $user = findUser($pdo, $id);
            $activar = !(bool)$user['activo'];
            if (!$activar && $id === $me) {
                respond(409, ['success' => false, 'message' => 'No puedes desactivar tu propia cuenta']);
            }
            if (!$activar && isLastActiveAdmin($pdo, $id)) {
                respond(409, ['success' => false, 'message' => 'Es el único administrador activo: no se puede desactivar']);
            }
            $pdo->prepare("UPDATE usuarios SET activo = ? WHERE id = ?")->execute([(int)$activar, $id]);
            if (!$activar) {
                revokeSessions($pdo, $id);
            }
            respond(200, ['success' => true, 'activo' => $activar, 'message' => $activar ? 'Usuario activado' : 'Usuario desactivado']);

        case 'reset_password':
            $id = (int)($input['id'] ?? 0);
            findUser($pdo, $id);
            // Contraseña temporal legible (sin caracteres ambiguos como 0/O, 1/l)
            $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
            $temp = '';
            for ($i = 0; $i < max(10, PASSWORD_MIN_LENGTH); $i++) {
                $temp .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $pdo->prepare("UPDATE usuarios SET password_hash = ?, token_reset = NULL, token_reset_expira = NULL WHERE id = ?")
                ->execute([password_hash($temp, PASSWORD_DEFAULT), $id]);
            revokeSessions($pdo, $id);
            respond(200, ['success' => true, 'password' => $temp, 'message' => 'Contraseña restablecida']);

        case 'delete':
            $id = (int)($input['id'] ?? 0);
            findUser($pdo, $id);
            if ($id === $me) {
                respond(409, ['success' => false, 'message' => 'No puedes eliminar tu propia cuenta']);
            }
            if (isLastActiveAdmin($pdo, $id)) {
                respond(409, ['success' => false, 'message' => 'Es el único administrador activo: no se puede eliminar']);
            }
            $history = historyCount($pdo, $id);
            if ($history > 0) {
                respond(409, ['success' => false, 'message' => "Tiene historial ($history registros de órdenes o pagos). Desactívalo en lugar de eliminarlo para conservar los reportes.", 'history' => $history]);
            }
            $pdo->prepare("DELETE FROM sesiones WHERE usuario_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM usuarios WHERE id = ?")->execute([$id]);
            respond(200, ['success' => true, 'message' => 'Usuario eliminado']);
    }
} catch (Throwable $e) {
    error_log('[usuarios] ' . $e->getMessage());
    respond(500, ['success' => false, 'message' => 'No se pudo completar la operación' . (APP_DEBUG ? ': ' . $e->getMessage() : '')]);
}
