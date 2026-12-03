<?php
/**
 * ValidationHelper - Validación Centralizada
 * 
 * Proporciona métodos para validar entrada de datos
 * de forma consistente en toda la aplicación
 * 
 * @package Kalli\POS\Helpers
 */

namespace Kalli\POS\Helpers;

class ValidationHelper {
    
    /**
     * Validar email
     * 
     * @param string $email Email a validar
     * @return bool
     */
    public static function email($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
    
    /**
     * Validar teléfono
     * 
     * @param string $phone Teléfono a validar
     * @return bool
     */
    public static function phone($phone) {
        return preg_match('/^(\+\d{1,3})?[\d\s\-\(\)]{7,}$/', $phone) === 1;
    }
    
    /**
     * Validar URL
     * 
     * @param string $url URL a validar
     * @return bool
     */
    public static function url($url) {
        return filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
    
    /**
     * Validar IP
     * 
     * @param string $ip IP a validar
     * @return bool
     */
    public static function ip($ip) {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false;
    }
    
    /**
     * Validar fecha
     * 
     * @param string $date Fecha a validar (formato: YYYY-MM-DD)
     * @return bool
     */
    public static function date($date) {
        $d = \DateTime::createFromFormat('Y-m-d', $date);
        return $d && $d->format('Y-m-d') === $date;
    }
    
    /**
     * Validar datetime
     * 
     * @param string $datetime DateTime a validar (formato: YYYY-MM-DD HH:MM:SS)
     * @return bool
     */
    public static function datetime($datetime) {
        $d = \DateTime::createFromFormat('Y-m-d H:i:s', $datetime);
        return $d && $d->format('Y-m-d H:i:s') === $datetime;
    }
    
    /**
     * Validar que es número
     * 
     * @param mixed $value Valor a validar
     * @return bool
     */
    public static function numeric($value) {
        return is_numeric($value);
    }
    
    /**
     * Validar que es entero
     * 
     * @param mixed $value Valor a validar
     * @return bool
     */
    public static function integer($value) {
        return filter_var($value, FILTER_VALIDATE_INT) !== false;
    }
    
    /**
     * Validar que es float
     * 
     * @param mixed $value Valor a validar
     * @return bool
     */
    public static function float($value) {
        return filter_var($value, FILTER_VALIDATE_FLOAT) !== false;
    }
    
    /**
     * Validar que es booleano
     * 
     * @param mixed $value Valor a validar
     * @return bool
     */
    public static function boolean($value) {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== null;
    }
    
    /**
     * Validar que está en lista
     * 
     * @param mixed $value Valor a validar
     * @param array $allowed Valores permitidos
     * @return bool
     */
    public static function inArray($value, $allowed = []) {
        return in_array($value, $allowed, true);
    }
    
    /**
     * Validar longitud de string
     * 
     * @param string $value String a validar
     * @param int $min Longitud mínima
     * @param int $max Longitud máxima (0 = sin límite)
     * @return bool
     */
    public static function stringLength($value, $min = 0, $max = 0) {
        $length = strlen($value);
        
        if ($length < $min) {
            return false;
        }
        
        if ($max > 0 && $length > $max) {
            return false;
        }
        
        return true;
    }
    
    /**
     * Validar rango numérico
     * 
     * @param mixed $value Valor a validar
     * @param float $min Valor mínimo
     * @param float $max Valor máximo
     * @return bool
     */
    public static function range($value, $min, $max) {
        return $value >= $min && $value <= $max;
    }
    
    /**
     * Validar que contiene caracteres específicos
     * 
     * @param string $value String a validar
     * @param string $pattern Patrón regex
     * @return bool
     */
    public static function regex($value, $pattern) {
        return preg_match($pattern, $value) === 1;
    }
    
    /**
     * Validar múltiples campos
     * 
     * @param array $data Datos a validar
     * @param array $rules Reglas de validación
     *                      [campo => [regla => valor]]
     * @return array Errores encontrados (vacío si válido)
     */
    public static function validateFields($data, $rules) {
        $errors = [];
        
        foreach ($rules as $field => $fieldRules) {
            $value = $data[$field] ?? null;
            
            foreach ($fieldRules as $rule => $ruleValue) {
                switch ($rule) {
                    case 'required':
                        if (empty($value)) {
                            $errors[$field][] = "El campo es requerido";
                        }
                        break;
                        
                    case 'email':
                        if ($value && !self::email($value)) {
                            $errors[$field][] = "Email inválido";
                        }
                        break;
                        
                    case 'phone':
                        if ($value && !self::phone($value)) {
                            $errors[$field][] = "Teléfono inválido";
                        }
                        break;
                        
                    case 'numeric':
                        if ($value && !self::numeric($value)) {
                            $errors[$field][] = "Debe ser numérico";
                        }
                        break;
                        
                    case 'integer':
                        if ($value && !self::integer($value)) {
                            $errors[$field][] = "Debe ser entero";
                        }
                        break;
                        
                    case 'min_length':
                        if ($value && !self::stringLength($value, $ruleValue)) {
                            $errors[$field][] = "Mínimo $ruleValue caracteres";
                        }
                        break;
                        
                    case 'max_length':
                        if ($value && !self::stringLength($value, 0, $ruleValue)) {
                            $errors[$field][] = "Máximo $ruleValue caracteres";
                        }
                        break;
                        
                    case 'in':
                        if ($value && !self::inArray($value, $ruleValue)) {
                            $errors[$field][] = "Valor no permitido";
                        }
                        break;
                        
                    case 'range':
                        if ($value && !self::range($value, $ruleValue[0], $ruleValue[1])) {
                            $errors[$field][] = "Debe estar entre {$ruleValue[0]} y {$ruleValue[1]}";
                        }
                        break;
                }
            }
        }
        
        return $errors;
    }
}
?>
