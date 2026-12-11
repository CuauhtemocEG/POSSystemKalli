
CREATE TABLE `codigos_cancelacion` (
  `id` int NOT NULL AUTO_INCREMENT,
  `codigo` varchar(6) CHARACTER SET utf32 COLLATE utf32_spanish_ci NOT NULL,
  `orden_id` int NOT NULL,
  `producto_id` int NOT NULL,
  `orden_producto_id` int DEFAULT NULL,
  `cantidad_solicitada` int DEFAULT '1',
  `solicitado_por` int NOT NULL,
  `autorizado_por` int DEFAULT NULL,
  `razon` text CHARACTER SET utf32 COLLATE utf32_spanish_ci,
  `usado` tinyint(1) DEFAULT '0',
  `fecha_creacion` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_expiracion` timestamp NOT NULL DEFAULT '0000-00-00 00:00:00',
  `fecha_autorizacion` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_codigo` (`codigo`),
  KEY `idx_usado_expiracion` (`usado`,`fecha_expiracion`),
  KEY `idx_orden_producto_id` (`orden_producto_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf32 COLLATE=utf32_spanish_ci;
CREATE TABLE `configuracion` (
  `id` int NOT NULL AUTO_INCREMENT,
  `clave` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `valor` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `tipo` enum('string','integer','boolean','json') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'string',
  `descripcion` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `creado_en` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `actualizado_en` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `clave` (`clave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `historial_ordenes` (
  `id` int NOT NULL AUTO_INCREMENT,
  `orden_id` int NOT NULL,
  `accion` varchar(50) CHARACTER SET utf32 COLLATE utf32_spanish_ci NOT NULL,
  `detalle` text CHARACTER SET utf32 COLLATE utf32_spanish_ci,
  `usuario_id` int DEFAULT NULL,
  `fecha_accion` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_order_id` (`orden_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf32 COLLATE=utf32_spanish_ci;
CREATE TABLE `mesas` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre` varchar(50) CHARACTER SET utf32 COLLATE utf32_spanish_ci NOT NULL,
  `estado` varchar(20) CHARACTER SET utf32 COLLATE utf32_spanish_ci DEFAULT 'abierta',
  `aplicar_promociones` tinyint(1) DEFAULT '1' COMMENT 'Si esta mesa aplica promociones activas',
  `es_para_llevar` tinyint(1) DEFAULT '0' COMMENT 'Si es mesa para llevar (no aplica promos)',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf32 COLLATE=utf32_spanish_ci;
CREATE TABLE `notificaciones_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `destino` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Número de teléfono o email destino',
  `mensaje` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Contenido del mensaje enviado',
  `tipo` enum('SMS','EMAIL_FALLBACK','SMS_PRUEBA','EMAIL_PIN','EMAIL_PRUEBA') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Tipo de notificación',
  `estado` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Estado del envío (EXITOSO, ERROR, etc.)',
  `fecha_envio` timestamp NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Fecha y hora del envío',
  PRIMARY KEY (`id`),
  KEY `idx_destino` (`destino`),
  KEY `idx_fecha` (`fecha_envio`),
  KEY `idx_tipo` (`tipo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `orden_producto_variedades` (
  `id` int NOT NULL AUTO_INCREMENT,
  `orden_id` int NOT NULL,
  `producto_id` int NOT NULL,
  `item_index` int NOT NULL COMMENT 'Índice del producto en la orden (para múltiples del mismo producto)',
  `grupo_id` int DEFAULT NULL COMMENT 'Puede ser NULL si se borra el grupo',
  `opcion_id` int DEFAULT NULL COMMENT 'Puede ser NULL si se borra la opción',
  `grupo_nombre` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Guardamos el nombre por si se borra el grupo',
  `opcion_nombre` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Guardamos el nombre por si se borra la opción',
  `precio_adicional` decimal(10,2) DEFAULT '0.00',
  `fecha_creacion` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `grupo_id` (`grupo_id`),
  KEY `opcion_id` (`opcion_id`),
  KEY `idx_orden` (`orden_id`),
  KEY `idx_producto` (`producto_id`),
  KEY `idx_orden_producto` (`orden_id`,`producto_id`,`item_index`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Variedades seleccionadas en cada producto de una orden';
CREATE TABLE `orden_productos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `orden_id` int NOT NULL,
  `producto_id` int NOT NULL,
  `item_index` int DEFAULT '1' COMMENT 'Índice para diferenciar múltiples instancias del mismo producto',
  `agregado_por_usuario_id` int DEFAULT NULL,
  `cantidad` int NOT NULL DEFAULT '1',
  `estado` varchar(20) CHARACTER SET utf32 COLLATE utf32_spanish_ci DEFAULT 'pendiente',
  `preparado` int NOT NULL DEFAULT '0',
  `preparado_por_usuario_id` int DEFAULT NULL,
  `cancelado` int NOT NULL DEFAULT '0',
  `cancelado_por_usuario_id` int DEFAULT NULL,
  `pendiente_cancelacion` int DEFAULT '0',
  `confirmado` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Indica si el producto ha sido confirmado para enviar a cocina/bar',
  `nota_adicional` varchar(200) CHARACTER SET utf32 COLLATE utf32_spanish_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `orden_id` (`orden_id`),
  KEY `producto_id` (`producto_id`),
  KEY `agregado_por_usuario_id` (`agregado_por_usuario_id`),
  KEY `preparado_por_usuario_id` (`preparado_por_usuario_id`),
  KEY `cancelado_por_usuario_id` (`cancelado_por_usuario_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf32 COLLATE=utf32_spanish_ci;
CREATE TABLE `ordenes` (
  `id` int NOT NULL AUTO_INCREMENT,
  `codigo` varchar(32) CHARACTER SET utf32 COLLATE utf32_spanish_ci DEFAULT NULL,
  `mesa_id` int NOT NULL,
  `usuario_id` int DEFAULT NULL,
  `cerrada_por_usuario_id` int DEFAULT NULL,
  `estado` varchar(20) CHARACTER SET utf32 COLLATE utf32_spanish_ci DEFAULT 'abierta',
  `total` decimal(10,2) DEFAULT '0.00',
  `subtotal` decimal(10,2) DEFAULT '0.00' COMMENT 'Subtotal antes de descuentos/promociones',
  `metodo_pago` enum('efectivo','debito','credito','transferencia') CHARACTER SET utf32 COLLATE utf32_spanish_ci DEFAULT 'efectivo',
  `creada_en` datetime DEFAULT CURRENT_TIMESTAMP,
  `cerrada_en` timestamp NULL DEFAULT NULL,
  `dinero_recibido` decimal(10,2) DEFAULT NULL COMMENT 'Dinero recibido cuando el pago es en efectivo',
  `cambio` decimal(10,2) DEFAULT NULL COMMENT 'Cambio entregado cuando el pago es en efectivo',
  `aplicar_descuento_porcentaje` tinyint(1) DEFAULT '0' COMMENT 'Activar descuento % manual en esta orden',
  `descuento_porcentaje_valor` decimal(5,2) DEFAULT '0.00' COMMENT 'Porcentaje de descuento manual aplicado (0-100)',
  `es_personal` tinyint(1) DEFAULT '0' COMMENT 'Indica si debe aplicar promociones de descuento personal',
  `numero_personas` smallint unsigned DEFAULT NULL COMMENT 'Comensales en la orden',
  `division_cuenta` tinyint(1) DEFAULT '0' COMMENT '1 si la cuenta se dividió',
  `numero_divisiones` int DEFAULT '1' COMMENT 'En cuántas partes se dividió',
  `estado_division` enum('sin_division','pendiente','parcial','completada') CHARACTER SET utf32 COLLATE utf32_spanish_ci DEFAULT 'sin_division' COMMENT 'Estado del pago dividido',
  PRIMARY KEY (`id`),
  UNIQUE KEY `codigo` (`codigo`),
  KEY `mesa_id` (`mesa_id`),
  KEY `usuario_id` (`usuario_id`),
  KEY `cerrada_por_usuario_id` (`cerrada_por_usuario_id`),
  KEY `idx_metodo_pago` (`metodo_pago`),
  KEY `idx_ordenes_descuento_manual` (`aplicar_descuento_porcentaje`)
) ENGINE=InnoDB DEFAULT CHARSET=utf32 COLLATE=utf32_spanish_ci;
CREATE TABLE `pagos_parciales` (
  `id` int NOT NULL AUTO_INCREMENT,
  `orden_id` int NOT NULL,
  `numero_pago` int NOT NULL COMMENT 'Número secuencial del pago (1, 2, 3...)',
  `monto` decimal(10,2) NOT NULL COMMENT 'Monto de este pago parcial',
  `metodo_pago` enum('efectivo','debito','credito','transferencia') CHARACTER SET utf32 COLLATE utf32_spanish_ci DEFAULT 'efectivo',
  `dinero_recibido` decimal(10,2) DEFAULT NULL COMMENT 'Solo para efectivo',
  `cambio` decimal(10,2) DEFAULT NULL COMMENT 'Solo para efectivo',
  `usuario_id` int DEFAULT NULL COMMENT 'Usuario que procesó el pago',
  `pagado_en` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `notas` text CHARACTER SET utf32 COLLATE utf32_spanish_ci,
  PRIMARY KEY (`id`),
  KEY `usuario_id` (`usuario_id`),
  KEY `idx_orden` (`orden_id`),
  KEY `idx_fecha` (`pagado_en`)
) ENGINE=InnoDB DEFAULT CHARSET=utf32 COLLATE=utf32_spanish_ci COMMENT='Registra pagos parciales para división de cuentas';
CREATE TABLE `producto_variedad_grupos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `producto_id` int NOT NULL,
  `nombre` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Nombre del grupo (Ej: Salsa, Ingrediente)',
  `obligatorio` tinyint(1) DEFAULT '1' COMMENT '1 = Debe elegir una opción, 0 = Opcional',
  `orden` int DEFAULT '0' COMMENT 'Orden de visualización',
  `activo` tinyint(1) DEFAULT '1',
  `fecha_creacion` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_producto` (`producto_id`),
  KEY `idx_activo` (`activo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Grupos de variedades de productos (Ej: Salsa, Ingrediente)';
CREATE TABLE `producto_variedad_opciones` (
  `id` int NOT NULL AUTO_INCREMENT,
  `grupo_id` int NOT NULL,
  `nombre` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Nombre de la opción (Ej: Roja, Verde)',
  `precio_adicional` decimal(10,2) DEFAULT '0.00' COMMENT 'Precio extra por esta opción',
  `orden` int DEFAULT '0' COMMENT 'Orden de visualización',
  `activo` tinyint(1) DEFAULT '1',
  `fecha_creacion` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_grupo` (`grupo_id`),
  KEY `idx_activo` (`activo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Opciones de cada grupo de variedad';
CREATE TABLE `productos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) CHARACTER SET utf32 COLLATE utf32_spanish_ci NOT NULL,
  `precio` decimal(10,2) NOT NULL,
  `descripcion` text CHARACTER SET utf32 COLLATE utf32_spanish_ci,
  `imagen` varchar(255) CHARACTER SET utf32 COLLATE utf32_spanish_ci DEFAULT NULL,
  `categoria` varchar(50) CHARACTER SET utf32 COLLATE utf32_spanish_ci NOT NULL DEFAULT 'comidas',
  `type` int NOT NULL,
  `tiene_variedades` tinyint(1) DEFAULT '0' COMMENT '1 = Producto con variedades, 0 = Producto simple',
  PRIMARY KEY (`id`),
  KEY `fk_type` (`type`),
  KEY `idx_tiene_variedades` (`tiene_variedades`)
) ENGINE=InnoDB DEFAULT CHARSET=utf32 COLLATE=utf32_spanish_ci;
CREATE TABLE `promocion_categorias` (
  `id` int NOT NULL AUTO_INCREMENT,
  `promocion_id` int NOT NULL,
  `categoria` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_promo_cat` (`promocion_id`,`categoria`),
  KEY `idx_promocion` (`promocion_id`),
  KEY `idx_categoria` (`categoria`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `promocion_productos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `promocion_id` int NOT NULL,
  `producto_id` int NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_promo_prod` (`promocion_id`,`producto_id`),
  KEY `idx_promocion` (`promocion_id`),
  KEY `idx_producto` (`producto_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `promociones` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `descripcion` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `tipo` enum('2x1','3x2','descuento_porcentaje','descuento_fijo','descuento_personal') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `valor` decimal(10,2) DEFAULT NULL,
  `aplica_a` enum('productos','categorias','todos') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'productos',
  `activa` tinyint(1) DEFAULT '1',
  `fecha_inicio` datetime DEFAULT NULL,
  `fecha_fin` datetime DEFAULT NULL,
  `dias_activos` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `hora_inicio` time DEFAULT NULL,
  `hora_fin` time DEFAULT NULL,
  `prioridad` int DEFAULT '0',
  `aplicar_mayor_valor` tinyint(1) DEFAULT '1',
  `minimo_productos` int DEFAULT '2',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_activa` (`activa`),
  KEY `idx_tipo` (`tipo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `promociones_aplicadas` (
  `id` int NOT NULL AUTO_INCREMENT,
  `orden_id` int NOT NULL,
  `promocion_id` int NOT NULL,
  `descuento_aplicado` decimal(10,2) NOT NULL,
  `productos_afectados` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `aplicado_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_orden` (`orden_id`),
  KEY `idx_promocion` (`promocion_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `roles` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `descripcion` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `permisos` json DEFAULT NULL,
  `creado_en` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `sesiones` (
  `id` int NOT NULL AUTO_INCREMENT,
  `usuario_id` int NOT NULL,
  `token_jti` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `expires_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `revocado` tinyint(1) DEFAULT '0',
  `creado_en` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_jti` (`token_jti`),
  KEY `usuario_id` (`usuario_id`),
  KEY `expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `type` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE `usuarios` (
  `id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `password_hash` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `nombre_completo` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `rol_id` int NOT NULL,
  `activo` tinyint(1) DEFAULT '1',
  `ultimo_login` timestamp NULL DEFAULT NULL,
  `token_reset` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `token_reset_expira` timestamp NULL DEFAULT NULL,
  `creado_en` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `actualizado_en` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`),
  KEY `rol_id` (`rol_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


