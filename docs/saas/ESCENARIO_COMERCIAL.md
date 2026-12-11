# Kalli POS como SaaS — Escenario comercial

> Propuesta para vender Kalli Jaguar POS por suscripción. Los precios y metas son un
> punto de partida razonable para el mercado mexicano; ajústalos con datos reales
> después de los primeros 20–30 clientes.

## 1. Qué vendemos

**Un punto de venta en la nube para restaurantes, que funciona desde el primer día en las
tablets que ya tienen.** El sistema ya resuelve el servicio completo de un restaurante:

| Dolor del restaurantero | Lo que resuelve Kalli POS |
|---|---|
| Comandas en papel que se pierden o no se entienden | Comandas digitales a cocina, bar y desayunos, con semáforo de tiempo |
| "Se canceló un platillo y nadie sabe quién" | Cancelación solo con PIN del encargado + historial auditable |
| Errores al cobrar y dividir cuentas | División de cuentas, pagos parciales y ticket térmico |
| No saber qué se vende ni cuánto | Reportes por día, producto y corte; PDF y CSV |
| Sistemas caros con instalación y licencia | Sin instalación, pago mensual, cancela cuando quieras |

**Diferenciador principal:** el control de cancelaciones con autorización y auditoría. Es la
fuga de dinero que más preocupa a los dueños que no están todo el día en el local; úsalo como
el gancho principal en anuncios y demos.

## 2. Cliente ideal

- **Restaurantes independientes de 5 a 30 mesas** con cocina y bar separados: fondas, taquerías,
  cafeterías, marisquerías, restaurantes familiares, desayunaderos.
- Dueño que **no está siempre en el local** (quiere control remoto de ventas y cancelaciones).
- Hoy usan papel, una caja registradora o un sistema de escritorio con licencia.
- Ciudades medianas primero (menos competencia de las cadenas grandes de POS, decisión rápida del dueño).

**No es para (todavía):** cadenas con muchas sucursales (falta multi-sucursal consolidado),
negocios que exigen facturación CFDI automática al consumidor dentro del POS.

## 3. Precios

Un solo producto con todas las funciones; el cliente solo elige **cada cuánto paga**.
Así no hay que explicar "qué incluye cada plan" y la decisión es solo de precio.

| Plan | Cobro | Equivale a | Descuento | Límite API |
|---|---|---|---|---|
| **Mensual** | $799 cada mes | $799/mes | — | 120 req/min |
| **Trimestral** | $2,157 cada 3 meses | $719/mes | 10 % | 180 req/min |
| **Anual** | $7,668 cada año | $639/mes | 20 % | 300 req/min |

*Precios en MXN con IVA incluido. Se editan en la tabla `plans` de la BD `kalli_saas`.*

**Por qué así:**
- **$799/mes** queda por debajo del costo de un mesero por una semana y es fácil de justificar
  contra una sola cancelación no autorizada al día.
- El **anual con 20 %** ("2.4 meses gratis") cobra por adelantado y casi elimina la cancelación
  durante el año: es el plan que más conviene empujar (por eso aparece como "Mejor precio").
- El **trimestral** es el puente para quien no confía todavía en pagar un año.
- **Usuarios y tablets ilimitados**: elimina la objeción de "cuántas licencias necesito".

### Complementos para vender después (no implementados aún)
- **Kit de arranque**: tablet + impresora térmica + configuración del menú (venta única, margen de hardware).
- **Carga del menú por nosotros**: $500–$1,500 por única vez.
- **Multi-sucursal** con reporte consolidado: +$399/mes por sucursal adicional.
- **Facturación CFDI 4.0** desde el POS (el proyecto ya tiene `facturapi/facturapi-php` en composer).

## 4. Prueba gratuita y embudo

**14 días gratis, sin tarjeta.** Bajar la fricción importa más que filtrar curiosos: el
restaurantero necesita usarlo en un servicio real para convencerse.

```
Anuncio / referido ─► Landing (/saas) ─► Registro (2 min) ─► Sistema listo al instante
     ─► Día 1: carga menú y mesas ─► Día 2-7: lo usa en servicio ─► Día 10-14: elige plan
```

Secuencia de contacto sugerida (correo + WhatsApp; los correos **no están automatizados todavía**):

| Día | Mensaje |
|---|---|
| 0 | Bienvenida: código del restaurante, usuario `admin`, video de 3 min "tu primera orden" |
| 1 | "¿Ya cargaste tu menú?" + ofrecer cargarlo por ellos |
| 3 | Caso de uso: cómo autorizar cancelaciones desde el celular |
| 7 | Llamada de 10 min: resolver dudas (el panel admin lista las pruebas activas) |
| 11 | "Te quedan 3 días" + beneficio del plan anual |
| 14 | Fin de prueba: el acceso se pausa, **los datos se conservan** |
| 21 | Rescate: 1 mes al 50 % para quien no convirtió |

El panel de administración (`/saas/admin`) muestra las **pruebas que terminan en 7 días** para
que el equipo de ventas llame a tiempo.

## 5. Cobro y retención

- **Stripe** (tarjeta de crédito/débito, cobro recurrente automático, portal para que el cliente
  cambie su tarjeta o cancele). Comisión aproximada en México: ~3.6 % + $3 MXN por cobro más IVA
  (verifica la tarifa vigente en tu cuenta de Stripe).
- **Transferencia/depósito**: el administrador registra el pago manual en la ficha del cliente
  (útil para anuales y para clientes que no usan tarjeta).
- **Cobro fallido**: el cliente pasa a "Pago pendiente" y tiene **3 días de gracia** antes de pausar
  el acceso. Stripe reintenta automáticamente; conviene avisar por WhatsApp el día 1.
- **Cancelación**: sin penalización; conserva acceso hasta el fin del periodo pagado. Los datos se
  guardan para poder regresar (argumento fuerte de venta y de recuperación).

## 6. Canales de venta

1. **Demostración en sitio** en tu ciudad: llevar una tablet con el restaurante demo
   (`php scripts/saas_install.php --demo`). Para restaurantes, ver el sistema en su propio
   local convence más que cualquier anuncio.
2. **Referidos**: 1 mes gratis al que recomienda y al recomendado. El gremio restaurantero se
   conoce entre sí.
3. **Alianzas con distribuidores** de impresoras térmicas, terminales bancarias y proveedores de
   insumos: comisión del 20 % del primer año.
4. **Anuncios locales** (Facebook/Instagram) segmentados a dueños de restaurantes por ciudad,
   con el mensaje de las cancelaciones.
5. **Contenido**: videos cortos "cómo evitar que te roben con cancelaciones", "cuánto pierdes con comandas en papel".

## 7. Números de referencia (hipótesis para validar)

Mezcla supuesta de clientes: 50 % mensual, 25 % trimestral, 25 % anual →
**ingreso mensual promedio por cliente ≈ $739**.

| Clientes de pago | MRR | ARR |
|---|---|---|
| 25 | ≈ $18,500 | ≈ $222,000 |
| 100 | ≈ $73,900 | ≈ $887,000 |
| 300 | ≈ $221,700 | ≈ $2.66 M |

Metas sanas para los primeros 12 meses:

| Indicador | Meta | Dónde verlo |
|---|---|---|
| Conversión prueba → pago | ≥ 25 % | Panel admin → Resumen |
| Cancelación mensual (churn) | ≤ 3 % | Panel admin → "Bajas (30 días)" |
| Clientes en plan anual | ≥ 30 % | Panel admin → Pagos por plan |
| Tiempo a la primera orden | < 1 día | (pendiente de medir) |
| Tasa de error de la API | < 0.5 % | Panel admin → API Gateway |

**Costo por cliente:** cada restaurante es una BD pequeña. Un VPS de gama media aloja varias
decenas de restaurantes al inicio; el costo real lo definen los respaldos y el soporte, no el
servidor. Mide el uso real en el panel antes de escalar.

## 8. Lo que falta para vender con tranquilidad

Requisitos de negocio y legales (no son código):
- **Términos del servicio y aviso de privacidad** (LFPDPPP): el registro ya pide aceptarlos, pero
  los textos no existen todavía.
- **Facturar tus propias ventas** (CFDI a cada cliente que pague): régimen fiscal y proceso con tu contador.
- **Respaldos diarios** de cada BD de restaurante con retención de 30 días, y una prueba de restauración.
  La landing promete "respaldos diarios": configúralos antes de abrir ventas.
- **Correo de bienvenida y avisos** (fin de prueba, pago fallido): hoy no se envían automáticamente.
- **Dominio y SSL comodín** (`*.tudominio.mx`) para dar a cada restaurante su subdominio.

Pendientes técnicos: ver `docs/saas/ARQUITECTURA_Y_OPERACION.md`.
