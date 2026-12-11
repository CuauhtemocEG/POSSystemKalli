-- ============================================================
-- Datos iniciales de la BD de cada restaurante nuevo (SaaS).
-- Se ejecuta después de tenant_schema.sql. El usuario administrador
-- y los datos del negocio los inserta src/Saas/Provisioner.php.
-- ============================================================

INSERT INTO roles (id, nombre, descripcion, permisos) VALUES
 (1, 'administrador', 'Acceso total al sistema',
  '{"bar": ["ver", "marcar_preparado"], "mesas": ["crear", "editar", "eliminar", "ver"], "cocina": ["ver", "marcar_preparado"], "ordenes": ["crear", "editar", "eliminar", "ver", "cerrar"], "reportes": ["ver", "exportar"], "usuarios": ["crear", "editar", "eliminar", "ver"], "productos": ["crear", "editar", "eliminar", "ver"], "desayunos": ["ver", "marcar_preparado"], "promociones": ["crear", "editar", "eliminar", "ver"], "configuracion": ["ver", "editar"]}'),
 (2, 'mesero', 'Toma órdenes y atiende mesas',
  '{"mesas": ["ver", "editar"], "ordenes": ["crear", "editar", "ver", "cerrar"], "productos": ["ver"]}'),
 (3, 'cocinero', 'Comandera de cocina',
  '{"cocina": ["ver", "marcar_preparado"], "ordenes": ["ver"]}'),
 (4, 'bartender', 'Comandera de bar',
  '{"bar": ["ver", "marcar_preparado"], "ordenes": ["ver"]}'),
 (5, 'cajero', 'Cobro y cierre de cuentas',
  '{"ordenes": ["ver", "cerrar"], "reportes": ["ver"], "productos": ["crear", "editar", "eliminar", "ver"]}');

INSERT INTO type (nombre) VALUES
 ('Entradas'), ('Platos fuertes'), ('Bebidas Frías'), ('Bebidas Calientes'), ('Postres'), ('Extras');

INSERT INTO configuracion (clave, valor, tipo, descripcion) VALUES
 ('empresa_direccion', '', 'string', 'Dirección del negocio'),
 ('empresa_telefono', '', 'string', 'Teléfono del negocio'),
 ('empresa_rfc', '', 'string', 'RFC del negocio'),
 ('admin_email_1', '', 'string', 'Correo para avisos'),
 ('admin_email_2', '', 'string', 'Correo alterno para avisos'),
 ('notificaciones_habilitadas', '0', 'boolean', 'Enviar avisos por correo'),
 ('usar_modo_prueba', '0', 'boolean', 'Modo de prueba de correo'),
 ('smtp_host', '', 'string', 'Servidor SMTP'),
 ('smtp_port', '465', 'string', 'Puerto SMTP'),
 ('smtp_username', '', 'string', 'Usuario SMTP'),
 ('smtp_password', '', 'string', 'Contraseña SMTP'),
 ('use_smtp', '0', 'boolean', 'Usar SMTP'),
 ('email_from', '', 'string', 'Remitente'),
 ('email_from_name', '', 'string', 'Nombre del remitente'),
 ('email_habilitado', '0', 'boolean', 'Correo habilitado'),
 ('email_pin_expiracion', '600', 'integer', 'Segundos de vigencia del PIN'),
 ('impresion_automatica', '0', 'string', 'Imprimir al cerrar cuenta'),
 ('metodo_impresion', 'local', 'string', 'Método de impresión'),
 ('nombre_impresora', '', 'string', 'Nombre de la impresora'),
 ('ip_impresora', '', 'string', 'IP de la impresora'),
 ('puerto_impresora', '9100', 'string', 'Puerto de la impresora'),
 ('ancho_papel', '80', 'string', 'Ancho del papel (mm)'),
 ('copias_ticket', '1', 'string', 'Copias por ticket'),
 ('corte_automatico', '1', 'string', 'Corte automático'),
 ('logo_activado', '0', 'string', 'Imprimir logo'),
 ('logo_imagen', '', 'string', 'Archivo del logo'),
 ('logo_tamaño', 'grande', 'string', 'Tamaño del logo');
