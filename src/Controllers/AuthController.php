<?php
/**
 * AuthController - Autenticación y Autorización
 * 
 * @package Kalli\POS\Controllers
 */

namespace Kalli\POS\Controllers;

class AuthController extends BaseController {
    
    public function login() {
        try {
            $data = $this->getJsonInput();
            $this->validate($data, ['email', 'password']);
            
            $stmt = $this->db->prepare("
                SELECT id, nombre, email, password, rol, activo 
                FROM usuarios 
                WHERE email = :email AND activo = 1
            ");
            $stmt->execute([':email' => $data['email']]);
            $user = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if (!$user || !password_verify($data['password'], $user['password'])) {
                return $this->respondError("Credenciales inválidas", 401);
            }
            
            // Generar token (en producción usar JWT)
            $token = bin2hex(random_bytes(32));
            $stmt = $this->db->prepare("
                INSERT INTO sesiones (usuario_id, token, expires_at, created_at)
                VALUES (:usuario_id, :token, DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW())
            ");
            $stmt->execute([
                ':usuario_id' => $user['id'],
                ':token' => $token
            ]);
            
            $this->log("login", "usuarios", $user['id'], "Usuario autenticado");
            
            return $this->respond([
                'data' => [
                    'token' => $token,
                    'user' => [
                        'id' => $user['id'],
                        'nombre' => $user['nombre'],
                        'email' => $user['email'],
                        'rol' => $user['rol']
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function logout() {
        $this->checkAuth();
        try {
            $token = $this->getToken();
            $stmt = $this->db->prepare("UPDATE sesiones SET expires_at = NOW() WHERE token = :token");
            $stmt->execute([':token' => $token]);
            
            return $this->respond(['data' => ['status' => 'logged_out']]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function validateToken() {
        try {
            $token = $this->getToken();
            if (!$token) return $this->respondError("Token requerido", 401);
            
            $stmt = $this->db->prepare("
                SELECT u.id, u.nombre, u.email, u.rol, s.expires_at
                FROM sesiones s
                JOIN usuarios u ON s.usuario_id = u.id
                WHERE s.token = :token AND s.expires_at > NOW()
            ");
            $stmt->execute([':token' => $token]);
            $session = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if (!$session) return $this->respondError("Token inválido o expirado", 401);
            
            return $this->respond([
                'data' => [
                    'valid' => true,
                    'user' => [
                        'id' => $session['id'],
                        'nombre' => $session['nombre'],
                        'email' => $session['email'],
                        'rol' => $session['rol']
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function changePassword() {
        $this->checkAuth();
        try {
            $data = $this->getJsonInput();
            $this->validate($data, ['current_password', 'new_password']);
            
            $user_id = $this->getCurrentUserId();
            
            $stmt = $this->db->prepare("SELECT password FROM usuarios WHERE id = :id");
            $stmt->execute([':id' => $user_id]);
            $user = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if (!password_verify($data['current_password'], $user['password'])) {
                return $this->respondError("Contraseña actual incorrecta", 401);
            }
            
            $stmt = $this->db->prepare("UPDATE usuarios SET password = :password WHERE id = :id");
            $stmt->execute([
                ':password' => password_hash($data['new_password'], PASSWORD_BCRYPT),
                ':id' => $user_id
            ]);
            
            $this->log("cambiar_password", "usuarios", $user_id, "Contraseña cambiada");
            
            return $this->respond(['data' => ['status' => 'changed']]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function getPermissions() {
        $this->checkAuth();
        try {
            $user_id = $this->getCurrentUserId();
            
            $stmt = $this->db->prepare("
                SELECT modulo, accion FROM autorizaciones
                WHERE usuario_id = :usuario_id
            ");
            $stmt->execute([':usuario_id' => $user_id]);
            
            $perms = [];
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $perms[$row['modulo']][] = $row['accion'];
            }
            
            return $this->respond(['data' => $perms]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
}
?>
