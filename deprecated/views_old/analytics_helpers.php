<?php
/**
 * analytics_helpers.php - Funciones auxiliares para análisis de datos
 * 
 * Proporciona funciones reutilizables para:
 * - Comparativas semana actual vs pasada
 * - Gráficos de tendencias
 * - KPIs y métricas
 * - Datos para decisiones gerenciales
 */

/**
 * Obtener datos de comparativa semanal (esta semana vs semana pasada)
 * Retorna: semana_actual, semana_pasada, cambio_porcentaje, tendencia
 */
function getWeeklyComparison($pdo) {
    // Semana actual
    $ventasActual = $pdo->query("
        SELECT 
            COALESCE(SUM(total), 0) as total,
            COUNT(*) as ordenes
        FROM ordenes 
        WHERE estado = 'cerrada'
        AND creada_en >= DATE_SUB(CURDATE(), INTERVAL DAYOFWEEK(CURDATE()) - 1 DAY)
        AND creada_en < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
    ")->fetch(PDO::FETCH_ASSOC);
    
    // Semana pasada
    $ventasPasada = $pdo->query("
        SELECT 
            COALESCE(SUM(total), 0) as total,
            COUNT(*) as ordenes
        FROM ordenes 
        WHERE estado = 'cerrada'
        AND creada_en >= DATE_SUB(CURDATE(), INTERVAL DAYOFWEEK(CURDATE()) + 6 DAY)
        AND creada_en < DATE_SUB(CURDATE(), INTERVAL DAYOFWEEK(CURDATE()) - 1 DAY)
    ")->fetch(PDO::FETCH_ASSOC);
    
    $totalActual = $ventasActual['total'] ?? 0;
    $totalPasada = $ventasPasada['total'] ?? 0;
    
    $cambio = $totalPasada > 0 ? (($totalActual - $totalPasada) / $totalPasada) * 100 : ($totalActual > 0 ? 100 : 0);
    
    return [
        'actual' => $totalActual,
        'pasada' => $totalPasada,
        'ordenes_actual' => $ventasActual['ordenes'] ?? 0,
        'ordenes_pasada' => $ventasPasada['ordenes'] ?? 0,
        'cambio_porcentaje' => round($cambio, 2),
        'tendencia' => $cambio > 0 ? 'up' : ($cambio < 0 ? 'down' : 'stable'),
        'direccion' => $cambio > 0 ? '↑' : ($cambio < 0 ? '↓' : '→')
    ];
}

/**
 * Obtener datos diarios de esta semana y semana pasada
 */
function getWeeklyDailyData($pdo) {
    $inicioSemanaActual = date('Y-m-d', strtotime('Monday this week'));
    $inicioSemanaPasada = date('Y-m-d', strtotime('Monday last week'));
    
    $datos = $pdo->query("
        SELECT 
            DATE(creada_en) as fecha,
            SUM(CASE WHEN creada_en >= '$inicioSemanaActual' THEN total ELSE 0 END) as venta_actual,
            SUM(CASE WHEN creada_en >= '$inicioSemanaPasada' AND creada_en < '$inicioSemanaActual' THEN total ELSE 0 END) as venta_pasada,
            COUNT(CASE WHEN creada_en >= '$inicioSemanaActual' THEN 1 END) as ordenes_actual,
            COUNT(CASE WHEN creada_en >= '$inicioSemanaPasada' AND creada_en < '$inicioSemanaActual' THEN 1 END) as ordenes_pasada
        FROM ordenes
        WHERE estado = 'cerrada'
        AND creada_en >= '$inicioSemanaPasada'
        GROUP BY DATE(creada_en)
        ORDER BY fecha DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
    
    return $datos;
}

/**
 * Obtener productos TOP 5 de esta semana
 */
function getTopProductsWeek($pdo) {
    $inicioSemana = date('Y-m-d', strtotime('Monday this week'));
    
    return $pdo->query("
        SELECT 
            p.nombre,
            SUM(op.cantidad) as cantidad,
            COUNT(DISTINCT o.id) as ordenes,
            COALESCE(SUM(op.cantidad * p.precio), 0) as ingresos
        FROM orden_productos op
        JOIN productos p ON op.producto_id = p.id
        JOIN ordenes o ON op.orden_id = o.id
        WHERE o.estado = 'cerrada'
        AND o.creada_en >= '$inicioSemana'
        GROUP BY p.id, p.nombre
        ORDER BY cantidad DESC
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Obtener métodos de pago con tendencias
 */
function getPaymentMethodsAnalysis($pdo) {
    $inicioSemana = date('Y-m-d', strtotime('Monday this week'));
    
    // Esta semana
    $metodosActual = $pdo->query("
        SELECT 
            metodo_pago,
            COALESCE(SUM(total), 0) as total,
            COUNT(*) as ordenes
        FROM ordenes
        WHERE estado = 'cerrada'
        AND creada_en >= '$inicioSemana'
        GROUP BY metodo_pago
        ORDER BY total DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
    
    // Semana pasada
    $inicioSemanaPasada = date('Y-m-d', strtotime('Monday last week'));
    $finSemanaPasada = date('Y-m-d', strtotime('Sunday last week'));
    
    $metodosPasada = $pdo->query("
        SELECT 
            metodo_pago,
            COALESCE(SUM(total), 0) as total,
            COUNT(*) as ordenes
        FROM ordenes
        WHERE estado = 'cerrada'
        AND DATE(creada_en) BETWEEN '$inicioSemanaPasada' AND '$finSemanaPasada'
        GROUP BY metodo_pago
        ORDER BY total DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
    
    // Crear mapa para comparación
    $mapaPasada = [];
    foreach ($metodosPasada as $m) {
        $mapaPasada[$m['metodo_pago']] = $m;
    }
    
    // Calcular cambios
    $resultado = [];
    foreach ($metodosActual as $m) {
        $pasada = $mapaPasada[$m['metodo_pago']] ?? ['total' => 0, 'ordenes' => 0];
        $cambio = $pasada['total'] > 0 ? (($m['total'] - $pasada['total']) / $pasada['total']) * 100 : 100;
        
        $resultado[] = array_merge($m, [
            'cambio_porcentaje' => round($cambio, 2),
            'tendencia' => $cambio > 0 ? '↑' : ($cambio < 0 ? '↓' : '→'),
            'ordenes_pasada' => $pasada['ordenes'],
            'total_pasada' => $pasada['total']
        ]);
    }
    
    return $resultado;
}

/**
 * Obtener KPIs clave
 */
function getKeyMetrics($pdo) {
    $hoy = date('Y-m-d');
    $inicioSemana = date('Y-m-d', strtotime('Monday this week'));
    $inicioMes = date('Y-m-01');
    
    // Ticket promedio
    $ticketHoy = $pdo->query("
        SELECT COALESCE(AVG(total), 0) as promedio, COUNT(*) as ordenes
        FROM ordenes
        WHERE estado = 'cerrada' AND DATE(creada_en) = '$hoy'
    ")->fetch(PDO::FETCH_ASSOC);
    
    $ticketSemana = $pdo->query("
        SELECT COALESCE(AVG(total), 0) as promedio, COUNT(*) as ordenes
        FROM ordenes
        WHERE estado = 'cerrada' AND creada_en >= '$inicioSemana'
    ")->fetch(PDO::FETCH_ASSOC);
    
    $ticketMes = $pdo->query("
        SELECT COALESCE(AVG(total), 0) as promedio, COUNT(*) as ordenes
        FROM ordenes
        WHERE estado = 'cerrada' AND creada_en >= '$inicioMes'
    ")->fetch(PDO::FETCH_ASSOC);
    
    // Mesas utilizadas
    $mesasHoy = $pdo->query("
        SELECT COUNT(DISTINCT mesa_id) as count FROM ordenes
        WHERE estado = 'cerrada' AND DATE(creada_en) = '$hoy'
    ")->fetch(PDO::FETCH_ASSOC);
    
    $mesasSemana = $pdo->query("
        SELECT COUNT(DISTINCT mesa_id) as count FROM ordenes
        WHERE estado = 'cerrada' AND creada_en >= '$inicioSemana'
    ")->fetch(PDO::FETCH_ASSOC);
    
    // Tiempo promedio por orden
    $tiempoPromedio = $pdo->query("
        SELECT 
            ROUND(AVG(TIMESTAMPDIFF(MINUTE, creada_en, actualizada_en))) as minutos
        FROM ordenes
        WHERE estado = 'cerrada' 
        AND DATE(creada_en) = '$hoy'
        AND actualizada_en IS NOT NULL
    ")->fetch(PDO::FETCH_ASSOC);
    
    return [
        'ticket_hoy' => round($ticketHoy['promedio'], 2),
        'ticket_semana' => round($ticketSemana['promedio'], 2),
        'ticket_mes' => round($ticketMes['promedio'], 2),
        'ordenes_hoy' => $ticketHoy['ordenes'],
        'ordenes_semana' => $ticketSemana['ordenes'],
        'ordenes_mes' => $ticketMes['ordenes'],
        'mesas_hoy' => $mesasHoy['count'] ?? 0,
        'mesas_semana' => $mesasSemana['count'] ?? 0,
        'tiempo_promedio' => $tiempoPromedio['minutos'] ?? 0
    ];
}

/**
 * Obtener datos para gráfico de horas (esta semana y pasada)
 */
function getHourlyData($pdo) {
    $inicioSemana = date('Y-m-d', strtotime('Monday this week'));
    $inicioSemanaPasada = date('Y-m-d', strtotime('Monday last week'));
    
    return $pdo->query("
        SELECT 
            HOUR(creada_en) as hora,
            SUM(CASE WHEN creada_en >= '$inicioSemana' THEN total ELSE 0 END) as venta_actual,
            SUM(CASE WHEN creada_en >= '$inicioSemanaPasada' AND creada_en < '$inicioSemana' THEN total ELSE 0 END) as venta_pasada,
            COUNT(CASE WHEN creada_en >= '$inicioSemana' THEN 1 END) as ordenes_actual,
            COUNT(CASE WHEN creada_en >= '$inicioSemanaPasada' AND creada_en < '$inicioSemana' THEN 1 END) as ordenes_pasada
        FROM ordenes
        WHERE estado = 'cerrada'
        AND creada_en >= '$inicioSemanaPasada'
        GROUP BY HOUR(creada_en)
        ORDER BY hora ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Obtener recomendaciones basadas en datos
 */
function getInsights($pdo) {
    $insights = [];
    $hoy = date('Y-m-d');
    $inicioSemana = date('Y-m-d', strtotime('Monday this week'));
    
    // Comparativa semanal
    $comparativa = getWeeklyComparison($pdo);
    
    if ($comparativa['cambio_porcentaje'] > 10) {
        $insights[] = [
            'tipo' => 'success',
            'titulo' => '📈 Semana Exitosa',
            'mensaje' => 'Ventas {$comparativa["cambio_porcentaje"]}% superior a la semana pasada',
            'accion' => 'Mantener estrategia actual'
        ];
    } else if ($comparativa['cambio_porcentaje'] < -10) {
        $insights[] = [
            'tipo' => 'warning',
            'titulo' => '📉 Ventas en Decline',
            'mensaje' => "Ventas {$comparativa['cambio_porcentaje']}% inferior a semana pasada",
            'accion' => 'Revisar precios, promociones o eventos especiales'
        ];
    }
    
    // Producto TOP
    $tops = getTopProductsWeek($pdo);
    if (!empty($tops)) {
        $topProducto = $tops[0];
        $insights[] = [
            'tipo' => 'info',
            'titulo' => '⭐ Producto Estrella',
            'mensaje' => "{$topProducto['nombre']} lidera con {$topProducto['cantidad']} unidades",
            'accion' => 'Mantener stock y visibilidad'
        ];
    }
    
    // Hora pico
    $horarios = getHourlyData($pdo);
    usort($horarios, function($a, $b) {
        return $b['venta_actual'] - $a['venta_actual'];
    });
    
    if (!empty($horarios) && $horarios[0]['venta_actual'] > 0) {
        $hora = str_pad($horarios[0]['hora'], 2, '0', STR_PAD_LEFT);
        $insights[] = [
            'tipo' => 'info',
            'titulo' => '🕐 Hora Pico',
            'mensaje' => "Mayor demanda entre las {$hora}:00 - " . str_pad($horarios[0]['hora'] + 1, 2, '0', STR_PAD_LEFT) . ":00",
            'accion' => 'Preparar recursos adicionales en ese horario'
        ];
    }
    
    return $insights;
}
?>
