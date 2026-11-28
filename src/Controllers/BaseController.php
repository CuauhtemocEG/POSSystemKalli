<?php
/**
 * BaseController - Clase base para todos los controllers
 * 
 * Proporciona métodos comunes para:
 * - Autenticación
 * - Autorización
 * - Respuestas JSON
 * - Conexión a BD
 * - Logging
 * 
 * @package Kalli\POS\Controllers
 */

namespace Kalli\POS\Controllers;

class BaseController {
    
    /**
     * Conexión a base de datos
     * @var \PDO
     */
    protected $pdo;
    
    /**
     * Usuario actual autenticado
     * @var array|null
     */
    protected $user;
    
    /**
     * Respuesta por defecto
     * @var array
     */
    protected $response = [
        'success' => false,
        'data' => null,
        'error' => null,
        'timestamp' => null
    ];
    
    /**
     * Constructor - Inicializar controlador
     */
    public function __construct() {
        // Conectar a base de datos
        require_once __DIR__ . '/../conexion.php';
        $this->pdo = conexion();
        
        // Obtener usuario actual
        $this->user = $this->getCurrentUser();
        
        // Timestamp de respuesta
        $this->response['timestamp'] = time();
    }
    
    /**
     * Obtener usuario actualmente autenticado
     * 
     * @return array|null Usuario autenticado o null
     */
    protected function getCurrentUser() {
        // Si hay sesión activa
        if (isset($_SESSION['user_id'])) {
            return [
                'id' => $_SESSION['user_id'],
                'username' => $_SESSION['username'] ?? null,
                'role' => $_SESSION['role'] ?? null,
                'permissions' => $_SESSION['permissions'] ?? []
            ];
        }
        
        // Si hay token JWT en header
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/Bearer\s+(.+)/i', $authHeader, $matches)) {
            // Validar JWT (implementación simplificada)
            $token = $matches[1];
            if ($this->validateJWT($token)) {
                return $this->getUserFromJWT($token);
            }
        }
        
        return null;
    }
    
    /**
     * Validar JWT token
     * 
     * @param string $token Token JWT
     * @return bool
     */
    protected function validateJWT($token) {
        // TODO: Implementar validación JWT completa
        // Por ahora, solo verificar que existe
        return !empty($token);
    }
    
    /**
     * Obtener usuario desde JWT token
     * 
     * @param string $token Token JWT
     * @return array|null
     */
    protected function getUserFromJWT($token) {
        // TODO: Decodificar JWT y retornar usuario
        return null;
    }
    
    /**
     * Verificar que usuario está autenticado
     * 
     * @throws \Exception Si no está autenticado
     * @return void
     */
    protected function checkAuth() {
        if (!$this->user) {
            $this->error('Autenticación requerida', 401);
        }
    }
    
    /**
     * Verificar permisos del usuario
     * 
     * @param string $resource Recurso (ej: 'ordenes', 'usuarios')
     * @param string $action Acción (ej: 'ver', 'crear', 'editar', 'eliminar')
     * @throws \Exception Si no tiene permiso
     * @return void
     */
    protected function checkPermission($resource, $action) {
        $this->checkAuth();
        
        // Si hay función global de permisos, usarla
        if (function_exists('hasPermission')) {
            if (!hasPermission($resource, $action)) {
                $this->error("Permiso denegado: {$resource}.{$action}", 403);
            }
        }
    }
    
    /**
     * Verificar que usuario es admin
     * 
     * @throws \Exception Si no es admin
     * @return void
     */
    protected function checkAdmin() {
        $this->checkAuth();
        
        if (($this->user['role'] ?? null) !== 'admin') {
            $this->error('Se requiere rol de administrador', 403);
        }
    }
    
    /**
     * Validar datos POST/GET
     * 
     * @param array $data Datos a validar
     * @param array $rules Reglas de validación
     * @return array Datos validados
     * 
     * @example
     *   $rules = [
     *       'name' => ['required', 'string'],
     *       'email' => ['required', 'email'],
     *       'quantity' => ['required', 'integer', 'min:1']
     *   ];
     *   $validated = $this->validate($_POST, $rules);
     */
    protected function validate($data, $rules) {
        $validated = [];
        $errors = [];
        
        foreach ($rules as $field => $fieldRules) {
            if (!isset($data[$field])) {
                if (in_array('required', $fieldRules)) {
                    $errors[$field] = "Campo requerido";
                }
                continue;
            }
            
            $value = $data[$field];
            
            foreach ($fieldRules as $rule) {
                // Validar regla
                if ($rule === 'required' && empty($value)) {
                    $errors[$field] = "Campo requerido";
                }
                
                if ($rule === 'string' && !is_string($value)) {
                    $errors[$field] = "Debe ser texto";
                }
                
                if ($rule === 'integer' && !is_numeric($value)) {
                    $errors[$field] = "Debe ser número";
                }
                
                if ($rule === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[$field] = "Email inválido";
                }
                
                if (preg_match('/min:(\d+)/', $rule, $matches)) {
                    if ((int)$value < (int)$matches[1]) {
                        $errors[$field] = "Mínimo {$matches[1]}";
                    }
                }
                
                if (preg_match('/max:(\d+)/', $rule, $matches)) {
                    if ((int)$value > (int)$matches[1]) {
                        $errors[$field] = "Máximo {$matches[1]}";
                    }
                }
            }
            
            if (!isset($errors[$field])) {
                $validated[$field] = $value;
            }
        }
        
        if (!empty($errors)) {
            $this->error('Validación fallida', 422, $errors);
        }
        
        return $validated;
    }
    
    /**
     * Preparar respuesta JSON exitosa
     * 
     * @param mixed $data Datos a retornar
     * @param string|null $message Mensaje opcional
     * @return void (Termina ejecución con exit)
     */
    protected function success($data = null, $message = null) {
        $this->response['success'] = true;
        $this->response['data'] = $data;
        if ($message) {
            $this->response['message'] = $message;
        }
        $this->json($this->response, 200);
    }
    
    /**
     * Preparar respuesta JSON de error
     * 
     * @param string $message Mensaje de error
     * @param int $statusCode Código HTTP
     * @param array $errors Errores adicionales (ej: validación)
     * @return void (Termina ejecución con exit)
     */
    protected function error($message, $statusCode = 400, $errors = null) {
        $this->response['success'] = false;
        $this->response['error'] = $message;
        if ($errors) {
            $this->response['validation_errors'] = $errors;
        }
        $this->json($this->response, $statusCode);
    }
    
    /**
     * Enviar respuesta JSON
     * 
     * @param array $data Datos a enviar
     * @param int $statusCode Código HTTP
     * @return void (Termina ejecución con exit)
     */
    protected function json($data, $statusCode = 200) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($statusCode);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    
    /**
     * Obtener parámetro GET/POST/REQUEST
     * 
     * @param string $key Nombre del parámetro
     * @param mixed $default Valor por defecto
     * @return mixed
     */
    protected function param($key, $default = null) {
        return $_REQUEST[$key] ?? $default;
    }
    
    /**
     * Obtener parámetro POST
     * 
     * @param string $key Nombre del parámetro
     * @param mixed $default Valor por defecto
     * @return mixed
     */
    protected function post($key = null, $default = null) {
        if ($key === null) {
            return $_POST;
        }
        return $_POST[$key] ?? $default;
    }
    
    /**
     * Obtener parámetro GET
     * 
     * @param string $key Nombre del parámetro
     * @param mixed $default Valor por defecto
     * @return mixed
     */
    protected function get($key = null, $default = null) {
        if ($key === null) {
            return $_GET;
        }
        return $_GET[$key] ?? $default;
    }
    
    /**
     * Obtener JSON del body de request
     * 
     * @return array
     */
    protected function getJSON() {
        $json = file_get_contents('php://input');
        return json_decode($json, true) ?? [];
    }
    
    /**
     * Registrar acción en logs
     * 
     * @param string $action Acción realizada
     * @param string $resource Recurso afectado
     * @param array $data Datos adicionales
     * @return void
     */
    protected function log($action, $resource, $data = []) {
        if (env('LOG_USER_ACTIONS', false)) {
            $logEntry = [
                'timestamp' => date('Y-m-d H:i:s'),
                'user_id' => $this->user['id'] ?? 'anonymous',
                'action' => $action,
                'resource' => $resource,
                'data' => $data,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ];
            
            if (function_exists('logInfo')) {
                logInfo("$action on $resource", $logEntry);
            }
        }
    }
    
    /**
     * Sanitizar input
     * 
     * @param string $input Entrada a sanitizar
     * @param string $type Tipo: 'string', 'email', 'integer', 'float'
     * @return mixed
     */
    protected function sanitize($input, $type = 'string') {
        switch ($type) {
            case 'email':
                return filter_var($input, FILTER_SANITIZE_EMAIL);
            case 'integer':
                return filter_var($input, FILTER_SANITIZE_NUMBER_INT);
            case 'float':
                return filter_var($input, FILTER_SANITIZE_NUMBER_FLOAT);
            case 'string':
            default:
                return filter_var($input, FILTER_SANITIZE_STRING);
        }
    }
    
    /**
     * Preparar SQL query con parámetros
     * 
     * @param string $sql SQL query con placeholders :param
     * @param array $params Parámetros para bindear
     * @return \PDOStatement
     * 
     * @example
     *   $stmt = $this->prepare(
     *       "SELECT * FROM ordenes WHERE id = :id",
     *       ['id' => 123]
     *   );
     */
    protected function prepare($sql, $params = []) {
        $stmt = $this->pdo->prepare($sql);
        if (!empty($params)) {
            foreach ($params as $key => $value) {
                $stmt->bindValue(':' . $key, $value);
            }
        }
        return $stmt;
    }
    
    /**
     * Ejecutar query y obtener resultado
     * 
     * @param string $sql SQL query
     * @param array $params Parámetros
     * @return array Resultados
     */
    protected function query($sql, $params = []) {
        $stmt = $this->prepare($sql, $params);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    
    /**
     * Obtener un único resultado
     * 
     * @param string $sql SQL query
     * @param array $params Parámetros
     * @return array|null
     */
    protected function queryOne($sql, $params = []) {
        $stmt = $this->prepare($sql, $params);
        $stmt->execute();
        return $stmt->fetch(\PDO::FETCH_ASSOC);
    }
}

?>
