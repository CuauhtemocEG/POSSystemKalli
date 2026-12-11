<?php
require __DIR__ . '/_bootstrap.php';

use POS\Saas\Billing\Billing;
use POS\Saas\SubscriptionService;
use POS\Saas\Web;

$plans = SubscriptionService::plans();
$monthly = null;
$minMonthly = $plans ? min(array_map([SubscriptionService::class, 'monthlyCents'], $plans)) : null;
foreach ($plans as $pl) {
    if ((int) $pl['interval_months'] === 1) {
        $monthly = $pl;
    }
}

$features = [
    ['bi-grid-3x3-gap', 'Mesas en tiempo real', 'Ve qué mesas están libres, ocupadas o tardando, con semáforo por tiempo y total acumulado.'],
    ['bi-fire', 'Comandas a cocina y bar', 'Cada platillo llega a su área al instante. Pantallas de cocina, bar y desayunos con tiempos de espera.'],
    ['bi-shield-lock', 'Cancelaciones con autorización', 'Nadie cancela sin PIN del encargado. Historial auditable de quién pidió, quién autorizó y por qué.'],
    ['bi-receipt', 'Cobro, división y tickets', 'Divide cuentas, registra pagos parciales e imprime tickets en impresora térmica con tu logo.'],
    ['bi-percent', 'Promociones automáticas', '2x1, descuentos por categoría o por horario, aplicados solos al tomar la orden.'],
    ['bi-graph-up-arrow', 'Reportes que sí se leen', 'Ventas por día, productos más vendidos, cortes y exportación a PDF y CSV.'],
    ['bi-people', 'Roles para tu equipo', 'Meseros, cajeros, cocina y bar ven solo lo que necesitan. Usuarios ilimitados.'],
    ['bi-tablet', 'Funciona en tus tablets', 'Se instala como app en tablets y celulares Android o iPad. Sin equipo especial.'],
    ['bi-plug', 'API para integraciones', 'Conecta tu contabilidad, delivery o BI con llaves de API seguras y bitácora de uso.'],
];

layout_head('Punto de venta para restaurantes', 'public');
?>
<main>
    <section class="hero">
        <div class="wrap">
            <span class="pill"><i class="bi bi-stars"></i> <?= (int) SAAS_TRIAL_DAYS ?> días gratis · sin tarjeta</span>
            <h1>El punto de venta que tu restaurante usa desde el primer día</h1>
            <p class="lead">Toma órdenes en la mesa, mándalas a cocina y bar al instante, cobra sin errores y controla cada cancelación. Todo en la nube, desde tus tablets.</p>
            <div class="cta">
                <?php if (SAAS_SIGNUP_ENABLED): ?>
                    <a class="btn btn-primary btn-lg" href="registro.php">Empieza tu prueba gratis</a>
                <?php endif; ?>
                <a class="btn btn-ghost btn-lg" href="#precios">Ver precios</a>
            </div>
            <p class="trust"><?php if ($minMonthly): ?>Desde <?= Billing::money($minMonthly) ?> al mes · <?php endif; ?>Cancela cuando quieras · Soporte en español</p>
        </div>
    </section>

    <section class="block" id="funciones">
        <div class="wrap">
            <div class="section-title">
                <h2>Todo lo que pasa en tu restaurante, en un solo sistema</h2>
                <p>Probado en servicio real, con mesas llenas y cocina a tope.</p>
            </div>
            <div class="grid grid-3">
                <?php foreach ($features as [$icon, $title, $text]): ?>
                    <article class="feature">
                        <i class="bi <?= Web::e($icon) ?>" aria-hidden="true"></i>
                        <h3><?= Web::e($title) ?></h3>
                        <p><?= Web::e($text) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="block alt" id="precios">
        <div class="wrap">
            <div class="section-title">
                <h2>Un solo plan con todo incluido. Tú eliges cada cuánto pagar.</h2>
                <p>Precios en pesos mexicanos, IVA incluido. Empieza con <?= (int) SAAS_TRIAL_DAYS ?> días gratis.</p>
            </div>
            <div class="plans">
                <?php foreach ($plans as $pl):
                    $perMonth = SubscriptionService::monthlyCents($pl);
                    $months = (int) $pl['interval_months'];
                    $savingPct = ($monthly && $months > 1) ? (int) round(100 - ($perMonth * 100 / (int) $monthly['price_cents'])) : 0;
                    $featured = $pl['code'] === 'anual';
                    ?>
                    <article class="plan<?= $featured ? ' featured' : '' ?>">
                        <?php if ($featured): ?><span class="badge badge-accent badge-top">Mejor precio</span><?php endif; ?>
                        <h3><?= Web::e($pl['name']) ?></h3>
                        <p class="price"><?= Billing::money($perMonth) ?> <small>/ mes</small></p>
                        <p class="billed">
                            <?php if ($months === 1): ?>
                                Se cobra cada mes
                            <?php else: ?>
                                <?= Billing::money((int) $pl['price_cents']) ?> cada <?= $months === 12 ? 'año' : $months . ' meses' ?>
                                <?php if ($savingPct > 0): ?> · <span class="save">ahorras <?= $savingPct ?>%</span><?php endif; ?>
                            <?php endif; ?>
                        </p>
                        <ul>
                            <li><i class="bi bi-check-circle-fill"></i> Todas las funciones</li>
                            <li><i class="bi bi-check-circle-fill"></i> Usuarios y tablets ilimitados</li>
                            <li><i class="bi bi-check-circle-fill"></i> Actualizaciones y respaldos diarios</li>
                            <li><i class="bi bi-check-circle-fill"></i> Soporte por correo y WhatsApp</li>
                            <li><i class="bi bi-check-circle-fill"></i> API: <?= (int) $pl['api_rate_limit_per_min'] ?> peticiones/min</li>
                            <?php if ($months >= 12): ?>
                                <li><i class="bi bi-check-circle-fill"></i> Configuración asistida por videollamada</li>
                            <?php endif; ?>
                        </ul>
                        <?php if (SAAS_SIGNUP_ENABLED): ?>
                            <a class="btn <?= $featured ? 'btn-primary' : 'btn-ghost' ?> btn-block" href="registro.php?plan=<?= Web::e($pl['code']) ?>">Probar <?= (int) SAAS_TRIAL_DAYS ?> días gratis</a>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="block" id="faq">
        <div class="wrap">
            <div class="section-title"><h2>Preguntas frecuentes</h2></div>
            <div class="faq">
                <details><summary>¿Necesito tarjeta para la prueba?</summary><p>No. Creas tu cuenta y usas el sistema completo <?= (int) SAAS_TRIAL_DAYS ?> días. Al final eliges tu plan; si no, el acceso se pausa y tus datos se conservan.</p></details>
                <details><summary>¿Qué pasa con mis datos si dejo de pagar?</summary><p>Tienes <?= (int) SAAS_GRACE_DAYS ?> días de gracia. Después el sistema se pausa, pero tus productos, ventas y reportes se guardan para cuando regreses.</p></details>
                <details><summary>¿Puedo cambiar de plan?</summary><p>Sí. Puedes pasar de mensual a trimestral o anual desde tu cuenta, y el nuevo periodo empieza cuando termina el que ya pagaste.</p></details>
                <details><summary>¿Qué equipo necesito?</summary><p>Cualquier tablet, celular o computadora con navegador e internet. Para tickets, una impresora térmica de red o USB.</p></details>
                <details><summary>¿Mis datos están separados de otros restaurantes?</summary><p>Sí. Cada restaurante tiene su propia base de datos, sus propios usuarios y sus propias llaves de API.</p></details>
                <details><summary>¿Emiten factura?</summary><p>Sí, al pagar puedes solicitar tu CFDI escribiendo a <?= Web::e(SAAS_SUPPORT_EMAIL) ?>.</p></details>
            </div>
        </div>
    </section>
</main>
<?php layout_foot(true); ?>
