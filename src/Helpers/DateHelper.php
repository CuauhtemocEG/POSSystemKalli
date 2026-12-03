<?php
/**
 * DateHelper - Funciones de Fecha y Hora
 * 
 * @package Kalli\POS\Helpers
 */

namespace Kalli\POS\Helpers;

class DateHelper {
    
    const FORMAT_DATE = 'Y-m-d';
    const FORMAT_DATETIME = 'Y-m-d H:i:s';
    const FORMAT_TIME = 'H:i:s';
    
    /**
     * Obtener fecha actual
     * 
     * @param string $format Formato de salida
     * @return string
     */
    public static function today($format = self::FORMAT_DATE) {
        return date($format);
    }
    
    /**
     * Obtener datetime actual
     * 
     * @param string $format Formato de salida
     * @return string
     */
    public static function now($format = self::FORMAT_DATETIME) {
        return date($format);
    }
    
    /**
     * Obtener semana actual (lunes - domingo)
     * 
     * @return array ['start' => '2024-12-02', 'end' => '2024-12-08']
     */
    public static function getCurrentWeek() {
        $today = new \DateTime();
        $start = clone $today;
        $start->modify('monday this week');
        $end = clone $start;
        $end->modify('+6 days');
        
        return [
            'start' => $start->format(self::FORMAT_DATE),
            'end' => $end->format(self::FORMAT_DATE),
            'start_datetime' => $start->format(self::FORMAT_DATETIME),
            'end_datetime' => $end->format(self::FORMAT_DATETIME)
        ];
    }
    
    /**
     * Obtener semana pasada
     * 
     * @return array
     */
    public static function getPreviousWeek() {
        $week = self::getCurrentWeek();
        $start = new \DateTime($week['start']);
        $start->modify('-1 week');
        $end = clone $start;
        $end->modify('+6 days');
        
        return [
            'start' => $start->format(self::FORMAT_DATE),
            'end' => $end->format(self::FORMAT_DATE),
            'start_datetime' => $start->format(self::FORMAT_DATETIME),
            'end_datetime' => $end->format(self::FORMAT_DATETIME)
        ];
    }
    
    /**
     * Obtener mes actual
     * 
     * @return array
     */
    public static function getCurrentMonth() {
        $today = new \DateTime();
        $start = $today->modify('first day of this month');
        $end = clone $today;
        $end->modify('last day of this month');
        
        return [
            'start' => $start->format(self::FORMAT_DATE),
            'end' => $end->format(self::FORMAT_DATE),
            'start_datetime' => $start->format(self::FORMAT_DATETIME),
            'end_datetime' => $end->format(self::FORMAT_DATETIME)
        ];
    }
    
    /**
     * Formatear fecha
     * 
     * @param string $date Fecha
     * @param string $format Formato destino
     * @return string
     */
    public static function format($date, $format = self::FORMAT_DATE) {
        try {
            $d = new \DateTime($date);
            return $d->format($format);
        } catch (\Exception $e) {
            return $date;
        }
    }
    
    /**
     * Obtener diferencia entre dos fechas en días
     * 
     * @param string $date1 Fecha 1
     * @param string $date2 Fecha 2
     * @return int
     */
    public static function daysDifference($date1, $date2) {
        try {
            $d1 = new \DateTime($date1);
            $d2 = new \DateTime($date2);
            $diff = $d1->diff($d2);
            return (int)$diff->days;
        } catch (\Exception $e) {
            return 0;
        }
    }
    
    /**
     * Obtener diferencia entre dos fechas en horas
     * 
     * @param string $datetime1 DateTime 1
     * @param string $datetime2 DateTime 2
     * @return int
     */
    public static function hoursDifference($datetime1, $datetime2) {
        try {
            $d1 = new \DateTime($datetime1);
            $d2 = new \DateTime($datetime2);
            $diff = $d1->diff($d2);
            return $diff->days * 24 + $diff->h;
        } catch (\Exception $e) {
            return 0;
        }
    }
    
    /**
     * Verificar si una fecha es válida
     * 
     * @param string $date Fecha a verificar
     * @param string $format Formato esperado
     * @return bool
     */
    public static function isValid($date, $format = self::FORMAT_DATE) {
        $d = \DateTime::createFromFormat($format, $date);
        return $d && $d->format($format) === $date;
    }
    
    /**
     * Sumar días a una fecha
     * 
     * @param string $date Fecha inicial
     * @param int $days Días a sumar (negativo para restar)
     * @return string
     */
    public static function addDays($date, $days = 1) {
        try {
            $d = new \DateTime($date);
            $d->modify($days > 0 ? "+$days days" : "$days days");
            return $d->format(self::FORMAT_DATE);
        } catch (\Exception $e) {
            return $date;
        }
    }
    
    /**
     * Sumar horas a un datetime
     * 
     * @param string $datetime DateTime inicial
     * @param int $hours Horas a sumar (negativo para restar)
     * @return string
     */
    public static function addHours($datetime, $hours = 1) {
        try {
            $d = new \DateTime($datetime);
            $d->modify($hours > 0 ? "+$hours hours" : "$hours hours");
            return $d->format(self::FORMAT_DATETIME);
        } catch (\Exception $e) {
            return $datetime;
        }
    }
}
?>
