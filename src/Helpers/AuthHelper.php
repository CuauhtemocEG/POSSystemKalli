<?php
/**
 * AuthHelper - Funciones de Autenticación
 * 
 * @package Kalli\POS\Helpers
 */

namespace Kalli\POS\Helpers;

class AuthHelper {
    
    /**
     * Generar JWT token
     * 
     * @param array $payload Datos del token
     * @param string $secret Clave secreta
     * @param int $expiresIn Expiración en segundos
     * @return string
     */
    public static function generateJWT($payload, $secret, $expiresIn = 28800) {
        // Header
        $header = [
            'typ' => 'JWT',
            'alg' => 'HS256'
        ];
        
        // Payload con expiración
        $payload['iat'] = time();
        $payload['exp'] = time() + $expiresIn;
        
        // Codificar
        $headerEncoded = self::base64UrlEncode(json_encode($header));
        $payloadEncoded = self::base64UrlEncode(json_encode($payload));
        
        // Firma
        $signature = hash_hmac('sha256', "$headerEncoded.$payloadEncoded", $secret, true);
        $signatureEncoded = self::base64UrlEncode($signature);
        
        return "$headerEncoded.$payloadEncoded.$signatureEncoded";
    }
    
    /**
     * Verificar JWT token
     * 
     * @param string $token Token JWT
     * @param string $secret Clave secreta
     * @return array|false Payload si válido, false si no
     */
    public static function verifyJWT($token, $secret) {
        $parts = explode('.', $token);
        
        if (count($parts) !== 3) {
            return false;
        }
        
        [$headerEncoded, $payloadEncoded, $signatureEncoded] = $parts;
        
        // Verificar firma
        $signature = hash_hmac('sha256', "$headerEncoded.$payloadEncoded", $secret, true);
        $signatureExpected = self::base64UrlEncode($signature);
        
        if ($signatureEncoded !== $signatureExpected) {
            return false;
        }
        
        // Decodificar payload
        $payload = json_decode(self::base64UrlDecode($payloadEncoded), true);
        
        // Verificar expiración
        if (isset($payload['exp']) && $payload['exp'] < time()) {
            return false;
        }
        
        return $payload;
    }
    
    /**
     * Generar hash de contraseña
     * 
     * @param string $password Contraseña
     * @return string
     */
    public static function hashPassword($password) {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
    }
    
    /**
     * Verificar contraseña
     * 
     * @param string $password Contraseña ingresada
     * @param string $hash Hash almacenado
     * @return bool
     */
    public static function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
    
    /**
     * Verificar si la contraseña necesita rehashing
     * 
     * @param string $hash Hash actual
     * @return bool
     */
    public static function needsRehash($hash) {
        return password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 10]);
    }
    
    /**
     * Generar token de recuperación
     * 
     * @param int $length Longitud del token
     * @return string
     */
    public static function generateRecoveryToken($length = 32) {
        return StringHelper::random($length, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789');
    }
    
    /**
     * Verificar si usuario tiene permiso
     * 
     * @param array $user Usuario (con 'permissions')
     * @param string $permission Permiso a verificar
     * @return bool
     */
    public static function hasPermission($user, $permission) {
        if (!isset($user['permissions'])) {
            return false;
        }
        
        return in_array($permission, $user['permissions'], true);
    }
    
    /**
     * Verificar si usuario tiene alguno de los permisos
     * 
     * @param array $user Usuario
     * @param array $permissions Permisos a verificar
     * @return bool
     */
    public static function hasAnyPermission($user, $permissions = []) {
        if (!isset($user['permissions'])) {
            return false;
        }
        
        foreach ($permissions as $permission) {
            if (in_array($permission, $user['permissions'], true)) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Verificar si usuario tiene todos los permisos
     * 
     * @param array $user Usuario
     * @param array $permissions Permisos a verificar
     * @return bool
     */
    public static function hasAllPermissions($user, $permissions = []) {
        if (!isset($user['permissions'])) {
            return false;
        }
        
        foreach ($permissions as $permission) {
            if (!in_array($permission, $user['permissions'], true)) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Base64 URL encode
     * 
     * @param string $data
     * @return string
     */
    private static function base64UrlEncode($data) {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
    
    /**
     * Base64 URL decode
     * 
     * @param string $data
     * @return string|false
     */
    private static function base64UrlDecode($data) {
        $data = strtr($data, '-_', '+/');
        $data = str_pad($data, strlen($data) % 4, '=', STR_PAD_RIGHT);
        return base64_decode($data);
    }
}
?>
