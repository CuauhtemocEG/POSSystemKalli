<?php
// Nota: auth-check.php y conexion.php ya están incluidos en index.php
// $pdo ya está disponible desde index.php

if (!hasPermission('ordenes', 'crear') && !hasPermission('ordenes', 'ver')) {
    header('Location: index.php?page=error-403');
    exit;
}

$userInfo = getUserInfo();
$esAdministrador = ($userInfo['rol'] === 'administrador');
$puedeAutorizarCancelacion = \POS\Orders\Cancellations::canAuthorize();
$mesa_id = intval($_GET['id'] ?? 0);

if ($mesa_id <= 0) {
    header('Location: index.php?page=mesas&error=mesa_invalida');
    exit;
}

$mesa = $pdo->query("SELECT * FROM mesas WHERE id=$mesa_id")->fetch();

// Validar que la mesa exista
if (!$mesa) {
    header('Location: index.php?page=mesas&error=mesa_no_encontrada');
    exit;
}

// Obtener orden con información del mesero y configuración de descuentos
$stmtOrden = $pdo->prepare("
    SELECT o.*, u.nombre_completo as mesero_nombre
    FROM ordenes o
    LEFT JOIN usuarios u ON o.usuario_id = u.id
    WHERE o.mesa_id = ? AND o.estado = 'abierta'
");
$stmtOrden->execute([$mesa_id]);
$orden = $stmtOrden->fetch();
$orden_id = $orden ? $orden['id'] : 0;
$mesero_nombre = 'Sin asignar';
if ($orden && !empty($orden['mesero_nombre'])) {
    $mesero_nombre = trim($orden['mesero_nombre']);
}

// Configuración de descuentos de la orden
$es_personal = $orden ? ($orden['es_personal'] ?? 0) : 0;
$aplicar_descuento_porcentaje = $orden ? ($orden['aplicar_descuento_porcentaje'] ?? 0) : 0;
$descuento_porcentaje_valor = $orden ? ($orden['descuento_porcentaje_valor'] ?? 0) : 0;

// Obtener configuración de impresión térmica
include_once 'includes/ConfiguracionSistema.php';
$config = new ConfiguracionSistema($pdo);
$config_impresion = $config->obtenerTodasConfiguraciones();
$impresion_automatica = ($config_impresion['impresion_automatica'] ?? '0') == '1';
$impresora_configurada = !empty($config_impresion['nombre_impresora'] ?? '');

// Contexto del encabezado
$orden_codigo = $orden['codigo'] ?? '';
$orden_personas = (int)($orden['numero_personas'] ?? 0);
$orden_inicio = $orden ? strtotime($orden['creada_en'] ?? 'now') : time();
$puedeDescuentos = $esAdministrador || $userInfo['rol'] === 'cajero' || hasPermission('ordenes', 'editar');
?>

<link rel="stylesheet" href="<?= asset('css/pos-mesa.css') ?>">

<!-- POS de mesa: orden (izquierda) + catálogo (derecha) -->
<div class="kiosk-container">

    <?php if ($orden): ?>
        <div class="kiosk-content">
            <div class="kiosk-pos-grid">

                <!-- Orden actual -->
                <section class="kiosk-panel pos-order" aria-label="Orden actual">
                    <header class="pos-head">
                        <a href="index.php?page=mesas" class="pos-back" title="Volver a mesas" aria-label="Volver a mesas"><i class="bi bi-arrow-left"></i></a>
                        <div class="pos-head-main">
                            <h1 class="pos-title"><?= htmlspecialchars($mesa['nombre']) ?></h1>
                            <div class="pos-meta">
                                <?php if ($orden_codigo !== ''): ?><span><i class="bi bi-receipt"></i><code>#<?= htmlspecialchars($orden_codigo) ?></code></span><?php endif; ?>
                                <?php if ($mesero_nombre !== 'Sin asignar'): ?><span><i class="bi bi-person"></i><?= htmlspecialchars($mesero_nombre) ?></span><?php endif; ?>
                                <?php if ($orden_personas > 0): ?><span><i class="bi bi-people"></i><?= $orden_personas ?> <?= $orden_personas === 1 ? 'persona' : 'personas' ?></span><?php endif; ?>
                                <span class="pos-timer" id="pos-timer" data-inicio="<?= (int)$orden_inicio ?>" data-ahora="<?= time() ?>"><i class="bi bi-clock"></i><span>—</span></span>
                            </div>
                        </div>
                        <div class="pos-count"><b id="pos-items-count">—</b>productos</div>
                    </header>

                    <div class="kiosk-panel-content">
                        <div class="relative flex-1 min-h-0">
                            <div class="scroll-fade-top"></div>
                            <div id="orden-lista" class="orden-scroll-area">
                                <div class="pos-lines">
                                    <div class="pos-skel" style="height:72px"></div>
                                    <div class="pos-skel" style="height:72px"></div>
                                    <div class="pos-skel" style="height:72px"></div>
                                </div>
                            </div>
                            <div class="scroll-fade-bottom"></div>
                        </div>

                        <div class="kiosk-totales-section">
                            <?php if ($puedeDescuentos): ?>
                            <div class="pos-disc">
                                <button type="button" class="pos-disc-toggle" onclick="toggleDescuentosAccordion()" aria-controls="descuentos-content">
                                    <span><i class="bi bi-tags"></i> Promociones y descuentos</span>
                                    <span class="pos-disc-badges" id="pos-disc-badges"></span>
                                    <i id="accordion-icon" class="bi bi-chevron-down"></i>
                                </button>
                                <div id="descuentos-content" class="pos-disc-body" style="max-height: 0;">
                                    <div class="pos-disc-list">
                                        <label class="pos-opt">
                                            <span class="pos-opt-text"><span><i class="bi bi-gift"></i>Promociones</span>
                                                <small><?= ($mesa['es_para_llevar'] ?? 0) ? 'Orden para llevar: promociones desactivadas' : 'Aplicar las promociones vigentes a esta mesa' ?></small></span>
                                            <span class="pos-switch">
                                                <input type="checkbox" id="aplicarPromociones" <?= ($mesa['aplicar_promociones'] ?? 1) ? 'checked' : '' ?> data-mesa-id="<?= $mesa_id ?>">
                                                <span></span>
                                            </span>
                                        </label>
                                        <label class="pos-opt">
                                            <span class="pos-opt-text"><span><i class="bi bi-person-badge"></i>Consumo de personal</span>
                                                <small>Aplica el descuento para empleados</small></span>
                                            <span class="pos-switch">
                                                <input type="checkbox" id="esPersonal" <?= $es_personal ? 'checked' : '' ?>>
                                                <span></span>
                                            </span>
                                        </label>
                                        <label class="pos-opt">
                                            <span class="pos-opt-text"><span><i class="bi bi-percent"></i>Descuento manual</span>
                                                <small>Porcentaje sobre el subtotal</small></span>
                                            <span class="pos-opt-ctrl">
                                                <input type="number" id="porcentajeDescuento" class="pos-pct" min="0" max="100" step="0.5"
                                                       value="<?= number_format($descuento_porcentaje_valor, 1, '.', '') ?>" placeholder="%" aria-label="Porcentaje de descuento"
                                                       <?= !$aplicar_descuento_porcentaje ? 'disabled' : '' ?>>
                                                <span class="pos-switch">
                                                    <input type="checkbox" id="aplicarDescuentoPorcentaje" <?= $aplicar_descuento_porcentaje ? 'checked' : '' ?> data-orden-id="<?= $orden_id ?>">
                                                    <span></span>
                                                </span>
                                            </span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <div id="orden-totales" class="pos-totals">
                                <div class="pos-skel" style="height:56px"></div>
                            </div>
                        </div>

                        <div class="kiosk-actions-section">
                            <form method="post" action="controllers/cerrar_orden.php" id="cerrar-orden-form">
                                <input type="hidden" name="orden_id" value="<?= $orden['id'] ?>">
                                <input type="hidden" name="mesa_id" value="<?= $mesa_id ?>">
                                <button type="submit" class="pos-pay">
                                    <span><i class="bi bi-cash-coin"></i>Cobrar y cerrar</span>
                                    <b id="pos-pay-total">$0.00</b>
                                </button>
                            </form>

                            <div class="pos-actions-row">
                                <?php if ($impresora_configurada): ?>
                                <button type="button" class="ui-btn" onclick="imprimirTicketTermico(<?= $orden_id ?>)">
                                    <i class="bi bi-printer"></i>Imprimir cuenta
                                </button>
                                <?php else: ?>
                                <a href="index.php?page=configuracion&tab=impresoras" class="ui-btn">
                                    <i class="bi bi-printer"></i>Configurar impresora
                                </a>
                                <?php endif; ?>
                                <?php if ($puedeAutorizarCancelacion): ?>
                                <button type="button" id="cancelar_orden" class="ui-btn ui-btn--danger">
                                    <i class="bi bi-x-octagon"></i>Cancelar orden
                                </button>
                                <?php endif; ?>
                            </div>

                            <?php if ($impresora_configurada && !$impresion_automatica): ?>
                            <a href="index.php?page=configuracion&tab=impresoras" class="pos-hint"><i class="bi bi-gear"></i> Activar impresión automática</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>

                <!-- Catálogo -->
                <section class="kiosk-panel pos-catalog" aria-label="Catálogo de productos">
                    <div class="kiosk-panel-content">
                        <div class="kiosk-filters-section">
                            <label class="pos-search">
                                <i class="bi bi-search"></i>
                                <input type="search" id="buscador" placeholder="Buscar producto…" autocomplete="off" aria-label="Buscar producto">
                            </label>
                            <div id="categorias" class="pos-cats" role="tablist" aria-label="Categorías"></div>
                        </div>

                        <div class="relative flex-1 min-h-0">
                            <div class="scroll-fade-top"></div>
                            <div class="catalogo-scroll-area">
                                <div id="productos" class="kiosk-products-grid">
                                    <?php for ($i = 0; $i < 8; $i++): ?><div class="pos-skel" style="aspect-ratio: 4 / 4.2"></div><?php endfor; ?>
                                </div>
                            </div>
                            <div class="scroll-fade-bottom"></div>
                        </div>
                    </div>
                </section>

            </div>
        </div>
    <?php else: ?>
        <!-- 📭 Estado sin Orden -->
        <div class="kiosk-content">
            <div class="kiosk-no-order">
                <?php
                $promosVigentes = (new POS\Floor\FloorStatus($pdo))->activePromotions();
                $abrirMesa = [
                    'mesaId'        => (int)$mesa_id,
                    'mesaNombre'    => $mesa['nombre'] ?? 'Mesa',
                    'paraLlevar'    => (bool)($mesa['es_para_llevar'] ?? 0),
                    'promosActivas' => (bool)($mesa['aplicar_promociones'] ?? 1) && !($mesa['es_para_llevar'] ?? 0),
                    'promociones'   => $promosVigentes,
                ];
                ?>
                <!-- Selector "¿Cuántas personas?" (js/abrir-mesa.js), igual que en la vista de Mesas -->
                <div id="abrir-mesa-inline" style="width:100%;max-width:460px"></div>
                <link rel="stylesheet" href="<?= asset('css/abrir-mesa.css') ?>">
                <script src="<?= versioned('js/abrir-mesa.js') ?>"></script>
                <script>
                    AbrirMesa.mount(document.getElementById('abrir-mesa-inline'), <?= json_encode($abrirMesa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>);
                </script>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
    const mesaId = <?= $mesa_id ?>;
    const ordenId = <?= $orden_id ?>;

    // Abrir orden: ver js/abrir-mesa.js (selector de personas)
    const esAdministrador = <?= $esAdministrador ? 'true' : 'false' ?>;
    const puedeAutorizarCancelacion = <?= $puedeAutorizarCancelacion ? 'true' : 'false' ?>;
    const posMesaNombre = <?= json_encode($mesa['nombre'] ?? 'Mesa', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const posPersonas = <?= (int)($orden_personas ?? 0) ?>;
    const puedeAnularPagos = <?= in_array($userInfo['rol'], ['administrador', 'cajero'], true) ? 'true' : 'false' ?>;

    // Variables para división de cuentas
    let divisionCuenta = false;
    let numeroDivisiones = 1;
    let pagoActual = 1;
    let totalOrden = 0;
    let totalPagado = 0;
    let pagosRealizados = [];

    /** 🔹 Función para actualizar descuento por porcentaje */
    function actualizarDescuentoPorcentaje(aplicar, porcentaje) {
        if (!ordenId) {
            console.error('No hay orden activa');
            return;
        }
        
        console.log('💰 Actualizando descuento %:', aplicar ? `${porcentaje}%` : 'Desactivado');
        
        const formData = new FormData();
        formData.append('orden_id', ordenId);
        formData.append('aplicar', aplicar);
        formData.append('porcentaje', porcentaje);
        
        fetch('controllers/actualizar_descuento_porcentaje.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Toast de confirmación
                const toast = Swal.mixin({
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 2000,
                    timerProgressBar: true
                });
                
                toast.fire({
                    icon: 'success',
                    title: aplicar ? `💰 Descuento ${porcentaje}% activado` : '🚫 Descuento desactivado',
                    background: 'rgb(var(--k-800))',
                    color: '#ffffff'
                });
                
                // Recargar orden para mostrar totales actualizados
                cargarOrden();
            } else {
                throw new Error(data.message || 'Error al actualizar descuento');
            }
        })
        .catch(error => {
            console.error('❌ Error al actualizar descuento:', error);
            
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: error.message || 'No se pudo actualizar el descuento',
                background: 'rgb(var(--k-800))',
                color: '#ffffff'
            });
            
            // Revertir cambios en UI
            const cb = document.getElementById('aplicarDescuentoPorcentaje');
            const input = document.getElementById('porcentajeDescuento');
            if (cb) cb.checked = false;
            if (input) {
                input.disabled = true;
                input.value = 0;
            }
        });
    }

    /** 🔹 Funciones globales para manejo de efectivo y cambio */
    function toggleEfectivoFields() {
        const sel = document.querySelector('input[name="metodo_pago"]:checked');
        const efectivo = !!sel && sel.value === 'efectivo';
        const campos = document.getElementById('efectivo-fields');
        if (!campos) return;
        campos.hidden = !efectivo;

        const dinero = document.getElementById('dinero-recibido');
        if (efectivo) {
            if (dinero && !posTactil()) setTimeout(function() { dinero.focus(); }, 60);
        } else {
            if (dinero) dinero.value = '';
            document.getElementById('cambio-display').hidden = true;
            document.getElementById('cambio-error').hidden = true;
        }
    }

    function calcularCambio(total) {
        const dinero = document.getElementById('dinero-recibido');
        const display = document.getElementById('cambio-display');
        const error = document.getElementById('cambio-error');
        const amount = document.getElementById('cambio-amount');
        if (!dinero || !display || !error) return;

        const recibido = parseFloat(dinero.value) || 0;
        if (recibido <= 0 || !(total > 0)) {
            display.hidden = true;
            error.hidden = true;
            return;
        }
        if (recibido < total - 0.005) {
            display.hidden = true;
            error.hidden = false;
            error.innerHTML = '<span>Faltan</span><b>' + posMoney(total - recibido) + '</b>';
        } else {
            const cambio = recibido - total;
            error.hidden = true;
            display.hidden = false;
            amount.textContent = cambio < 0.005 ? 'Pago exacto' : posMoney(cambio);
        }
    }

    // Verificar mensajes de impresión automática
    document.addEventListener('DOMContentLoaded', function() {
        const urlParams = new URLSearchParams(window.location.search);
        
        if (urlParams.get('impresion_exitosa') === '1') {
            const mensaje = urlParams.get('mensaje') || 'Ticket impreso correctamente';
            Swal.fire({
                icon: 'success',
                title: '¡Impresión Exitosa!',
                text: mensaje,
                confirmButtonColor: '#16a34a'
            });
            
            // Limpiar URL
            window.history.replaceState({}, document.title, window.location.pathname + '?id=' + mesaId);
        }
        
        if (urlParams.get('impresion_error') === '1') {
            const mensaje = urlParams.get('mensaje') || 'Error al imprimir ticket';
            Swal.fire({
                icon: 'error',
                title: 'Error de Impresión',
                text: mensaje,
                confirmButtonColor: '#dc2626'
            });
            
            // Limpiar URL
            window.history.replaceState({}, document.title, window.location.pathname + '?id=' + mesaId);
        }
    });

    /** 🔹 Utilidades de presentación del POS */
    const posEsc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const posMoney = (n) => '$' + Number(n || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const posIniciales = (nombre) => String(nombre || '?').split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase();

    function posModsHtml(item) {
        let html = '';
        if (item.variedades && item.variedades.length) {
            html += '<div class="pos-mods">' + item.variedades.map(function(v) {
                return '<span class="pos-mod"><b>' + posEsc(v.grupo_nombre) + ':</b> ' + posEsc(v.opcion_nombre) +
                    (Number(v.precio_adicional) > 0 ? ' <em>+' + posMoney(v.precio_adicional) + '</em>' : '') + '</span>';
            }).join('') + '</div>';
        }
        if (item.nota_adicional && item.nota_adicional.trim() !== '') {
            html += '<div class="pos-note"><i class="bi bi-sticky"></i><span>' + posEsc(item.nota_adicional) + '</span></div>';
        }
        return html;
    }

    // Tiempo con la mesa abierta (umbrales de la vista de Mesas)
    (function iniciarTimerMesa() {
        const el = document.getElementById('pos-timer');
        if (!el) return;
        const desfase = Date.now() / 1000 - Number(el.dataset.ahora);
        const inicio = Number(el.dataset.inicio);
        const warn = <?= (int)(defined('MESAS_WARN_MINUTES') ? MESAS_WARN_MINUTES : 45) ?>;
        const late = <?= (int)(defined('MESAS_LATE_MINUTES') ? MESAS_LATE_MINUTES : 90) ?>;
        const pintar = function() {
            const min = Math.max(0, Math.floor((Date.now() / 1000 - desfase - inicio) / 60));
            el.querySelector('span').textContent = min < 60 ? min + ' min' : Math.floor(min / 60) + ' h ' + String(min % 60).padStart(2, '0') + ' min';
            el.classList.toggle('is-warn', min >= warn && min < late);
            el.classList.toggle('is-late', min >= late);
        };
        pintar();
        setInterval(pintar, 30000);
    })();

    /** 🔹 Cargar Categorías */
    function cargarCategorias() {
        // Anti-caché: siempre obtener categorías frescas
        fetch('controllers/categorias.php?_=' + Date.now(), {
            cache: 'no-store',
            headers: {
                'Cache-Control': 'no-cache, no-store, must-revalidate',
                'Pragma': 'no-cache'
            }
        })
            .then(function(r) {
                return r.json();
            })
            .then(function(data) {
                let html = '<button type="button" class="category-btn active" role="tab" aria-selected="true" data-cat="0">Todos</button>';
                data.forEach(function(cat) {
                    html += '<button type="button" class="category-btn" role="tab" aria-selected="false" data-cat="' + cat.id + '">' + posEsc(cat.nombre) + '</button>';
                });
                document.getElementById('categorias').innerHTML = html;

                // Aplicar eventos a los botones
                document.querySelectorAll('.category-btn').forEach(function(btn) {
                    btn.onclick = function() {
                        // Remover la clase active de todos los botones
                        document.querySelectorAll('.category-btn').forEach(function(b) {
                            b.classList.remove('active');
                            b.setAttribute('aria-selected', 'false');
                        });

                        // Agregar la clase active al botón clickeado
                        this.classList.add('active');
                        this.setAttribute('aria-selected', 'true');

                        // Cargar productos de la categoría seleccionada
                        cargarProductos(this.getAttribute('data-cat'), document.getElementById('buscador').value);
                    };
                });
            });
    }

    /** 🔹 Cargar Productos */
    function cargarProductos(cat_id, q) {
        if (cat_id === undefined) cat_id = 0;
        if (q === undefined) q = '';

        // Anti-caché: siempre obtener productos frescos
        fetch('controllers/buscar_productos.php?cat_id=' + cat_id + '&q=' + encodeURIComponent(q) + '&_=' + Date.now(), {
            cache: 'no-store',
            headers: {
                'Cache-Control': 'no-cache, no-store, must-revalidate',
                'Pragma': 'no-cache'
            }
        })
            .then(function(r) {
                return r.json();
            })
            .then(function(data) {
                let html = '';
                data.forEach(function(prod) {
                    const imageUrl = prod.imagen ? './assets/img/' + encodeURI(prod.imagen) : null;
                    const nombre = posEsc(prod.nombre);
                    html += '<button type="button" class="product-card" onclick="agregarProductoMesa(' + Number(prod.id) + ')" title="Agregar ' + nombre + '">' +
                        '<span class="pos-prod-img">' +
                            (imageUrl
                                ? '<img src="' + imageUrl + '" alt="" loading="lazy" onerror="this.remove()">'
                                : '') +
                            '<span class="pos-prod-ph" aria-hidden="true">' + posEsc(posIniciales(prod.nombre)) + '</span>' +
                            (Number(prod.tiene_variedades) ? '<span class="pos-prod-tag">Opciones</span>' : '') +
                        '</span>' +
                        '<span class="pos-prod-body">' +
                            '<span class="pos-prod-name">' + nombre + '</span>' +
                            '<span class="pos-prod-foot">' +
                                '<span class="pos-prod-price">' + posMoney(prod.precio) + '</span>' +
                                '<span class="pos-prod-add" aria-hidden="true"><i class="bi bi-plus-lg"></i></span>' +
                            '</span>' +
                        '</span>' +
                    '</button>';
                });

                if (!html) {
                    html = '<div class="pos-catalog-empty"><i class="bi bi-search"></i><b>Sin resultados</b>Prueba con otro nombre o cambia de categoría.</div>';
                }

                document.getElementById('productos').innerHTML = html;
                
                // Refrescar indicadores de scroll después de cargar productos
                setTimeout(refreshScrollIndicators, 100);
            });
    }

    /** 🔹 Agregar producto */
    let productoSeleccionadoId = null;
    let variedadesSeleccionadas = {};
    
    function agregarProductoMesa(producto_id) {
        // Primero verificar si el producto tiene variedades
        fetch('./api/productController/api.php?action=get_product&id=' + producto_id + '&_=' + Date.now(), {
            cache: 'no-store',
            headers: {
                'Cache-Control': 'no-cache, no-store, must-revalidate'
            }
        })
            .then(function(r) {
                return r.json();
            })
            .then(function(data) {
                if (data.success && data.product) {
                    const producto = data.product;
                    
                    // Verificar si tiene variedades
                    if (producto.tiene_variedades == 1 || producto.tiene_variedades === '1' || producto.tiene_variedades === true) {
                        // Abrir modal de variedades
                        productoSeleccionadoId = producto_id;
                        abrirModalVariedades(producto);
                    } else {
                        // Sin variedades: preguntar cuántas piezas
                        preguntarCantidadProducto(producto).then(function(sel) {
                            if (sel) agregarProductoDirecto(producto_id, null, sel.nota || null, sel.cantidad);
                        });
                    }
                } else {
                    // Si no se puede obtener info, agregar directamente
                    agregarProductoDirecto(producto_id, null);
                }
            })
            .catch(function(error) {
                // En caso de error, agregar directamente
                agregarProductoDirecto(producto_id, null);
            });
    }
    
    /** 🔹 Utilidades de los diálogos del POS (cantidad, variedades, cobro) */
    const POS_METODOS = {
        efectivo:      { label: 'Efectivo',      icon: 'cash-stack' },
        debito:        { label: 'Débito',        icon: 'credit-card-2-front' },
        credito:       { label: 'Crédito',       icon: 'credit-card' },
        transferencia: { label: 'Transferencia', icon: 'bank' }
    };
    const posTactil = () => window.matchMedia && window.matchMedia('(pointer: coarse)').matches;

    function posDlgHead(icon, tono, titulo, sub) {
        return '<div class="cx-head"><span class="cx-head-icon is-' + tono + '"><i class="bi bi-' + icon + '"></i></span>' +
            '<div><h2>' + titulo + '</h2>' + (sub ? '<p>' + sub + '</p>' : '') + '</div></div>';
    }

    function posQtyHtml(id, valor, min, max, etiqueta) {
        return '<div class="pm-qty">' +
            '<button type="button" class="pm-qty-btn" data-step="-1" aria-label="Menos"><i class="bi bi-dash-lg"></i></button>' +
            '<input id="' + id + '" type="number" inputmode="numeric" min="' + min + '" max="' + max + '" step="1" value="' + valor + '" aria-label="' + etiqueta + '">' +
            '<button type="button" class="pm-qty-btn" data-step="1" aria-label="Más"><i class="bi bi-plus-lg"></i></button>' +
        '</div>';
    }

    function posChipsHtml(valores, actual) {
        return '<div class="pm-quick cx-chips" role="radiogroup" aria-label="Atajos">' + valores.map(function(n) {
            return '<button type="button" class="cx-chip" role="radio" aria-checked="' + (n === actual) + '" data-n="' + n + '">' + n + '</button>';
        }).join('') + '</div>';
    }

    /** Conecta el stepper grande (− n +) y los atajos; onChange recibe el número válido o null */
    function posBindQty(popup, input, min, max, onChange) {
        const menos = popup.querySelector('.pm-qty-btn[data-step="-1"]');
        const mas = popup.querySelector('.pm-qty-btn[data-step="1"]');
        const chips = popup.querySelectorAll('.pm-quick .cx-chip');
        const pintar = function() {
            const n = Number(input.value);
            const ok = Number.isInteger(n) && n >= min && n <= max;
            menos.disabled = ok && n <= min;
            mas.disabled = ok && n >= max;
            chips.forEach(function(c) { c.setAttribute('aria-checked', String(Number(c.dataset.n) === n)); });
            onChange(ok ? n : null);
        };
        const fijar = function(n) { input.value = Math.min(max, Math.max(min, n)); pintar(); };
        menos.addEventListener('click', function() { fijar((parseInt(input.value, 10) || min) - 1); });
        mas.addEventListener('click', function() { fijar((parseInt(input.value, 10) || (min - 1)) + 1); });
        chips.forEach(function(c) { c.addEventListener('click', function() { fijar(Number(c.dataset.n)); }); });
        input.addEventListener('input', pintar);
        input.addEventListener('keydown', function(e) { if (e.key === 'Enter') { e.preventDefault(); Swal.clickConfirm(); } });
        pintar();
        if (!posTactil()) { input.focus(); input.select(); }
    }

    /** 🔹 Modal para elegir cantidad de piezas y nota opcional; resuelve con { cantidad, nota } o null si se cancela */
    function preguntarCantidadProducto(producto) {
        const precio = Number(producto.precio || 0);
        return Swal.fire({
            customClass: { popup: 'cx-swal pm-swal', confirmButton: 'pm-confirm' },
            html: posDlgHead('bag-plus', 'accent', posEsc(producto.nombre || 'Producto'), posMoney(precio) + ' c/u') +
                '<span class="cx-label pm-center">¿Cuántas piezas?</span>' +
                posQtyHtml('pm-qty-input', 1, 1, 99, 'Cantidad') +
                posChipsHtml([1, 2, 3, 4, 5, 6, 8, 10], 1) +
                '<div class="pm-line"><span><i class="bi bi-hourglass"></i> Quedan en “Sin enviar” hasta que las envíes</span><b id="pm-qty-total">' + posMoney(precio) + '</b></div>' +
                // Nota para cocina/bar: mismo campo que el modal de variedades (se ve en la comandera)
                '<section class="pm-group pm-note pm-note-swal">' +
                    '<label class="pm-note-toggle" for="pm-qty-nota-check">' +
                        '<span class="pos-switch"><input type="checkbox" id="pm-qty-nota-check"><span></span></span>' +
                        '<span class="pm-note-text"><b>Nota para cocina o bar</b><small>Sin cebolla, término medio, extra picante…</small></span>' +
                    '</label>' +
                    '<div id="pm-qty-nota-campo" class="pm-note-field" hidden>' +
                        '<textarea id="pm-qty-nota" class="cx-textarea" rows="3" maxlength="200" placeholder="Escribe la indicación"></textarea>' +
                        '<div class="pm-note-meta"><span><i class="bi bi-printer"></i> Se imprime en la comanda</span><span id="pm-qty-nota-contador">0/200</span></div>' +
                    '</div>' +
                '</section>',
            showCancelButton: true,
            reverseButtons: true,
            focusConfirm: false,
            confirmButtonText: 'Agregar',
            cancelButtonText: 'Cancelar',
            didOpen: function(popup) {
                const total = popup.querySelector('#pm-qty-total');
                posBindQty(popup, popup.querySelector('#pm-qty-input'), 1, 99, function(n) {
                    total.textContent = n ? posMoney(precio * n) : '—';
                    Swal.getConfirmButton().textContent = n ? (n === 1 ? 'Agregar 1 pieza' : 'Agregar ' + n + ' piezas') : 'Agregar';
                });

                const check = popup.querySelector('#pm-qty-nota-check');
                const campo = popup.querySelector('#pm-qty-nota-campo');
                const nota = popup.querySelector('#pm-qty-nota');
                const contador = popup.querySelector('#pm-qty-nota-contador');
                check.addEventListener('change', function() {
                    campo.hidden = !check.checked;
                    if (check.checked) {
                        setTimeout(function() { nota.focus(); }, 60);
                    } else {
                        nota.value = '';
                        contador.textContent = '0/200';
                        contador.classList.remove('is-max');
                    }
                });
                nota.addEventListener('input', function() {
                    contador.textContent = nota.value.length + '/200';
                    contador.classList.toggle('is-max', nota.value.length >= 200);
                });
            },
            preConfirm: function() {
                const popup = Swal.getPopup();
                const n = Number(popup.querySelector('#pm-qty-input').value);
                if (!Number.isInteger(n) || n < 1 || n > 99) {
                    Swal.showValidationMessage('Escribe una cantidad entre 1 y 99');
                    return false;
                }
                const nota = popup.querySelector('#pm-qty-nota-check').checked
                    ? popup.querySelector('#pm-qty-nota').value.trim()
                    : '';
                return { cantidad: n, nota: nota };
            }
        }).then(function(result) {
            return result.isConfirmed ? result.value : null;
        });
    }

    /** 🔹 Agregar producto directamente (con o sin variedades) */
    function agregarProductoDirecto(producto_id, variedades, notaAdicional, cantidad) {
        cantidad = cantidad || 1;
        console.log('🔹 agregarProductoDirecto llamado con:', {
            producto_id_recibido: producto_id,
            tipo_producto_id: typeof producto_id,
            variedades_recibidas: variedades,
            variedades_es_objeto: typeof variedades === 'object',
            nota_adicional: notaAdicional
        });
        
        // CRÍTICO: Validar que producto_id no sea null o undefined
        if (!producto_id || producto_id === null || producto_id === 'null') {
            Swal.fire('Error', 'Error interno: ID de producto inválido', 'error');
            return;
        }
        
        const formData = new URLSearchParams({
            producto_id: producto_id,
            cantidad: cantidad,
            orden_id: ordenId
        });
        
        // Si hay variedades, convertirlas a array si es necesario y agregarlas
        if (variedades) {
            let variedadesArray = variedades;
            
            // Si variedades es un objeto (no array), convertir a array de valores
            if (!Array.isArray(variedades)) {
                variedadesArray = Object.values(variedades);
            }
            
            // Solo agregar si el array tiene elementos
            if (variedadesArray.length > 0) {
                formData.append('variedades', JSON.stringify(variedadesArray));
            }
        }
        
        // Agregar nota adicional si existe
        if (notaAdicional && notaAdicional.trim() !== '') {
            formData.append('nota_adicional', notaAdicional.trim());
        }
        
        // Debug: Mostrar qué se está enviando
        console.log('🔹 Enviando producto:', {
            producto_id: producto_id,
            cantidad: 1,
            orden_id: ordenId,
            variedades: variedades,
            nota_adicional: notaAdicional
        });
        
        fetch('controllers/newPos/agregar_producto_orden.php', {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(function(r) {
                return r.json();
            })
            .then(function(resp) {
                console.log('🔹 Respuesta del servidor:', resp);
                
                if (resp.status === "ok") {
                    // Toast no bloqueante - el usuario puede seguir interactuando
                    const toast = Swal.mixin({
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 2000,
                        timerProgressBar: true,
                        didOpen: (toast) => {
                            toast.addEventListener('mouseenter', Swal.stopTimer)
                            toast.addEventListener('mouseleave', Swal.resumeTimer)
                        }
                    });

                    toast.fire({
                        icon: 'success',
                        title: 'Producto agregado',
                        background: 'rgb(var(--k-800))',
                        color: '#ffffff'
                    });
                    
                    // Limpiar estado de variedades después de agregar exitosamente
                    limpiarEstadoVariedades();

                    // Actualización optimizada con anti-caché
                    setTimeout(() => {
                        console.log('🔄 Actualizando orden de mesa...');
                        
                        // Pre-fetch con timestamp para verificar datos frescos
                        fetch('controllers/newPos/orden_actual.php?orden_id=' + ordenId + '&_=' + Date.now())
                            .then(res => res.json())
                            .then(data => {
                                console.log('✅ Datos actualizados:', data.items ? data.items.length : 0, 'items');
                                cargarOrden();
                            })
                            .catch(err => {
                                console.error('❌ Error al actualizar:', err);
                                cargarOrden(); // Intentar cargar de todas formas
                            });
                    }, 300); // 300ms = tiempo óptimo para commit de DB
                } else {
                    Swal.fire('Error', resp.msg || 'No se pudo agregar', 'error');
                }
            });
    }

    /** 🔹 FUNCIONES DE CONFIRMACIÓN DE PRODUCTOS */
    
    function confirmarProductos(ids) {
        Swal.fire({
            title: '¿Confirmar productos?',
            html: '<p class="mb-2">Los productos serán enviados a <strong>cocina/bar</strong> para su preparación.</p>' +
                  '<p class="text-sm text-gray-400">Una vez confirmados, solo podrás cancelarlos con autorización del administrador.</p>',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-check-circle mr-1"></i> Sí, confirmar',
            cancelButtonText: 'No, esperar',
            confirmButtonColor: '#10b981',
            cancelButtonColor: 'rgb(var(--k-500))'
        }).then(function(result) {
            if (result.isConfirmed) {
                // Mostrar loading
                Swal.fire({
                    title: 'Confirmando productos...',
                    html: 'Enviando a cocina/bar',
                    allowOutsideClick: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });
                
                fetch('controllers/newPos/confirmar_productos.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: 'action=confirmar&orden_producto_ids=' + ids
                })
                .then(r => r.json())
                .then(data => {
                    if (data.status === 'ok') {
                        Swal.fire({
                            icon: 'success',
                            title: '¡Productos confirmados!',
                            html: data.msg,
                            timer: 2000,
                            showConfirmButton: false
                        });
                        
                        // Actualizar orden
                        setTimeout(() => {
                            console.log('🔄 Actualizando orden tras confirmación...');
                            cargarOrden();
                        }, 300);
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: data.msg || 'No se pudieron confirmar los productos'
                        });
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'Error de conexión al confirmar productos'
                    });
                });
            }
        });
    }
    
    function cancelarProductosSinConfirmar(ids) {
        Swal.fire({
            title: '¿Cancelar productos?',
            html: '<p class="mb-2">Los productos serán <strong>eliminados</strong> de la orden sin necesidad de autorización.</p>' +
                  '<p class="text-sm text-gray-400">No se enviará ninguna notificación a cocina/bar.</p>',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-trash mr-1"></i> Sí, cancelar',
            cancelButtonText: 'No',
            confirmButtonColor: '#dc2626',
            cancelButtonColor: 'rgb(var(--k-500))'
        }).then(function(result) {
            if (result.isConfirmed) {
                // Mostrar loading
                Swal.fire({
                    title: 'Cancelando productos...',
                    allowOutsideClick: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });
                
                fetch('controllers/newPos/confirmar_productos.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: 'action=cancelar&orden_producto_ids=' + ids
                })
                .then(r => r.json())
                .then(data => {
                    if (data.status === 'ok') {
                        Swal.fire({
                            icon: 'success',
                            title: 'Productos cancelados',
                            text: data.msg,
                            timer: 2000,
                            showConfirmButton: false
                        });
                        
                        // Actualizar orden
                        setTimeout(() => {
                            console.log('🔄 Actualizando orden tras cancelación...');
                            cargarOrden();
                        }, 300);
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: data.msg || 'No se pudieron cancelar los productos'
                        });
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'Error de conexión al cancelar productos'
                    });
                });
            }
        });
    }

    /** 🔹 FUNCIONES DE MODAL DE VARIEDADES */
    
    let variedadPrecioBase = 0;
    let variedadCantidad = 1;

    function abrirModalVariedades(producto) {
        // ⚠️ CRÍTICO: Guardar el ID del producto PRIMERO
        productoSeleccionadoId = producto.id;
        variedadesSeleccionadas = {};
        variedadPrecioBase = Number(producto.precio || 0);
        variedadCantidad = 1;
        reiniciarNotaVariedades();

        document.getElementById('variedad-producto-nombre').textContent = producto.nombre || 'Producto';
        document.getElementById('variedad-producto-precio').textContent = posMoney(variedadPrecioBase) + ' c/u · elige las opciones';

        fetch('./api/productController/api.php?action=get_variedades&producto_id=' + producto.id + '&_=' + Date.now(), {
            cache: 'no-store',
            headers: { 'Cache-Control': 'no-cache, no-store, must-revalidate' }
        })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success && data.variedades && data.variedades.length > 0) {
                    renderGruposVariedades(data.variedades);
                    actualizarTotalVariedades();
                    const modal = document.getElementById('variedadesModal');
                    modal.hidden = false;
                    modal.querySelector('.pm-dialog-body').scrollTop = 0;
                    document.body.style.overflow = 'hidden';
                    if (!posTactil()) modal.querySelector('.pm-close').focus();
                } else {
                    // Si no hay variedades definidas, agregar directamente
                    console.warn('Producto marcado con variedades pero no tiene grupos definidos');
                    agregarProductoDirecto(producto.id, null);
                }
            })
            .catch(function(error) {
                console.error('Error al cargar variedades:', error);
                Swal.fire('Error', 'No se pudieron cargar las variedades del producto', 'error');
            });
    }

    function cerrarModalVariedades() {
        const modal = document.getElementById('variedadesModal');
        modal.hidden = true;
        document.body.style.overflow = '';
        document.getElementById('variedades-grupos-container').innerHTML = '';
    }

    function reiniciarNotaVariedades() {
        const checkNota = document.getElementById('check-nota-adicional');
        const campoNota = document.getElementById('campo-nota-adicional');
        const textareaNota = document.getElementById('nota-adicional-texto');
        const contador = document.getElementById('contador-caracteres');
        if (checkNota) checkNota.checked = false;
        if (campoNota) campoNota.hidden = true;
        if (textareaNota) textareaNota.value = '';
        if (contador) { contador.textContent = '0/200'; contador.classList.remove('is-max'); }
    }

    function limpiarEstadoVariedades() {
        productoSeleccionadoId = null;
        variedadesSeleccionadas = {};
        variedadCantidad = 1;
        reiniciarNotaVariedades();
    }

    function renderGruposVariedades(grupos) {
        const container = document.getElementById('variedades-grupos-container');
        container.innerHTML = grupos.map(function(grupo) {
            const obligatorio = grupo.obligatorio == 1;
            const tipo = obligatorio ? 'radio' : 'checkbox';
            const opciones = (grupo.opciones || []).map(function(opcion) {
                const extra = Number(opcion.precio_adicional || 0);
                return '<label class="pm-opt">' +
                    '<input type="' + tipo + '" name="grupo_' + grupo.id + '" value="' + opcion.id + '"' +
                    ' data-grupo-id="' + grupo.id + '" data-grupo-nombre="' + posEsc(grupo.nombre) + '"' +
                    ' data-opcion-id="' + opcion.id + '" data-opcion-nombre="' + posEsc(opcion.nombre) + '"' +
                    ' data-precio="' + extra + '" data-obligatorio="' + (obligatorio ? 1 : 0) + '">' +
                    '<span class="pm-opt-check" aria-hidden="true"><i class="bi bi-check-lg"></i></span>' +
                    '<span class="pm-opt-text"><span class="pm-opt-name">' + posEsc(opcion.nombre) + '</span>' +
                    (extra > 0 ? '<span class="pm-opt-price">+' + posMoney(extra) + '</span>' : '') + '</span>' +
                '</label>';
            }).join('');

            return '<section class="pm-group' + (obligatorio ? ' is-required' : '') + '" data-grupo="' + grupo.id + '">' +
                '<div class="pm-group-head"><h3>' + posEsc(grupo.nombre) + '</h3>' +
                (obligatorio ? '<span class="ui-badge ui-badge--warning">Obligatorio · elige 1</span>' : '<span class="ui-badge ui-badge--neutral">Opcional</span>') +
                '</div>' +
                (opciones ? '<div class="pm-opts">' + opciones + '</div>' : '<p class="pm-empty">Sin opciones disponibles</p>') +
                '<p class="pm-group-error"><i class="bi bi-exclamation-circle"></i> Elige una opción para continuar</p>' +
            '</section>';
        }).join('');
    }

    /** Total que se cobrará: precio del producto × cantidad (los extras de variedades no se suman al total de la orden) */
    function actualizarTotalVariedades() {
        document.getElementById('var-qty').textContent = variedadCantidad;
        document.getElementById('var-qty-menos').disabled = variedadCantidad <= 1;
        document.getElementById('var-qty-mas').disabled = variedadCantidad >= 99;
        document.getElementById('var-total').textContent = posMoney(variedadPrecioBase * variedadCantidad);
        document.getElementById('var-add-label').textContent = variedadCantidad === 1 ? 'Agregar' : 'Agregar ' + variedadCantidad;
    }

    function seleccionarVariedad(grupoId, opcionId, grupoNombre, opcionNombre, precio, esObligatorio, checkbox) {
        // Para grupos obligatorios (radio buttons), funciona como antes
        if (esObligatorio == 1) {
            variedadesSeleccionadas[grupoId] = {
                grupo_id: grupoId,
                opcion_id: opcionId,
                grupo_nombre: grupoNombre,
                opcion_nombre: opcionNombre,
                precio_adicional: precio
            };
        } else {
            // Para grupos no obligatorios (checkboxes), toggle on/off
            if (checkbox.checked) {
                // Agregar la variedad si está marcada
                variedadesSeleccionadas[grupoId] = {
                    grupo_id: grupoId,
                    opcion_id: opcionId,
                    grupo_nombre: grupoNombre,
                    opcion_nombre: opcionNombre,
                    precio_adicional: precio
                };
            } else {
                // Eliminar la variedad si está desmarcada
                delete variedadesSeleccionadas[grupoId];
            }
        }
        
        console.log('Variedad seleccionada:', variedadesSeleccionadas[grupoId]);
    }
    
    function confirmarVariedades() {
        const modal = document.getElementById('variedadesModal');
        let primeroFaltante = null;

        modal.querySelectorAll('.pm-group.is-required').forEach(function(grupo) {
            const ok = !!grupo.querySelector('input:checked');
            grupo.classList.toggle('is-missing', !ok);
            if (!ok && !primeroFaltante) primeroFaltante = grupo;
        });

        if (primeroFaltante) {
            primeroFaltante.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }

        const variedadesArray = Object.values(variedadesSeleccionadas);
        const notaAdicional = document.getElementById('check-nota-adicional').checked
            ? document.getElementById('nota-adicional-texto').value.trim()
            : null;
        const id = productoSeleccionadoId;
        const cantidad = variedadCantidad;

        cerrarModalVariedades();
        agregarProductoDirecto(id, variedadesArray, notaAdicional || null, cantidad);
    }

    function escapeHtml(text) {
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.replace(/[&<>"']/g, function(m) { return map[m]; });
    }
    
    /** 🔹 Funciones para nota adicional */
    function toggleNotaAdicional() {
        const checkbox = document.getElementById('check-nota-adicional');
        const campoNota = document.getElementById('campo-nota-adicional');
        const textareaNota = document.getElementById('nota-adicional-texto');

        campoNota.hidden = !checkbox.checked;
        if (checkbox.checked) {
            setTimeout(function() { textareaNota.focus(); }, 60);
        } else {
            textareaNota.value = '';
            document.getElementById('contador-caracteres').textContent = '0/200';
        }
    }

    // Eventos del modal de variedades
    document.addEventListener('DOMContentLoaded', function() {
        const modal = document.getElementById('variedadesModal');
        if (!modal) return;

        const textareaNota = document.getElementById('nota-adicional-texto');
        textareaNota.addEventListener('input', function() {
            const contador = document.getElementById('contador-caracteres');
            contador.textContent = this.value.length + '/200';
            contador.classList.toggle('is-max', this.value.length >= 200);
        });

        // Selección de opciones (los grupos opcionales guardan una sola opción)
        modal.addEventListener('change', function(e) {
            const input = e.target.closest('.pm-opt input');
            if (!input) return;
            if (input.type === 'checkbox' && input.checked) {
                modal.querySelectorAll('input[name="' + input.name + '"]').forEach(function(otro) {
                    if (otro !== input) otro.checked = false;
                });
            }
            seleccionarVariedad(Number(input.dataset.grupoId), Number(input.dataset.opcionId),
                input.dataset.grupoNombre, input.dataset.opcionNombre, Number(input.dataset.precio),
                input.type === 'radio' ? 1 : 0, input);
            input.closest('.pm-group').classList.remove('is-missing');
            actualizarTotalVariedades();
        });

        document.getElementById('var-qty-menos').addEventListener('click', function() {
            variedadCantidad = Math.max(1, variedadCantidad - 1);
            actualizarTotalVariedades();
        });
        document.getElementById('var-qty-mas').addEventListener('click', function() {
            variedadCantidad = Math.min(99, variedadCantidad + 1);
            actualizarTotalVariedades();
        });

        // Cerrar con Escape o tocando fuera
        modal.addEventListener('click', function(e) { if (e.target === modal) cerrarModalVariedades(); });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && !modal.hidden && !Swal.isVisible()) cerrarModalVariedades();
        });
    });

    /** 🔹 Cargar Orden */
    function cargarOrden() {
        // Verificar si hay descuento personal activado
        const esPersonal = document.getElementById('esPersonal')?.checked ? 1 : 0;
        
        // Anti-caché: siempre obtener datos frescos
        fetch('controllers/newPos/orden_actual.php?orden_id=' + ordenId + '&es_personal=' + esPersonal + '&_=' + Date.now(), {
            cache: 'no-store',
            headers: {
                'Cache-Control': 'no-cache, no-store, must-revalidate',
                'Pragma': 'no-cache',
                'Expires': '0'
            }
        })
            .then(function(r) {
                if (!r.ok) {
                    throw new Error('Error HTTP: ' + r.status);
                }
                return r.json();
            })
            .then(function(data) {
                // Detectar si la orden fue cerrada
                if (data.orden_cerrada || data.error === 'orden_no_encontrada') {
                    console.log('⚠️ Orden cerrada detectada - Redirigiendo...');
                    window.location.href = 'index.php?page=mesas&_=' + Date.now();
                    return;
                }
                
                if (!data.items || data.items.length === 0) {
                    document.getElementById('orden-lista').innerHTML = '<div class="text-center py-8 text-slate-400">' +
                        '<i class="bi bi-cart-x text-4xl mb-3"></i>' +
                        '<p>No hay productos en la orden</p>' +
                        '<p class="text-sm mt-2">Selecciona productos del catálogo para comenzar</p>' +
                        '</div>';
                    document.getElementById('orden-totales').innerHTML = '<div class="text-slate-400 text-center py-4">' +
                        '<i class="bi bi-calculator mr-2"></i>' +
                        'Agrega productos para ver el total' +
                        '</div>';
                    return;
                }

                // Separar productos pendientes de confirmación y confirmados
                let productosPendientes = data.items.filter(item => item.confirmado == 0);
                let productosConfirmados = data.items.filter(item => item.confirmado == 1);

                let html = '<div class="pos-lines">';
                let unidadesActivas = 0;

                // === PRODUCTOS SIN ENVIAR A COCINA/BAR ===
                if (productosPendientes.length > 0) {
                    const pendientesIds = productosPendientes.map(p => p.id).join(',');
                    html += '<div class="pos-draft">' +
                        '<div class="pos-draft-head">' +
                            '<p class="pos-draft-title"><i class="bi bi-send"></i> Sin enviar (' + productosPendientes.length + ')' +
                            '<small>Aún no llegan a cocina/bar</small></p>' +
                            '<div class="ui-actions">' +
                                '<button type="button" class="ui-btn pos-btn-sm" onclick="cancelarProductosSinConfirmar(\'' + pendientesIds + '\')"><i class="bi bi-x-lg"></i>Descartar</button>' +
                                '<button type="button" class="ui-btn ui-btn--primary pos-btn-sm" onclick="confirmarProductos(\'' + pendientesIds + '\')"><i class="bi bi-send-check"></i>Enviar</button>' +
                            '</div>' +
                        '</div>';
                    productosPendientes.forEach(function(item) {
                        unidadesActivas += parseInt(item.cantidad || 0, 10);
                        html += '<div class="pos-line">' +
                            '<p class="pos-line-name">' + parseInt(item.cantidad, 10) + '× ' + posEsc(item.nombre) +
                                ' <span class="pos-line-unit">' + posMoney(item.precio) + ' c/u</span></p>' +
                            '<div class="pos-line-amount">' + posMoney(item.precio * item.cantidad) +
                                '<div class="pos-line-actions">' +
                                    '<button type="button" class="pos-icon-btn is-no" title="Quitar" aria-label="Quitar ' + posEsc(item.nombre) + '" onclick="cancelarProductosSinConfirmar(\'' + item.id + '\')"><i class="bi bi-trash3"></i></button>' +
                                    '<button type="button" class="pos-icon-btn is-ok" title="Enviar" aria-label="Enviar ' + posEsc(item.nombre) + '" onclick="confirmarProductos(\'' + item.id + '\')"><i class="bi bi-check-lg"></i></button>' +
                                '</div>' +
                            '</div>' +
                            posModsHtml(item) +
                        '</div>';
                    });
                    html += '</div>';
                }

                // === PRODUCTOS ENVIADOS ===
                if (productosConfirmados.length > 0 && productosPendientes.length > 0) {
                    html += '<div class="pos-section-label"><span>En la orden</span></div>';
                }
                productosConfirmados.forEach(function(item) {
                    const cantidad = parseInt(item.cantidad || 0, 10);
                    const preparado = parseInt(item.preparado || 0, 10);
                    const cancelado = parseInt(item.cancelado || 0, 10);
                    const pendiente = parseInt(item.pendiente_cancelacion || 0, 10);
                    const enCocina = Math.max(0, cantidad - preparado - cancelado - pendiente);
                    const activas = Math.max(0, cantidad - cancelado);
                    const anulado = activas <= 0;
                    unidadesActivas += Math.max(0, activas - pendiente);

                    const estado = anulado ? 'is-void'
                        : pendiente > 0 ? 'is-pending'
                        : enCocina > 0 && preparado > 0 ? 'is-partial'
                        : enCocina > 0 ? 'is-cooking'
                        : 'is-ready';

                    const chips = [];
                    if (enCocina > 0) chips.push('<span class="pos-state is-cooking"><i></i>' + enCocina + ' en preparación</span>');
                    if (preparado > 0) chips.push('<span class="pos-state is-ready"><i></i>' + preparado + (preparado === 1 ? ' lista' : ' listas') + '</span>');
                    if (cancelado > 0) chips.push('<span class="pos-state is-void"><i></i>' + cancelado + (cancelado === 1 ? ' cancelada' : ' canceladas') + '</span>');

                    const importe = Number(item.subtotal ?? (activas * item.precio));
                    const bruto = cantidad * Number(item.precio);

                    html += '<div class="pos-line ' + estado + '">' +
                        '<p class="pos-line-name">' + posEsc(item.nombre) + ' <span class="pos-line-unit">' + posMoney(item.precio) + ' c/u</span></p>' +
                        '<div class="pos-line-amount">' + posMoney(importe) + (cancelado > 0 || pendiente > 0 ? '<s>' + posMoney(bruto) + '</s>' : '') + '</div>' +
                        posModsHtml(item) +
                        '<div class="pos-line-foot">' +
                            '<div class="pos-states">' + chips.join('') + '</div>' +
                            '<div class="pos-line-actions">';

                    if (anulado) {
                        html += '<span class="pos-qty-static">Cancelado</span>';
                    } else {
                        if (pendiente > 0) {
                            html += '<button type="button" class="sale-item-pin cx-item-pin" data-id="' + item.id + '"><i class="bi bi-key"></i>' + pendiente + ' por autorizar</button>';
                        } else if (enCocina > 0) {
                            html += '<button type="button" class="sale-item-cancel-request cx-item-btn" data-id="' + item.id + '" title="Solicitar cancelación"><i class="bi bi-slash-circle"></i>Cancelar</button>';
                        }
                        html += '<div class="pos-qty" role="group" aria-label="Cantidad de ' + posEsc(item.nombre) + '">' +
                            '<button type="button" class="pos-qty-step" data-step="-1" data-id="' + item.id + '" aria-label="Quitar una"' + (enCocina > 0 ? '' : ' disabled title="Sin unidades por cancelar"') + '><i class="bi bi-dash"></i></button>' +
                            '<input type="number" min="1" value="' + cantidad + '" class="sale-item-qty" data-id="' + item.id + '" aria-label="Cantidad">' +
                            '<button type="button" class="pos-qty-step" data-step="1" data-id="' + item.id + '" aria-label="Agregar una"><i class="bi bi-plus"></i></button>' +
                        '</div>';
                        // Administrador: quitar el producto en cualquier etapa, sin PIN
                        if (esAdministrador) {
                            html += '<button type="button" class="sale-item-remove pos-icon-btn is-no" data-id="' + item.id + '" title="Quitar de la orden (administrador)" aria-label="Quitar ' + posEsc(item.nombre) + ' de la orden"><i class="bi bi-trash3"></i></button>';
                        }
                    }

                    html += '</div></div></div>';
                });

                if (!data.items || data.items.length === 0) {
                    html += '<div class="pos-empty"><i class="bi bi-basket"></i>La orden está vacía.<br>Toca un producto del catálogo para agregarlo.</div>';
                }
                html += '</div>';
                document.getElementById('orden-lista').innerHTML = html;

                const contador = document.getElementById('pos-items-count');
                if (contador) contador.textContent = unidadesActivas;

                // === TOTALES ===
                let resumen = '<div class="pos-row"><span>Subtotal</span><b>' + posMoney(data.subtotal) + '</b></div>';
                if (data.descuento && data.descuento > 0) {
                    resumen += '<div class="pos-row is-discount"><span>Descuento</span><b>−' + posMoney(data.descuento) + '</b></div>';
                }
                (data.promociones || []).forEach(function(promo) {
                    resumen += '<div class="pos-row is-discount"><span><i class="bi bi-tag"></i> ' + posEsc(promo.nombre) +
                        (promo.tipo === 'descuento_personal' ? '<span class="pos-row-tag">Personal</span>' : '') +
                        '</span><b>−' + posMoney(promo.monto) + '</b></div>';
                });
                if (data.descuento_porcentaje && data.descuento_porcentaje.aplicado && data.descuento_porcentaje.monto > 0) {
                    resumen += '<div class="pos-row is-discount"><span><i class="bi bi-percent"></i> Descuento ' + Number(data.descuento_porcentaje.porcentaje).toFixed(1) + '%</span><b>−' + posMoney(data.descuento_porcentaje.monto) + '</b></div>';
                }
                if (data.total_cancelado && data.total_cancelado > 0) {
                    resumen += '<div class="pos-row is-void"><span>Cancelado</span><b>' + posMoney(data.total_cancelado) + '</b></div>';
                }

                const payTotal = document.getElementById('pos-pay-total');
                if (payTotal) payTotal.textContent = posMoney(data.total);

                // Insignias del acordeón de descuentos
                const badges = document.getElementById('pos-disc-badges');
                if (badges) {
                    const activos = [];
                    if ((data.promociones || []).some(p => p.tipo !== 'descuento_personal')) activos.push('<span class="ui-badge ui-badge--info">Promo</span>');
                    if (document.getElementById('esPersonal')?.checked) activos.push('<span class="ui-badge ui-badge--neutral">Personal</span>');
                    if (data.descuento_porcentaje && data.descuento_porcentaje.aplicado) activos.push('<span class="ui-badge ui-badge--warning">' + Number(data.descuento_porcentaje.porcentaje).toFixed(0) + '%</span>');
                    badges.innerHTML = activos.join('');
                }
                document.getElementById('orden-totales').innerHTML = resumen;
                
                // Actualizar estado del checkbox de descuento porcentaje
                if (data.descuento_porcentaje) {
                    const cbDescuento = document.getElementById('aplicarDescuentoPorcentaje');
                    const inputPorcentaje = document.getElementById('porcentajeDescuento');
                    
                    if (cbDescuento && inputPorcentaje) {
                        cbDescuento.checked = data.descuento_porcentaje.aplicado;
                        inputPorcentaje.disabled = !data.descuento_porcentaje.aplicado;
                        inputPorcentaje.value = data.descuento_porcentaje.porcentaje || 0;
                    }
                }
                
                // Refrescar indicadores de scroll después de actualizar la orden
                setTimeout(refreshScrollIndicators, 100);

                // Datos de cada renglón para los diálogos de cancelación
                const itemsPorId = {};
                (data.items || []).forEach(function(it) { itemsPorId[it.id] = it; });

                function abrirCancelacion(item) {
                    Cancelacion.producto({
                        ordenId: ordenId,
                        opId: item.id,
                        nombre: item.nombre,
                        precio: item.precio,
                        cantidad: parseInt(item.cantidad || 0, 10),
                        preparado: parseInt(item.preparado || 0, 10),
                        cancelado: parseInt(item.cancelado || 0, 10),
                        pendiente: parseInt(item.pendiente_cancelacion || 0, 10),
                        onDone: function() { cargarOrden(); }
                    });
                }

                // Cantidad: aquí solo se puede aumentar; para quitar unidades ya enviadas se usa el flujo de cancelación
                document.querySelectorAll('.sale-item-qty').forEach(function(input) {
                    input.onchange = function() {
                        const item = itemsPorId[this.getAttribute('data-id')];
                        const anterior = parseInt(this.defaultValue, 10) || 1;
                        const val = Math.max(1, parseInt(this.value, 10) || 1);

                        if (val < anterior) {
                            this.value = anterior;
                            if (item) abrirCancelacion(item);
                            return;
                        }
                        if (val === anterior) { this.value = anterior; return; }

                        input.classList.add('animate-pulse');
                        fetch('controllers/newPos/actualizar_producto_orden.php', {
                            method: 'POST',
                            body: new URLSearchParams({
                                orden_producto_id: this.getAttribute('data-id'),
                                cantidad: val,
                                orden_id: ordenId
                            }),
                            headers: { 'X-Requested-With': 'XMLHttpRequest' }
                        }).then(function(r) { return r.json(); }).then(function(resp) {
                            input.classList.remove('animate-pulse');
                            if (resp.status !== 'ok') {
                                input.value = anterior;
                                Swal.fire({ icon: 'info', title: 'No se cambió la cantidad', text: resp.msg || 'Intenta de nuevo' });
                                return;
                            }
                            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Cantidad actualizada', timer: 1500, showConfirmButton: false });
                            cargarOrden();
                        }).catch(function() {
                            input.classList.remove('animate-pulse');
                            input.value = anterior;
                            Swal.fire('Error', 'No se pudo actualizar la cantidad', 'error');
                        });
                    };
                });

                document.querySelectorAll('.pos-qty-step').forEach(function(btn) {
                    btn.onclick = function() {
                        const input = this.parentElement.querySelector('.sale-item-qty');
                        if (!input || this.disabled) return;
                        input.value = (parseInt(input.value, 10) || 1) + Number(this.dataset.step);
                        input.onchange();
                    };
                });

                // Cancelar unidades de un producto (siempre con PIN del administrador)
                document.querySelectorAll('.sale-item-cancel-request').forEach(function(btn) {
                    btn.onclick = function() {
                        const item = itemsPorId[this.getAttribute('data-id')];
                        if (item) abrirCancelacion(item);
                    };
                });

                // Administrador: quitar el producto completo (cualquier etapa, sin PIN)
                document.querySelectorAll('.sale-item-remove').forEach(function(btn) {
                    btn.onclick = function() {
                        const item = itemsPorId[this.getAttribute('data-id')];
                        if (!item) return;
                        Cancelacion.eliminar({
                            ordenId: ordenId,
                            opId: item.id,
                            nombre: item.nombre,
                            precio: item.precio,
                            cantidad: parseInt(item.cantidad || 0, 10),
                            preparado: parseInt(item.preparado || 0, 10),
                            cancelado: parseInt(item.cancelado || 0, 10),
                            pendiente: parseInt(item.pendiente_cancelacion || 0, 10),
                            onDone: function() { cargarOrden(); }
                        });
                    };
                });

                // Escribir el PIN de una cancelación pendiente
                document.querySelectorAll('.sale-item-pin').forEach(function(btn) {
                    btn.onclick = function() {
                        const item = itemsPorId[this.getAttribute('data-id')];
                        if (!item) return;
                        Cancelacion.pin({
                            ordenId: ordenId,
                            nombre: item.nombre,
                            pendiente: parseInt(item.pendiente_cancelacion || 0, 10),
                            onDone: function() { cargarOrden(); }
                        });
                    };
                });
            })
            .catch(function(error) {
                console.error('Error al cargar orden:', error);
                document.getElementById('orden-lista').innerHTML = '<div class="text-center py-8 text-red-400">' +
                    '<i class="bi bi-exclamation-triangle text-4xl mb-3"></i>' +
                    '<p>Error al cargar la orden</p>' +
                    '</div>';
            });
    }

    /** 🔹 Inicialización */
    document.addEventListener('DOMContentLoaded', function() {
        // Sin orden abierta solo se muestra el selector "¿Cuántas personas?"
        if (!document.getElementById('orden-lista')) return;

        cargarCategorias();
        cargarProductos();
        cargarOrden();
        
        // Restaurar estado del accordion de descuentos
        const accordionAbierto = localStorage.getItem('descuentosAccordionAbierto');
        if (accordionAbierto === 'true') {
            const content = document.getElementById('descuentos-content');
            const icon = document.getElementById('accordion-icon');
            
            if (content && icon) {
                setTimeout(function() {
                    content.style.maxHeight = content.scrollHeight + 'px';
                    icon.style.transform = 'rotate(180deg)';
                }, 100);
            }
        }
        
        // Listener para checkbox de descuento personal
        const cbPersonal = document.getElementById('esPersonal');
        if (cbPersonal) {
            cbPersonal.addEventListener('change', function() {
                const esPersonal = this.checked ? 1 : 0;
                const ordenId = <?= $orden_id ?? 0 ?>;
                
                console.log('🎁 Descuento personal:', this.checked ? 'Activado' : 'Desactivado', 'para orden', ordenId);
                
                if (!ordenId) {
                    console.warn('⚠️ No hay orden activa');
                    this.checked = false;
                    return;
                }
                
                // Guardar estado en base de datos
                fetch('controllers/actualizar_es_personal.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        orden_id: ordenId,
                        es_personal: esPersonal
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'ok') {
                        // Toast de confirmación
                        const toast = Swal.mixin({
                            toast: true,
                            position: 'top-end',
                            showConfirmButton: false,
                            timer: 2000,
                            timerProgressBar: true
                        });
                        
                        toast.fire({
                            icon: 'success',
                            title: esPersonal ? '✅ Descuento personal activado' : '🚫 Descuento personal desactivado',
                            background: 'rgb(var(--k-800))',
                            color: '#ffffff'
                        });
                        
                        // Recargar orden para aplicar/quitar descuento
                        cargarOrden();
                    } else {
                        throw new Error(data.message || 'Error al actualizar');
                    }
                })
                .catch(error => {
                    console.error('❌ Error al actualizar descuento personal:', error);
                    // Revertir el checkbox
                    this.checked = !this.checked;
                    
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'No se pudo actualizar el descuento personal',
                        background: 'rgb(var(--k-800))',
                        color: '#ffffff'
                    });
                });
            });
        }
        
        // Listener para toggle de promociones
        const togglePromo = document.getElementById('aplicarPromociones');
        if (togglePromo) {
            togglePromo.addEventListener('change', function() {
                const mesaId = this.getAttribute('data-mesa-id');
                const aplicar = this.checked ? 1 : 0;
                
                console.log('🎁 Toggle promociones:', aplicar ? 'Activado' : 'Desactivado', 'para mesa', mesaId);
                
                // Guardar estado en base de datos
                fetch('controllers/actualizar_mesa_promociones.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        mesa_id: mesaId,
                        aplicar_promociones: aplicar
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Toast de confirmación
                        const toast = Swal.mixin({
                            toast: true,
                            position: 'top-end',
                            showConfirmButton: false,
                            timer: 2000,
                            timerProgressBar: true
                        });
                        
                        toast.fire({
                            icon: 'success',
                            title: aplicar ? '✅ Promociones activadas' : '🚫 Promociones desactivadas',
                            background: 'rgb(var(--k-800))',
                            color: '#ffffff'
                        });
                        
                        // Recargar orden para recalcular con/sin promociones
                        cargarOrden();
                    } else {
                        throw new Error(data.message || 'Error al actualizar');
                    }
                })
                .catch(error => {
                    console.error('❌ Error al actualizar promociones:', error);
                    // Revertir el toggle
                    this.checked = !this.checked;
                    
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'No se pudo actualizar el estado de promociones',
                        background: 'rgb(var(--k-800))',
                        color: '#ffffff'
                    });
                });
            });
        }
        
        // Listener para checkbox de descuento % manual
        const cbDescuentoPorcentaje = document.getElementById('aplicarDescuentoPorcentaje');
        const inputPorcentaje = document.getElementById('porcentajeDescuento');
        
        if (cbDescuentoPorcentaje && inputPorcentaje) {
            // Habilitar/deshabilitar input según checkbox
            cbDescuentoPorcentaje.addEventListener('change', function() {
                const aplicar = this.checked;
                inputPorcentaje.disabled = !aplicar;
                
                if (!aplicar) {
                    inputPorcentaje.value = 0;
                    actualizarDescuentoPorcentaje(0, 0);
                } else {
                    // Focus en el input para que capture el porcentaje
                    inputPorcentaje.focus();
                    inputPorcentaje.select();
                }
            });
            
            // Actualizar cuando cambia el porcentaje
            inputPorcentaje.addEventListener('change', function() {
                if (cbDescuentoPorcentaje.checked) {
                    const porcentaje = parseFloat(this.value) || 0;
                    
                    // Validar rango
                    if (porcentaje < 0) {
                        this.value = 0;
                        return;
                    }
                    if (porcentaje > 100) {
                        this.value = 100;
                        return;
                    }
                    
                    actualizarDescuentoPorcentaje(1, porcentaje);
                }
            });
            
            // También actualizar al presionar Enter
            inputPorcentaje.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    this.blur(); // Trigger change event
                }
            });
        }
        
        // Auto-actualización cada 10 segundos
        setInterval(cargarOrden, 10000);
        
        // Actualizar cuando el usuario vuelve a la pestaña
        document.addEventListener('visibilitychange', function() {
            if (!document.hidden) {
                console.log('👁️ Usuario volvió a la pestaña - Actualizando orden...');
                cargarOrden();
                cargarProductos();
            }
        });
        
        // Actualizar cuando la ventana recupera el foco
        window.addEventListener('focus', function() {
            console.log('🎯 Ventana enfocada - Actualizando orden...');
            cargarOrden();
        });

        // Configurar indicadores de scroll
        setupScrollIndicators();
        
        // Configurar observer para cambios de contenido
        setupContentObserver();

        const buscador = document.getElementById('buscador');
        if (buscador) {
            buscador.addEventListener('input', function(e) {
                // Activar visualmente el botón "Todos" cuando se busca
                document.querySelectorAll('.category-btn').forEach(function(btn) {
                    btn.classList.remove('active');
                });

                const todosBtn = document.querySelector('.category-btn[data-cat="0"]');
                if (todosBtn) {
                    todosBtn.classList.add('active');
                }

                cargarProductos(0, e.target.value);
            });
        }

const btnCancelar = document.getElementById('cancelar_orden');
        if (btnCancelar && puedeAutorizarCancelacion) {
            btnCancelar.onclick = function() {
                Cancelacion.orden({
                    ordenId: ordenId,
                    onDone: function() { window.location.href = 'index.php?page=mesas'; }
                });
            };
        }


        // Manejar el formulario de cerrar orden
        const cerrarOrdenForm = document.getElementById('cerrar-orden-form');
        if (cerrarOrdenForm) {
            cerrarOrdenForm.addEventListener('submit', function(e) {
                e.preventDefault();

                // Verificar si hay productos sin preparar antes de permitir cerrar
                fetch('controllers/newPos/orden_actual.php?orden_id=' + ordenId)
                    .then(function(r) {
                        if (!r.ok) {
                            throw new Error('Error HTTP: ' + r.status + ' ' + r.statusText);
                        }
                        return r.json();
                    })
                    .then(function(data) {
                        // Contar productos sin preparar
                        let productosSinPreparar = 0;
                        let detallesPendientes = [];
                        
                        if (data.items && data.items.length > 0) {
                            data.items.forEach(function(item) {
                                const preparado = parseInt(item.preparado || 0);
                                const cantidad = parseInt(item.cantidad || 0);
                                const cancelado = parseInt(item.cancelado || 0);
                                const pendientes = cantidad - preparado - cancelado;
                                
                                if (pendientes > 0) {
                                    productosSinPreparar += pendientes;
                                    detallesPendientes.push({
                                        nombre: item.nombre,
                                        pendientes: pendientes
                                    });
                                }
                            });
                        }

                        // Si hay productos sin preparar, mostrar error
                        if (productosSinPreparar > 0) {
                            Swal.fire({
                                customClass: { popup: 'cx-swal pm-swal' },
                                html: posDlgHead('hourglass-split', 'warning', 'Aún no se puede cobrar',
                                        productosSinPreparar + (productosSinPreparar === 1 ? ' pieza sigue sin preparar' : ' piezas siguen sin preparar')) +
                                    '<ul class="pm-list">' + detallesPendientes.map(function(d) {
                                        return '<li><span>' + posEsc(d.nombre) + '</span><b>' + d.pendientes + '</b></li>';
                                    }).join('') + '</ul>' +
                                    '<p class="cx-note">Márcalas como listas en cocina o bar, o cancela las que ya no se van a preparar.</p>',
                                confirmButtonText: 'Entendido'
                            });
                            return;
                        }

                        // Si todos los productos están preparados, continuar con el cierre normal
                        procederConCierreOrden(data);
                    })
                    .catch(function(error) {
                        console.error('Error al verificar productos:', error);
                        Swal.fire({
                            icon: 'error',
                            title: 'Error de conexión',
                            text: 'No se pudo verificar el estado de los productos. Error: ' + error.message,
                            confirmButtonColor: '#ef4444'
                        });
                    });
            });
        }

        function procederConCierreOrden(data) {
            // El total viene del servidor (orden_actual.php), no del texto de la pantalla
            const total = Math.round((Number(data && data.total) || 0) * 100) / 100;
            const totalText = posMoney(total);
            totalOrden = total;

            let eleccion = null;
            Swal.fire({
                customClass: { popup: 'cx-swal pm-swal' },
                html: posDlgHead('cash-coin', 'success', 'Cobrar ' + posEsc(posMesaNombre), 'Todos los productos están listos') +
                    '<div class="pm-due"><span>Total a cobrar</span><b>' + totalText + '</b>' +
                    (posPersonas > 1 ? '<small>' + posPersonas + ' personas · ' + posMoney(total / posPersonas) + ' c/u aprox.</small>' : '') + '</div>' +
                    '<div class="pm-choices">' +
                        '<button type="button" class="pm-choice" data-op="unico"><i class="bi bi-receipt"></i><b>Pago único</b><span>Una sola cuenta con cualquier método</span></button>' +
                        '<button type="button" class="pm-choice" data-op="dividir"><i class="bi bi-people"></i><b>Dividir cuenta</b><span>Varios pagos, cada uno con su método</span></button>' +
                    '</div>',
                showConfirmButton: false,
                showCancelButton: true,
                cancelButtonText: 'Volver',
                didOpen: function(popup) {
                    popup.querySelectorAll('.pm-choice').forEach(function(btn) {
                        btn.addEventListener('click', function() { eleccion = btn.dataset.op; Swal.close(); });
                    });
                }
            }).then(function() {
                if (eleccion === 'unico') {
                    divisionCuenta = false;
                    mostrarModalMetodosPago(total, totalText, false, 1, 1);
                } else if (eleccion === 'dividir') {
                    preguntarNumeroDivisiones(total, totalText);
                }
            });
        }

        /** 🔹 Preguntar en cuántas partes se divide la cuenta */
        function preguntarNumeroDivisiones(total, totalText) {
            const inicial = Math.min(20, Math.max(2, posPersonas || 2));
            Swal.fire({
                customClass: { popup: 'cx-swal pm-swal' },
                html: posDlgHead('people', 'accent', 'Dividir cuenta', 'Total ' + totalText) +
                    '<span class="cx-label pm-center">¿En cuántos pagos?</span>' +
                    posQtyHtml('numero-divisiones', inicial, 2, 20, 'Número de pagos') +
                    posChipsHtml([2, 3, 4, 5, 6], inicial) +
                    '<div class="pm-line"><span>Aprox. por pago</span><b id="pm-div-each">—</b></div>' +
                    '<p class="cx-hint">Cada pago puede ser de un monto distinto; el último cubre lo que falte.</p>',
                showCancelButton: true,
                reverseButtons: true,
                focusConfirm: false,
                confirmButtonText: 'Continuar',
                cancelButtonText: 'Volver',
                didOpen: function(popup) {
                    const each = popup.querySelector('#pm-div-each');
                    posBindQty(popup, popup.querySelector('#numero-divisiones'), 2, 20, function(n) {
                        each.textContent = n ? posMoney(total / n) : '—';
                    });
                },
                preConfirm: function() {
                    const num = Number(document.getElementById('numero-divisiones').value);
                    if (!Number.isInteger(num) || num < 2) {
                        Swal.showValidationMessage('Divide en al menos 2 pagos');
                        return false;
                    }
                    if (num > 20) {
                        Swal.showValidationMessage('Máximo 20 pagos');
                        return false;
                    }
                    return num;
                }
            }).then(function(result) {
                if (result.isConfirmed) {
                    iniciarDivisionCuenta(total, totalText, result.value);
                } else if (result.dismiss === Swal.DismissReason.cancel) {
                    procederConCierreOrden({ total: total });
                }
            });
        }

        /** 🔹 Iniciar división de cuenta en el servidor */
        function iniciarDivisionCuenta(total, totalText, numDivisiones) {
            // Mostrar loading
            Swal.fire({
                title: 'Iniciando división de cuenta...',
                allowOutsideClick: false,
                didOpen: function() {
                    Swal.showLoading();
                }
            });

            // Llamar al servidor para iniciar la división
            fetch('controllers/division_cuentas.php?action=iniciar_division', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    orden_id: ordenId,
                    numero_divisiones: numDivisiones
                })
            })
            .then(function(response) {
                // Verificar si la respuesta es OK
                if (!response.ok) {
                    throw new Error('Error HTTP: ' + response.status);
                }
                
                // Obtener el texto primero para debug
                return response.text().then(function(text) {
                    console.log('📄 Respuesta del servidor:', text);
                    
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        console.error('❌ Error parseando JSON:', e);
                        console.error('❌ Texto recibido:', text);
                        throw new Error('Respuesta inválida del servidor. Ver consola para detalles.');
                    }
                });
            })
            .then(function(data) {
                if (data.success) {
                    divisionCuenta = true;

                    if (data.reanudado) {
                        numeroDivisiones = Math.max(data.numero_divisiones, data.proximo_numero);
                        pagoActual = data.proximo_numero;
                        totalPagado = parseFloat(data.total_pagado) || 0;
                        pagosRealizados = data.pagos.map(function(p) {
                            return { numero: parseInt(p.numero_pago), monto: parseFloat(p.monto), metodo: p.metodo_pago };
                        });
                        Swal.close();
                        mostrarModalMetodosPago(total, totalText, true, pagoActual, numeroDivisiones);
                        return;
                    }

                    numeroDivisiones = numDivisiones;
                    pagoActual = 1;
                    totalPagado = 0;
                    pagosRealizados = [];

                    Swal.close();
                    
                    // Mostrar modal de pago para la primera división
                    mostrarModalMetodosPago(total, totalText, true, 1, numDivisiones);
                } else {
                    throw new Error(data.error || 'Error al iniciar división');
                }
            })
            .catch(function(error) {
                console.error('🚨 Error completo:', error);
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'No se pudo iniciar la división de cuenta: ' + error.message,
                    confirmButtonColor: '#ef4444'
                });
            });
        }

        /** 🔹 Mostrar modal de métodos de pago */
        function mostrarModalMetodosPago(totalOrdenCompleta, totalText, esDivision, numeroPago, totalDivisiones) {
            const montoPagar = Math.round((totalOrdenCompleta - totalPagado) * 100) / 100;
            const esUltimoPago = (numeroPago === totalDivisiones);
            const pagosRestantes = Math.max(1, totalDivisiones - numeroPago + 1);
            const sugerido = Math.floor(montoPagar / pagosRestantes * 100) / 100;

            let html = esDivision
                ? posDlgHead('cash-coin', 'success', 'Pago ' + numeroPago + ' de ' + totalDivisiones, 'Cuenta dividida · ' + posEsc(posMesaNombre))
                : posDlgHead('cash-coin', 'success', 'Cobrar ' + posEsc(posMesaNombre), 'Elige cómo paga el cliente');

            if (esDivision) {
                const pct = totalOrdenCompleta > 0 ? Math.min(100, totalPagado / totalOrdenCompleta * 100) : 0;
                html += '<div class="cx-summary">' +
                        '<div><span>Total</span><b>' + totalText + '</b></div>' +
                        '<div><span>Pagado</span><b>' + posMoney(totalPagado) + '</b></div>' +
                        '<div><span>Restante</span><b class="pm-rest">' + posMoney(montoPagar) + '</b></div>' +
                    '</div>' +
                    '<div class="pm-progress" aria-hidden="true"><span style="width:' + pct.toFixed(1) + '%"></span></div>';

                if (!esUltimoPago) {
                    html += '<div class="cx-field"><label class="cx-label" for="monto-division">Monto de este pago</label>' +
                        '<div class="pm-money"><input type="number" id="monto-division" class="pm-input" inputmode="decimal" step="0.01" min="0.01" max="' + montoPagar + '" placeholder="0.00" value="' + (sugerido > 0 ? sugerido.toFixed(2) : '') + '"></div>' +
                        '<div class="cx-chips pm-chips-tight"><button type="button" class="cx-chip" data-monto="' + sugerido.toFixed(2) + '">Parte igual · ' + posMoney(sugerido) + '</button></div></div>';
                } else {
                    html += '<div class="pm-due"><span>Último pago · cubre lo restante</span><b>' + posMoney(montoPagar) + '</b></div>' +
                        '<input type="hidden" id="monto-division" value="' + montoPagar + '">';
                }
            } else {
                html += '<div class="pm-due"><span>Total a cobrar</span><b>' + totalText + '</b></div>';
            }

            html += '<div class="cx-field"><span class="cx-label">Método de pago</span><div class="pm-methods" role="radiogroup" aria-label="Método de pago">' +
                Object.keys(POS_METODOS).map(function(k, i) {
                    return '<label class="pm-method"><input type="radio" name="metodo_pago" value="' + k + '"' + (i === 0 ? ' checked' : '') + '>' +
                        '<i class="bi bi-' + POS_METODOS[k].icon + '"></i><span>' + POS_METODOS[k].label + '</span></label>';
                }).join('') + '</div></div>';

            html += '<div id="efectivo-fields" class="pm-cash">' +
                    '<label class="cx-label" for="dinero-recibido">Efectivo recibido</label>' +
                    '<div class="pm-money"><input type="number" id="dinero-recibido" class="pm-input" inputmode="decimal" step="0.01" min="0" placeholder="0.00"></div>' +
                    '<div class="cx-chips pm-chips-tight pm-bills"></div>' +
                    '<div id="cambio-display" class="pm-change is-ok" hidden><span>Cambio a entregar</span><b id="cambio-amount">$0.00</b></div>' +
                    '<div id="cambio-error" class="pm-change is-short" hidden></div>' +
                '</div>';

            Swal.fire({
                customClass: { popup: 'cx-swal pm-swal pm-swal--wide', confirmButton: 'pm-confirm', denyButton: 'pm-deny' },
                html: html,
                showCancelButton: true,
                showDenyButton: puedeAnularPagos && esDivision && totalPagado > 0,
                denyButtonText: 'Anular un pago',
                reverseButtons: true,
                focusConfirm: false,
                confirmButtonText: esDivision ? (esUltimoPago ? 'Finalizar y cerrar' : 'Registrar pago') : 'Cobrar y cerrar',
                cancelButtonText: 'Volver',
                didOpen: function(popup) {
                    const montoInput = popup.querySelector('#monto-division');
                    const dinero = popup.querySelector('#dinero-recibido');
                    const billetes = popup.querySelector('.pm-bills');
                    const montoActual = function() {
                        return (esDivision && !esUltimoPago) ? (Math.round((parseFloat(montoInput.value) || 0) * 100) / 100) : montoPagar;
                    };
                    // Atajos de efectivo: exacto y los billetes redondos inmediatos
                    const pintarBilletes = function() {
                        const m = montoActual();
                        if (!(m > 0)) { billetes.innerHTML = ''; return; }
                        const opciones = [m];
                        [20, 50, 100, 200, 500, 1000].forEach(function(b) {
                            const v = Math.ceil(m / b) * b;
                            if (v > m + 0.005 && opciones.indexOf(v) < 0) opciones.push(v);
                        });
                        billetes.innerHTML = opciones.slice(0, 5).map(function(v, i) {
                            return '<button type="button" class="cx-chip" data-dinero="' + v.toFixed(2) + '">' + (i === 0 ? 'Exacto' : posMoney(v)) + '</button>';
                        }).join('');
                    };
                    const recalcular = function() { window.calcularCambioDivision(montoPagar, esDivision, esUltimoPago); };

                    popup.querySelectorAll('input[name="metodo_pago"]').forEach(function(r) { r.addEventListener('change', toggleEfectivoFields); });
                    dinero.addEventListener('input', recalcular);
                    dinero.addEventListener('keydown', function(e) { if (e.key === 'Enter') { e.preventDefault(); Swal.clickConfirm(); } });
                    billetes.addEventListener('click', function(e) {
                        const chip = e.target.closest('[data-dinero]');
                        if (!chip) return;
                        dinero.value = chip.dataset.dinero;
                        recalcular();
                    });
                    if (montoInput && montoInput.type !== 'hidden') {
                        montoInput.addEventListener('input', function() { pintarBilletes(); recalcular(); });
                        popup.querySelector('[data-monto]').addEventListener('click', function() {
                            montoInput.value = this.dataset.monto;
                            pintarBilletes();
                            recalcular();
                        });
                    }
                    pintarBilletes();
                    toggleEfectivoFields();
                },
                // Validar sin cerrar el modal para no perder lo capturado
                preConfirm: function() {
                    const metodoPago = document.querySelector('input[name="metodo_pago"]:checked').value;
                    let montoAPagar = montoPagar;

                    if (esDivision && !esUltimoPago) {
                        montoAPagar = Math.round((parseFloat(document.getElementById('monto-division').value) || 0) * 100) / 100;

                        if (montoAPagar <= 0) {
                            Swal.showValidationMessage('Escribe el monto de este pago');
                            return false;
                        }
                        if (montoAPagar > montoPagar + 0.005) {
                            Swal.showValidationMessage('El monto no puede ser mayor al restante (' + posMoney(montoPagar) + ')');
                            return false;
                        }
                        if (montoAPagar >= montoPagar - 0.005) {
                            Swal.showValidationMessage('Este monto cubre todo el restante; ajústalo o usa menos pagos');
                            return false;
                        }
                    }

                    let dineroRecibido = null;
                    let cambio = null;
                    if (metodoPago === 'efectivo') {
                        dineroRecibido = parseFloat(document.getElementById('dinero-recibido').value) || 0;
                        if (dineroRecibido < montoAPagar - 0.005) {
                            Swal.showValidationMessage('El efectivo recibido debe cubrir ' + posMoney(montoAPagar));
                            return false;
                        }
                        cambio = Math.max(0, dineroRecibido - montoAPagar);
                    }

                    return { metodoPago: metodoPago, montoAPagar: montoAPagar, dineroRecibido: dineroRecibido, cambio: cambio };
                }
            }).then(function(result) {
                if (result.isDenied) {
                    anularPagoParcial(totalOrdenCompleta, totalText, totalDivisiones);
                    return;
                }
                if (result.isConfirmed) {
                    const v = result.value;
                    if (esDivision) {
                        registrarPagoParcial(numeroPago, v.montoAPagar, v.metodoPago, v.dineroRecibido, v.cambio, totalOrdenCompleta, totalText, totalDivisiones);
                    } else {
                        procesarPagoUnico(v.metodoPago, v.dineroRecibido, v.cambio, totalOrdenCompleta);
                    }
                }
            });
        }

        /** 🔹 Registrar pago parcial */
        function registrarPagoParcial(numeroPago, monto, metodoPago, dineroRecibido, cambio, totalOrdenCompleta, totalText, totalDivisiones) {
            // Mostrar loading
            Swal.fire({
                title: 'Registrando pago...',
                text: 'Pago ' + numeroPago + ' de ' + totalDivisiones,
                allowOutsideClick: false,
                didOpen: function() {
                    Swal.showLoading();
                }
            });

            // Registrar pago en el servidor
            fetch('controllers/division_cuentas.php?action=registrar_pago', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    orden_id: ordenId,
                    numero_pago: numeroPago,
                    monto: monto.toFixed(2),
                    metodo_pago: metodoPago,
                    dinero_recibido: dineroRecibido !== null ? dineroRecibido.toFixed(2) : '',
                    cambio: cambio !== null ? cambio.toFixed(2) : ''
                })
            })
            .then(function(response) {
                // Verificar si la respuesta es OK
                if (!response.ok) {
                    throw new Error('Error HTTP: ' + response.status);
                }
                
                // Obtener el texto primero para debug
                return response.text().then(function(text) {
                    console.log('📄 Respuesta registro pago:', text);
                    
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        console.error('❌ Error parseando JSON:', e);
                        console.error('❌ Texto recibido:', text);
                        throw new Error('Respuesta inválida del servidor. Ver consola para detalles.');
                    }
                });
            })
            .then(function(data) {
                if (data.success) {
                    // Actualizar variables globales
                    totalPagado += monto;
                    pagosRealizados.push({
                        numero: numeroPago,
                        monto: monto,
                        metodo: metodoPago
                    });

                    // Verificar si es el último pago
                    if (data.completada) {
                        // Todos los pagos completados - cerrar orden
                        Swal.fire({
                            icon: 'success',
                            title: '✅ Pagos completados',
                            text: 'Todos los pagos han sido registrados. Cerrando orden...',
                            showConfirmButton: false,
                            timer: 2000
                        }).then(function() {
                            cerrarOrdenConDivision();
                        });
                    } else {
                        // Mostrar resumen y continuar con siguiente pago
                        mostrarResumenYContinuar(totalOrdenCompleta, totalText, totalDivisiones);
                    }
                } else {
                    throw new Error(data.error || 'Error al registrar pago');
                }
            })
            .catch(function(error) {
                console.error('Error:', error);
                // Resincronizar con el servidor y reabrir el pago para reintentar
                fetch('controllers/division_cuentas.php?action=estado_pagos&orden_id=' + encodeURIComponent(ordenId))
                    .then(function(r) { return r.json(); })
                    .then(function(estado) {
                        if (estado.success) {
                            totalPagado = parseFloat(estado.total_pagado) || 0;
                            pagosRealizados = estado.pagos.map(function(p) {
                                return { numero: parseInt(p.numero_pago), monto: parseFloat(p.monto), metodo: p.metodo_pago };
                            });
                            pagoActual = estado.proximo_numero;
                            numeroDivisiones = Math.max(totalDivisiones, pagoActual);
                        }
                    })
                    .catch(function() {})
                    .then(function() {
                        return Swal.fire({
                            icon: 'error',
                            title: 'No se pudo registrar el pago',
                            text: error.message + '. Revise los datos e intente de nuevo.',
                            confirmButtonText: 'Reintentar',
                            confirmButtonColor: '#ef4444'
                        });
                    })
                    .then(function() {
                        mostrarModalMetodosPago(totalOrdenCompleta, totalText, true, pagoActual, numeroDivisiones);
                    });
            });
        }

        /** 🔹 Anular un pago parcial ya registrado (administrador/cajero) */
        function anularPagoParcial(totalOrdenCompleta, totalText, totalDivisiones) {
            const url = 'controllers/division_cuentas.php';
            const volver = function() {
                return fetch(url + '?action=estado_pagos&orden_id=' + encodeURIComponent(ordenId))
                    .then(function(r) { return r.json(); })
                    .then(function(estado) {
                        if (estado.success) {
                            totalPagado = parseFloat(estado.total_pagado) || 0;
                            pagosRealizados = estado.pagos.map(function(p) {
                                return { numero: parseInt(p.numero_pago), monto: parseFloat(p.monto), metodo: p.metodo_pago };
                            });
                            pagoActual = estado.proximo_numero;
                            numeroDivisiones = Math.max(totalDivisiones, pagoActual);
                        }
                    })
                    .catch(function() {})
                    .then(function() {
                        mostrarModalMetodosPago(totalOrdenCompleta, totalText, true, pagoActual, numeroDivisiones);
                    });
            };

            fetch(url + '?action=estado_pagos&orden_id=' + encodeURIComponent(ordenId))
                .then(function(r) { return r.json(); })
                .then(function(estado) {
                    if (!estado.success || !estado.pagos.length) {
                        return Swal.fire({ icon: 'info', title: 'No hay pagos para anular' }).then(volver);
                    }

                    const esc = function(s) { return String(s).replace(/[&<>"']/g, function(c) { return '&#' + c.charCodeAt(0) + ';'; }); };
                    let opciones = '';
                    estado.pagos.forEach(function(p) {
                        opciones += '<option value="' + parseInt(p.id) + '">Pago ' + parseInt(p.numero_pago) + ' - $' +
                            parseFloat(p.monto).toFixed(2) + ' (' + esc(p.metodo_pago) + ')</option>';
                    });

                    return Swal.fire({
                        customClass: { popup: 'cx-swal pm-swal', confirmButton: 'cx-confirm' },
                        html: posDlgHead('arrow-counterclockwise', 'warning', 'Anular un pago', 'El monto vuelve a quedar pendiente') +
                            '<div class="cx-field"><label class="cx-label" for="anular-pago-id">Pago</label>' +
                            '<select id="anular-pago-id" class="pm-select">' + opciones + '</select></div>' +
                            '<div class="cx-field"><label class="cx-label" for="anular-pago-motivo">Motivo</label>' +
                            '<textarea id="anular-pago-motivo" class="cx-textarea" rows="2" maxlength="255" placeholder="Ej. Monto capturado incorrectamente"></textarea></div>' +
                            '<p class="cx-info"><i class="bi bi-exclamation-triangle"></i><span>Si ya se entregó efectivo o se cobró en terminal, regresa ese dinero o cancela el cargo.</span></p>',
                        showCancelButton: true,
                        reverseButtons: true,
                        focusConfirm: false,
                        confirmButtonText: 'Anular pago',
                        cancelButtonText: 'Volver',
                        preConfirm: function() {
                            const motivo = document.getElementById('anular-pago-motivo').value.trim();
                            if (motivo.length < 5) {
                                Swal.showValidationMessage('Indique el motivo (mínimo 5 caracteres)');
                                return false;
                            }
                            return fetch(url + '?action=anular_pago', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                                body: new URLSearchParams({
                                    orden_id: ordenId,
                                    pago_id: document.getElementById('anular-pago-id').value,
                                    motivo: motivo
                                })
                            })
                            .then(function(r) { return r.json(); })
                            .then(function(data) {
                                if (!data.success) {
                                    Swal.showValidationMessage(data.error || 'No se pudo anular el pago');
                                    return false;
                                }
                                return true;
                            })
                            .catch(function() {
                                Swal.showValidationMessage('Error de comunicación con el servidor');
                                return false;
                            });
                        }
                    }).then(function(res) {
                        if (res.isConfirmed) {
                            return Swal.fire({ icon: 'success', title: 'Pago anulado', timer: 1500, showConfirmButton: false }).then(volver);
                        }
                        return volver();
                    });
                })
                .catch(function() { volver(); });
        }

        /** 🔹 Mostrar resumen y continuar con siguiente pago */
        function mostrarResumenYContinuar(totalOrdenCompleta, totalText, totalDivisiones) {
            const restante = Math.max(0, totalOrdenCompleta - totalPagado);
            const pct = totalOrdenCompleta > 0 ? Math.min(100, totalPagado / totalOrdenCompleta * 100) : 0;
            const lista = pagosRealizados.map(function(pago) {
                const m = POS_METODOS[pago.metodo] || { label: pago.metodo, icon: 'wallet2' };
                return '<li><i class="bi bi-' + m.icon + '"></i><span>Pago ' + pago.numero + ' · ' + posEsc(m.label) + '</span><b>' + posMoney(pago.monto) + '</b></li>';
            }).join('');

            Swal.fire({
                customClass: { popup: 'cx-swal pm-swal' },
                html: posDlgHead('check2-circle', 'success', 'Pago registrado', 'Faltan ' + posMoney(restante) + ' por cobrar') +
                    '<ul class="pm-paid">' + lista + '</ul>' +
                    '<div class="cx-summary">' +
                        '<div><span>Total</span><b>' + totalText + '</b></div>' +
                        '<div><span>Pagado</span><b>' + posMoney(totalPagado) + '</b></div>' +
                        '<div><span>Restante</span><b class="pm-rest">' + posMoney(restante) + '</b></div>' +
                    '</div>' +
                    '<div class="pm-progress" aria-hidden="true"><span style="width:' + pct.toFixed(1) + '%"></span></div>',
                confirmButtonText: 'Siguiente pago',
                allowOutsideClick: false
            }).then(function() {
                pagoActual++;
                mostrarModalMetodosPago(totalOrdenCompleta, totalText, true, pagoActual, totalDivisiones);
            });
        }

        /** 🔹 Cerrar orden después de completar todos los pagos parciales */
        function cerrarOrdenConDivision() {
            // Enviar formulario para cerrar orden con división
            const form = document.getElementById('cerrar-orden-form');
            
            // Agregar flag de división
            const divisionInput = document.createElement('input');
            divisionInput.type = 'hidden';
            divisionInput.name = 'es_division';
            divisionInput.value = '1';
            form.appendChild(divisionInput);
            
            // Enviar formulario
            form.submit();
        }

        /** 🔹 Procesar pago único (flujo normal sin división) */
        function procesarPagoUnico(metodoPago, dineroRecibido, cambio, total) {
            // Agregar el método de pago al formulario
            const form = document.getElementById('cerrar-orden-form');
            const metodoPagoInput = document.createElement('input');
            metodoPagoInput.type = 'hidden';
            metodoPagoInput.name = 'metodo_pago';
            metodoPagoInput.value = metodoPago;
            form.appendChild(metodoPagoInput);

            // Si es efectivo, agregar información del dinero recibido y cambio
            if (metodoPago === 'efectivo' && dineroRecibido !== null) {
                const dineroRecibidoInput = document.createElement('input');
                dineroRecibidoInput.type = 'hidden';
                dineroRecibidoInput.name = 'dinero_recibido';
                dineroRecibidoInput.value = dineroRecibido.toFixed(2);
                form.appendChild(dineroRecibidoInput);

                const cambioInput = document.createElement('input');
                cambioInput.type = 'hidden';
                cambioInput.name = 'cambio';
                cambioInput.value = cambio.toFixed(2);
                form.appendChild(cambioInput);
            }

            let loadingText = 'Procesando pago por ' + metodoPago;
            if (metodoPago === 'efectivo' && cambio !== null) {
                if (cambio > 0) {
                    loadingText += '. Cambio: $' + cambio.toFixed(2);
                } else {
                    loadingText += ' (pago exacto)';
                }
            }

            // Mostrar loading
            Swal.fire({
                title: 'Cerrando orden...',
                text: loadingText + ' y liberando mesa',
                allowOutsideClick: false,
                didOpen: function() {
                    Swal.showLoading();
                }
            });

            // Enviar el formulario
            form.submit();
        }

        /** 🔹 Calcular cambio para división de cuenta */
        // Global: el modal la invoca desde un oninput inline
        window.calcularCambioDivision = function calcularCambioDivision(montoPagar, esDivision, esUltimoPago) {
            if (esDivision && !esUltimoPago) {
                const montoIngresado = parseFloat(document.getElementById('monto-division').value) || 0;
                if (montoIngresado <= 0) {
                    document.getElementById('cambio-display').hidden = true;
                    document.getElementById('cambio-error').hidden = true;
                    return;
                }
                montoPagar = montoIngresado;
            }
            calcularCambio(montoPagar);
        }
    });

    /** 🔹 Configurar indicadores de scroll */
    function setupScrollIndicators() {
        console.log('🔹 Configurando indicadores de scroll...');
        
        // Configurar indicadores para la orden
        const ordenScroll = document.querySelector('.orden-scroll-area');
        
        if (ordenScroll) {
            const ordenContainer = ordenScroll.closest('.relative');
            if (ordenContainer) {
                // Crear indicadores si no existen
                let fadeTop = ordenContainer.querySelector('.scroll-fade-top');
                let fadeBottom = ordenContainer.querySelector('.scroll-fade-bottom');
                
                if (!fadeTop) {
                    fadeTop = document.createElement('div');
                    fadeTop.className = 'scroll-fade-top';
                    ordenContainer.appendChild(fadeTop);
                }
                
                if (!fadeBottom) {
                    fadeBottom = document.createElement('div');
                    fadeBottom.className = 'scroll-fade-bottom';
                    ordenContainer.appendChild(fadeBottom);
                }
                
                ordenScroll.addEventListener('scroll', function() {
                    updateScrollIndicators(this, fadeTop, fadeBottom);
                });
                
                // Verificar inicial después de que el DOM esté listo
                setTimeout(() => updateScrollIndicators(ordenScroll, fadeTop, fadeBottom), 200);
            }
        }

        // Configurar indicadores para el catálogo
        const catalogoScroll = document.querySelector('.catalogo-scroll-area');
        
        if (catalogoScroll) {
            const catalogoContainer = catalogoScroll.closest('.relative');
            if (catalogoContainer) {
                // Crear indicadores si no existen
                let fadeTop = catalogoContainer.querySelector('.scroll-fade-top');
                let fadeBottom = catalogoContainer.querySelector('.scroll-fade-bottom');
                
                if (!fadeTop) {
                    fadeTop = document.createElement('div');
                    fadeTop.className = 'scroll-fade-top';
                    catalogoContainer.appendChild(fadeTop);
                }
                
                if (!fadeBottom) {
                    fadeBottom = document.createElement('div');
                    fadeBottom.className = 'scroll-fade-bottom';
                    catalogoContainer.appendChild(fadeBottom);
                }
                
                catalogoScroll.addEventListener('scroll', function() {
                    updateScrollIndicators(this, fadeTop, fadeBottom);
                });
                
                // Verificar inicial después de que el DOM esté listo
                setTimeout(() => updateScrollIndicators(catalogoScroll, fadeTop, fadeBottom), 200);
            }
        }
    }

    /** 🔹 Actualizar indicadores de scroll */
    function updateScrollIndicators(scrollElement, fadeTop, fadeBottom) {
        if (!scrollElement || !fadeTop || !fadeBottom) return;
        
        const { scrollTop, scrollHeight, clientHeight } = scrollElement;
        const threshold = 5; // Umbral mínimo para mostrar indicadores
        
        // Calcular si hay contenido que scrollear
        const hasScrollableContent = scrollHeight > clientHeight;
        
        if (!hasScrollableContent) {
            // Si no hay contenido para scroll, ocultar ambos indicadores
            fadeTop.style.opacity = '0';
            fadeBottom.style.opacity = '0';
            return;
        }
        
        // Mostrar fade superior si no estamos en el top
        if (scrollTop > threshold) {
            fadeTop.style.opacity = '1';
        } else {
            fadeTop.style.opacity = '0';
        }
        
        // Mostrar fade inferior si no estamos en el bottom
        const isAtBottom = scrollTop >= scrollHeight - clientHeight - threshold;
        if (!isAtBottom) {
            fadeBottom.style.opacity = '1';
        } else {
            fadeBottom.style.opacity = '0';
        }
        
        // Debug para desarrollo (comentar en producción)
        // console.log(`Scroll: ${scrollTop}, Height: ${scrollHeight}, Client: ${clientHeight}, AtBottom: ${isAtBottom}`);
    }

    /** 🔹 Scroll suave para elementos */
    function scrollToProduct(productElement) {
        if (productElement && productElement.scrollIntoView) {
            productElement.scrollIntoView({
                behavior: 'smooth',
                block: 'center'
            });
        }
    }

    /** 🔹 Recalcular indicadores cuando cambia el contenido */
    function refreshScrollIndicators() {
        const ordenScroll = document.querySelector('.orden-scroll-area');
        const catalogoScroll = document.querySelector('.catalogo-scroll-area');
        
        if (ordenScroll) {
            const container = ordenScroll.closest('.relative');
            if (container) {
                const fadeTop = container.querySelector('.scroll-fade-top');
                const fadeBottom = container.querySelector('.scroll-fade-bottom');
                if (fadeTop && fadeBottom) {
                    updateScrollIndicators(ordenScroll, fadeTop, fadeBottom);
                }
            }
        }
        
        if (catalogoScroll) {
            const container = catalogoScroll.closest('.relative');
            if (container) {
                const fadeTop = container.querySelector('.scroll-fade-top');
                const fadeBottom = container.querySelector('.scroll-fade-bottom');
                if (fadeTop && fadeBottom) {
                    updateScrollIndicators(catalogoScroll, fadeTop, fadeBottom);
                }
            }
        }
    }

    // Observer para detectar cambios en el contenido y actualizar indicadores
    function setupContentObserver() {
        const ordenArea = document.querySelector('.orden-scroll-area');
        const catalogoArea = document.querySelector('.catalogo-scroll-area');
        
        if (window.MutationObserver) {
            const observer = new MutationObserver(function(mutations) {
                let shouldRefresh = false;
                mutations.forEach(function(mutation) {
                    if (mutation.type === 'childList' || mutation.type === 'characterData') {
                        shouldRefresh = true;
                    }
                });
                
                if (shouldRefresh) {
                    // Dar tiempo para que el DOM se actualice
                    setTimeout(refreshScrollIndicators, 100);
                }
            });
            
            if (ordenArea) {
                observer.observe(ordenArea, { 
                    childList: true, 
                    subtree: true, 
                    characterData: true 
                });
            }
            
            if (catalogoArea) {
                observer.observe(catalogoArea, { 
                    childList: true, 
                    subtree: true, 
                    characterData: true 
                });
            }
        }
    }
    
    /** 🔹 Toggle Accordion de Descuentos */
    function toggleDescuentosAccordion() {
        const content = document.getElementById('descuentos-content');
        const icon = document.getElementById('accordion-icon');
        
        if (content.style.maxHeight === '0px' || content.style.maxHeight === '') {
            // Abrir accordion
            content.style.maxHeight = content.scrollHeight + 'px';
            icon.style.transform = 'rotate(180deg)';
            
            // Guardar estado en localStorage
            localStorage.setItem('descuentosAccordionAbierto', 'true');
        } else {
            // Cerrar accordion
            content.style.maxHeight = '0px';
            icon.style.transform = 'rotate(0deg)';
            
            // Guardar estado en localStorage
            localStorage.setItem('descuentosAccordionAbierto', 'false');
        }
    }

</script>

<!-- 🎨 Modal de Selección de Variedades -->
<div id="variedadesModal" class="pm-modal" hidden role="dialog" aria-modal="true" aria-labelledby="variedad-producto-nombre">
    <div class="pm-dialog">
        <header class="pm-dialog-head">
            <span class="cx-head-icon is-accent"><i class="bi bi-sliders"></i></span>
            <div class="pm-dialog-title">
                <h2 id="variedad-producto-nombre">Producto</h2>
                <p id="variedad-producto-precio">Elige las opciones</p>
            </div>
            <button type="button" class="pm-close" onclick="cerrarModalVariedades()" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
        </header>

        <div class="pm-dialog-body">
            <div id="variedades-grupos-container" class="pm-groups"></div>

            <section class="pm-group pm-note">
                <label class="pm-note-toggle" for="check-nota-adicional">
                    <span class="pos-switch"><input type="checkbox" id="check-nota-adicional" onchange="toggleNotaAdicional()"><span></span></span>
                    <span class="pm-note-text"><b>Nota para cocina o bar</b><small>Sin cebolla, término medio, extra picante…</small></span>
                </label>
                <div id="campo-nota-adicional" class="pm-note-field" hidden>
                    <textarea id="nota-adicional-texto" class="cx-textarea" rows="3" maxlength="200" placeholder="Escribe la indicación"></textarea>
                    <div class="pm-note-meta">
                        <span><i class="bi bi-printer"></i> Se imprime en la comanda</span>
                        <span id="contador-caracteres">0/200</span>
                    </div>
                </div>
            </section>
        </div>

        <footer class="pm-dialog-foot">
            <div class="cx-stepper" role="group" aria-label="Cantidad">
                <button type="button" id="var-qty-menos" aria-label="Quitar una"><i class="bi bi-dash"></i></button>
                <output id="var-qty" aria-live="polite">1</output>
                <button type="button" id="var-qty-mas" aria-label="Agregar una"><i class="bi bi-plus"></i></button>
            </div>
            <button type="button" class="pm-add" onclick="confirmarVariedades()">
                <span><i class="bi bi-plus-lg"></i> <span id="var-add-label">Agregar</span></span>
                <b id="var-total">$0.00</b>
            </button>
        </footer>
    </div>
</div>

<!-- Incluir sistema de impresión térmica -->
<script src="js/impresion-termica.js"></script>
<script src="<?= versioned('js/cancelacion.js') ?>"></script>
<!-- Incluir sistema de notificaciones de sonido -->
<script src="js/notification-sound.js"></script>
<script>
    // Hacer disponible la configuración de impresora para JavaScript
    window.configImpresoraNombre = '<?= $config_impresion['nombre_impresora'] ?? '' ?>';
</script>
</div>