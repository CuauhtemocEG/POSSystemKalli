<?php
/**
 * User Model - Entidad de Usuario
 * 
 * @package Kalli\POS\Models
 */

namespace Kalli\POS\Models;

class User {
    public $id;
    public $nombre;
    public $email;
    public $password;
    public $rol;
    public $activo;
    public $created_at;
    public $updated_at;
    
    private $db;
    
    public function __construct($db = null) {
        $this->db = $db;
    }
    
    public static function find($id, $db) {
        $stmt = $db->prepare("SELECT id, nombre, email, rol, activo, created_at FROM usuarios WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $data = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$data) return null;
        
        $user = new self($db);
        foreach ($data as $key => $value) {
            $user->$key = $value;
        }
        return $user;
    }
    
    public static function findByEmail($email, $db) {
        $stmt = $db->prepare("SELECT * FROM usuarios WHERE email = :email");
        $stmt->execute([':email' => $email]);
        $data = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$data) return null;
        
        $user = new self($db);
        foreach ($data as $key => $value) {
            $user->$key = $value;
        }
        return $user;
    }
    
    public function verifyPassword($password) {
        return password_verify($password, $this->password);
    }
    
    public function getPermissions() {
        $stmt = $this->db->prepare("
            SELECT modulo, accion FROM autorizaciones WHERE usuario_id = :usuario_id
        ");
        $stmt->execute([':usuario_id' => $this->id]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    
    public function isActive() {
        return $this->activo === 1 || $this->activo === '1';
    }
}
?>
