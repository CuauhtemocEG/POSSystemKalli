<?php
/**
 * UserController - Gestión de Usuarios
 * 
 * @package Kalli\POS\Controllers
 */

namespace Kalli\POS\Controllers;

class UserController extends BaseController {
    
    public function list() {
        $this->checkAuth(['usuarios' => 'ver']);
        try {
            $page = max(1, (int)($this->get('page') ?? 1));
            $per_page = max(1, min(100, (int)($this->get('per_page') ?? 20)));
            $offset = ($page - 1) * $per_page;
            
            $stmt = $this->db->prepare("
                SELECT id, nombre, email, rol, activo, created_at FROM usuarios
                ORDER BY nombre ASC
                LIMIT :limit OFFSET :offset
            ");
            $stmt->bindValue(':limit', $per_page, \PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, \PDO::PARAM_INT);
            $stmt->execute();
            $users = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            
            $count_stmt = $this->db->prepare("SELECT COUNT(*) as total FROM usuarios");
            $count_stmt->execute();
            $total = $count_stmt->fetch(\PDO::FETCH_ASSOC)['total'];
            
            return $this->respond([
                'data' => $users,
                'pagination' => ['page' => $page, 'per_page' => $per_page, 'total' => $total]
            ]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function get($id = null) {
        $this->checkAuth(['usuarios' => 'ver']);
        try {
            $id = $id ?? $this->get('id');
            $stmt = $this->db->prepare("SELECT id, nombre, email, rol, activo FROM usuarios WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $user = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$user) return $this->respondError("No encontrado", 404);
            return $this->respond(['data' => $user]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function create() {
        $this->checkAuth(['usuarios' => 'crear']);
        try {
            $data = $this->getJsonInput();
            $this->validate($data, ['nombre', 'email', 'password', 'rol']);
            
            $stmt = $this->db->prepare("SELECT id FROM usuarios WHERE email = :email");
            $stmt->execute([':email' => $data['email']]);
            if ($stmt->fetch()) {
                return $this->respondError("Email ya existe", 409);
            }
            
            $stmt = $this->db->prepare("
                INSERT INTO usuarios (nombre, email, password, rol, activo, created_at)
                VALUES (:nombre, :email, :password, :rol, :activo, NOW())
            ");
            $stmt->execute([
                ':nombre' => $data['nombre'],
                ':email' => $data['email'],
                ':password' => password_hash($data['password'], PASSWORD_BCRYPT),
                ':rol' => $data['rol'],
                ':activo' => $data['activo'] ?? 1
            ]);
            
            return $this->respond(['data' => ['id' => $this->db->lastInsertId()]], 201);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function update($id = null) {
        $this->checkAuth(['usuarios' => 'editar']);
        try {
            $id = $id ?? $this->get('id');
            $data = $this->getJsonInput();
            
            $updates = [];
            $params = [':id' => $id];
            
            foreach (['nombre', 'email', 'rol', 'activo'] as $field) {
                if (isset($data[$field])) {
                    $updates[] = "$field = :$field";
                    $params[":$field"] = $data[$field];
                }
            }
            
            if (isset($data['password'])) {
                $updates[] = "password = :password";
                $params[':password'] = password_hash($data['password'], PASSWORD_BCRYPT);
            }
            
            if (!$updates) return $this->respondError("No fields", 400);
            
            $stmt = $this->db->prepare("UPDATE usuarios SET " . implode(", ", $updates) . " WHERE id = :id");
            $stmt->execute($params);
            return $this->respond(['data' => ['id' => $id]]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function delete($id = null) {
        $this->checkAuth(['usuarios' => 'eliminar']);
        try {
            $id = $id ?? $this->get('id');
            $stmt = $this->db->prepare("DELETE FROM usuarios WHERE id = :id");
            $stmt->execute([':id' => $id]);
            return $this->respond(['data' => ['id' => $id]]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
}
?>
