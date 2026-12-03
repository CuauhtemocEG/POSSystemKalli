<?php
/**
 * StringHelper - Funciones de String
 * 
 * @package Kalli\POS\Helpers
 */

namespace Kalli\POS\Helpers;

class StringHelper {
    
    /**
     * Sanitizar string (remover caracteres especiales)
     * 
     * @param string $str String a sanitizar
     * @return string
     */
    public static function sanitize($str) {
        return htmlspecialchars(trim($str), ENT_QUOTES, 'UTF-8');
    }
    
    /**
     * Sanitizar para SQL
     * 
     * @param string $str String a sanitizar
     * @return string
     */
    public static function sanitizeSQL($str) {
        return addslashes(trim($str));
    }
    
    /**
     * Remover espacios en blanco
     * 
     * @param string $str String
     * @return string
     */
    public static function trim($str) {
        return trim($str);
    }
    
    /**
     * Convertir string a slug (URL-friendly)
     * 
     * @param string $str String
     * @return string
     */
    public static function slug($str) {
        // Convertir a minúsculas
        $str = strtolower($str);
        
        // Remover acentos
        $str = iconv('UTF-8', 'ASCII//TRANSLIT', $str);
        
        // Remover caracteres no alfanuméricos
        $str = preg_replace('/[^a-z0-9]+/', '-', $str);
        
        // Remover guiones al inicio y final
        return trim($str, '-');
    }
    
    /**
     * Truncar string a longitud máxima
     * 
     * @param string $str String
     * @param int $length Longitud máxima
     * @param string $suffix Sufijo (ej: "...")
     * @return string
     */
    public static function truncate($str, $length = 100, $suffix = '...') {
        if (strlen($str) <= $length) {
            return $str;
        }
        
        return substr($str, 0, $length - strlen($suffix)) . $suffix;
    }
    
    /**
     * Capitalizar primera letra
     * 
     * @param string $str String
     * @return string
     */
    public static function capitalize($str) {
        return ucfirst(strtolower($str));
    }
    
    /**
     * Capitalizar cada palabra
     * 
     * @param string $str String
     * @return string
     */
    public static function titleCase($str) {
        return ucwords(strtolower($str));
    }
    
    /**
     * Convertir a mayúsculas
     * 
     * @param string $str String
     * @return string
     */
    public static function uppercase($str) {
        return strtoupper($str);
    }
    
    /**
     * Convertir a minúsculas
     * 
     * @param string $str String
     * @return string
     */
    public static function lowercase($str) {
        return strtolower($str);
    }
    
    /**
     * Remover espacios en blanco múltiples
     * 
     * @param string $str String
     * @return string
     */
    public static function removeExtraSpaces($str) {
        return preg_replace('/\s+/', ' ', trim($str));
    }
    
    /**
     * Dividir string por separador
     * 
     * @param string $str String
     * @param string $separator Separador
     * @return array
     */
    public static function split($str, $separator = ',') {
        return array_map('trim', explode($separator, $str));
    }
    
    /**
     * Verificar si string contiene otra cadena
     * 
     * @param string $haystack String a buscar en
     * @param string $needle String a buscar
     * @param bool $caseSensitive Sensible a mayúsculas
     * @return bool
     */
    public static function contains($haystack, $needle, $caseSensitive = false) {
        if (!$caseSensitive) {
            $haystack = strtolower($haystack);
            $needle = strtolower($needle);
        }
        
        return strpos($haystack, $needle) !== false;
    }
    
    /**
     * Verificar si string comienza con otra cadena
     * 
     * @param string $str String
     * @param string $prefix Prefijo
     * @return bool
     */
    public static function startsWith($str, $prefix) {
        return strpos($str, $prefix) === 0;
    }
    
    /**
     * Verificar si string termina con otra cadena
     * 
     * @param string $str String
     * @param string $suffix Sufijo
     * @return bool
     */
    public static function endsWith($str, $suffix) {
        return substr($str, -strlen($suffix)) === $suffix;
    }
    
    /**
     * Generar string aleatorio
     * 
     * @param int $length Longitud
     * @param string $chars Caracteres permitidos
     * @return string
     */
    public static function random($length = 32, $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789') {
        $str = '';
        $max = strlen($chars) - 1;
        
        for ($i = 0; $i < $length; $i++) {
            $str .= $chars[random_int(0, $max)];
        }
        
        return $str;
    }
    
    /**
     * Generar UUID v4
     * 
     * @return string
     */
    public static function uuid() {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }
}
?>
