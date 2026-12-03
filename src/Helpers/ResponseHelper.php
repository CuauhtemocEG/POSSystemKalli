<?php
/**
 * ResponseHelper - Respuestas JSON Consistentes
 * 
 * Proporciona métodos para formatear respuestas JSON
 * de forma consistente en toda la API
 * 
 * @package Kalli\POS\Helpers
 */

namespace Kalli\POS\Helpers;

class ResponseHelper {
    
    /**
     * Respuesta de éxito
     * 
     * @param mixed $data Datos a retornar
     * @param string $message Mensaje opcional
     * @param int $statusCode Código HTTP
     * @return void
     */
    public static function success($data = null, $message = null, $statusCode = 200) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        
        echo json_encode([
            'success' => true,
            'data' => $data,
            'message' => $message,
            'timestamp' => time()
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    /**
     * Respuesta de error
     * 
     * @param string $error Mensaje de error
     * @param int $statusCode Código HTTP
     * @param mixed $data Datos adicionales
     * @return void
     */
    public static function error($error, $statusCode = 400, $data = null) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        
        echo json_encode([
            'success' => false,
            'error' => $error,
            'data' => $data,
            'timestamp' => time()
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    /**
     * Respuesta paginada
     * 
     * @param array $items Items de la página actual
     * @param int $total Total de items
     * @param int $page Página actual
     * @param int $perPage Items por página
     * @param string $message Mensaje opcional
     * @return void
     */
    public static function paginated($items, $total, $page = 1, $perPage = 20, $message = null) {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        
        $totalPages = ceil($total / $perPage);
        
        echo json_encode([
            'success' => true,
            'data' => $items,
            'message' => $message,
            'pagination' => [
                'total' => $total,
                'page' => (int)$page,
                'per_page' => (int)$perPage,
                'total_pages' => (int)$totalPages,
                'has_next' => $page < $totalPages,
                'has_previous' => $page > 1
            ],
            'timestamp' => time()
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    /**
     * Respuesta con metadatos
     * 
     * @param mixed $data Datos principales
     * @param array $meta Metadatos
     * @param string $message Mensaje opcional
     * @return void
     */
    public static function withMeta($data, $meta = [], $message = null) {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        
        echo json_encode([
            'success' => true,
            'data' => $data,
            'meta' => $meta,
            'message' => $message,
            'timestamp' => time()
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    /**
     * Respuesta de no autorizado
     * 
     * @param string $message Mensaje opcional
     * @return void
     */
    public static function unauthorized($message = 'No autorizado') {
        self::error($message, 401);
    }
    
    /**
     * Respuesta de no encontrado
     * 
     * @param string $message Mensaje opcional
     * @return void
     */
    public static function notFound($message = 'Recurso no encontrado') {
        self::error($message, 404);
    }
    
    /**
     * Respuesta de validación fallida
     * 
     * @param array $errors Errores de validación
     * @return void
     */
    public static function validationFailed($errors) {
        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        
        echo json_encode([
            'success' => false,
            'error' => 'Validación fallida',
            'errors' => $errors,
            'timestamp' => time()
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    /**
     * Respuesta de error interno
     * 
     * @param string $message Mensaje opcional
     * @param mixed $debug Debug info (solo en desarrollo)
     * @return void
     */
    public static function internalError($message = 'Error interno del servidor', $debug = null) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        
        $response = [
            'success' => false,
            'error' => $message,
            'timestamp' => time()
        ];
        
        // Solo incluir debug info en desarrollo
        if (defined('APP_DEBUG') && APP_DEBUG && $debug) {
            $response['debug'] = $debug;
        }
        
        echo json_encode($response, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
?>
