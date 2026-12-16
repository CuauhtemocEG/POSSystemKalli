<?php
/**
 * Cierre del layout principal.
 *
 * frontend-views.css se carga AL FINAL a propósito: es la capa puente que debe
 * ganar sobre los <style> en línea que todavía tienen algunas vistas heredadas.
 * Los colores salen de assets/css/tokens.css (cargado en el <head>).
 */
?>
  <link rel="stylesheet" href="<?= asset('css/frontend-views.css') ?>">
  </main>
  <script src="<?= versioned('js/auth.js') ?>"></script>
  <script src="<?= versioned('js/notificaciones.js') ?>"></script>
</body>

</html>
