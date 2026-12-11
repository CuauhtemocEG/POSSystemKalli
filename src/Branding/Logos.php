<?php
namespace POS\Branding;

/**
 * Logos personalizables por restaurante.
 *
 *  - Logo del sistema (clave "logo_app"): menú lateral y pantalla de inicio de sesión.
 *  - Logo del ticket  (clave "logo_imagen"): se imprime en la impresora térmica.
 *
 * Los archivos viven bajo assets/img/ y en configuracion se guarda la ruta relativa:
 *   modo SaaS:   t/{codigo}/logo-app-xxxx.png   (cada restaurante solo ve y usa su carpeta)
 *   instalación propia: marca/logo-app-xxxx.png (además de los logos existentes de assets/img)
 *
 * Toda imagen subida se vuelve a codificar como PNG con GD: se descartan metadatos y
 * cualquier contenido que no sea imagen.
 */
final class Logos
{
    public const TYPES = ['app' => 'logo_app', 'ticket' => 'logo_imagen'];
    private const MAX_BYTES = 4 * 1024 * 1024;
    private const MAX_SIDE = 1200;

    private static array $cache = [];

    public static function saasMode(): bool
    {
        return defined('SAAS_ENABLED') && SAAS_ENABLED && defined('TENANT_SLUG') && TENANT_SLUG !== null;
    }

    /** Carpeta (relativa a assets/img/) donde este restaurante guarda sus logos. */
    public static function folder(): string
    {
        return self::saasMode() ? 't/' . TENANT_SLUG . '/' : 'marca/';
    }

    public static function imgDir(): string
    {
        return APP_ROOT . '/assets/img/';
    }

    /** ¿Esta ruta relativa es un logo que este restaurante puede usar? (evita ../ y archivos ajenos) */
    public static function isAllowed(?string $rel): bool
    {
        $rel = (string) $rel;
        if ($rel === '' || strpos($rel, '..') !== false || !preg_match('#^([a-z0-9-]+/){0,2}[A-Za-z0-9._ ()-]+\.(png|jpe?g|gif|webp)$#i', $rel)) {
            return false;
        }
        if (self::saasMode()) {
            return strpos($rel, self::folder()) === 0;
        }
        // Instalación propia: raíz de assets/img o carpeta marca/
        return strpos($rel, '/') === false || strpos($rel, 'marca/') === 0;
    }

    public static function exists(?string $rel): bool
    {
        return self::isAllowed($rel) && is_file(self::imgDir() . $rel);
    }

    /** URL relativa para <img src>, con cada segmento codificado y versión para la caché. */
    public static function url(string $rel): string
    {
        $file = self::imgDir() . $rel;
        $v = is_file($file) ? '?v=' . filemtime($file) : '';
        return 'assets/img/' . implode('/', array_map('rawurlencode', explode('/', $rel))) . $v;
    }

    /** Logo del sistema que subió el restaurante (null si no hay). */
    public static function customAppLogo(?\PDO $pdo = null): ?string
    {
        $rel = self::configValue($pdo, 'logo_app');
        return self::exists($rel) ? $rel : null;
    }

    /** Logo del sistema configurado, o el predeterminado. null = mostrar el nombre en texto. */
    public static function appLogo(?\PDO $pdo = null): ?string
    {
        $rel = self::customAppLogo($pdo);
        if ($rel !== null) {
            return $rel;
        }
        // Sin logo propio: la instalación original conserva el de Kalli Jaguar; en SaaS, el nombre en texto
        return self::saasMode() ? null : (is_file(self::imgDir() . 'kalliblanco.png') ? 'kalliblanco.png' : null);
    }

    /** Logo de ticket por defecto cuando no hay uno válido configurado. */
    public static function ticketDefault(): ?string
    {
        return (!self::saasMode() && is_file(self::imgDir() . 'LogoBlack.png')) ? 'LogoBlack.png' : null;
    }

    /** Nombre del negocio para mostrar junto al logo. */
    public static function businessName(?\PDO $pdo = null): string
    {
        $name = trim((string) self::configValue($pdo, 'empresa_nombre'));
        if ($name !== '') {
            return $name;
        }
        return (defined('TENANT_NAME') && TENANT_NAME) ? TENANT_NAME : (string) APP_NAME;
    }

    /** Nombre del software (el producto SaaS o, en instalación propia, APP_NAME). */
    public static function systemName(): string
    {
        return (defined('SAAS_ENABLED') && SAAS_ENABLED && defined('SAAS_PRODUCT_NAME')) ? SAAS_PRODUCT_NAME : (string) APP_NAME;
    }

    /** Logos disponibles para elegir en Configuración. */
    public static function available(): array
    {
        $out = [];
        $dirs = [self::folder()];
        if (!self::saasMode()) {
            $dirs[] = '';
        }
        foreach ($dirs as $dir) {
            $abs = self::imgDir() . $dir;
            foreach (is_dir($abs) ? scandir($abs) : [] as $f) {
                $rel = $dir . $f;
                if (!is_file($abs . $f) || !self::isAllowed($rel)) {
                    continue;
                }
                // En la raíz, las imágenes de productos tienen nombres generados (hex): no son logos
                if ($dir === '' && preg_match('/^[0-9a-f]{13}( \(\d+\))?\./i', $f)) {
                    continue;
                }
                $out[] = $rel;
            }
        }
        sort($out);
        return $out;
    }

    /**
     * Valida, normaliza y guarda la imagen subida. Devuelve la ruta relativa.
     * @throws \RuntimeException con un mensaje para el usuario
     */
    public static function store(array $file, string $type): string
    {
        if (!isset(self::TYPES[$type])) {
            throw new \RuntimeException('Tipo de logo no válido.');
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            throw new \RuntimeException('No se recibió la imagen. Intenta de nuevo.');
        }
        if ((int) $file['size'] > self::MAX_BYTES) {
            throw new \RuntimeException('La imagen supera 4 MB.');
        }
        $info = @getimagesize((string) $file['tmp_name']);
        $loaders = [IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_GIF => 'imagecreatefromgif', IMAGETYPE_WEBP => 'imagecreatefromwebp'];
        if (!$info || !isset($loaders[$info[2]]) || !function_exists($loaders[$info[2]])) {
            throw new \RuntimeException('Formato no permitido. Usa PNG, JPG, WEBP o GIF.');
        }
        if ($info[0] < 32 || $info[1] < 32 || $info[0] * $info[1] > 40000000) {
            throw new \RuntimeException('Las medidas de la imagen no son válidas.');
        }

        $src = @$loaders[$info[2]]((string) $file['tmp_name']);
        if (!$src) {
            throw new \RuntimeException('No se pudo leer la imagen.');
        }
        // Reducir si es muy grande, conservando transparencia
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        $dir = self::imgDir() . self::folder();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            throw new \RuntimeException('No se pudo preparar la carpeta de imágenes.');
        }
        $rel = self::folder() . 'logo-' . $type . '-' . bin2hex(random_bytes(4)) . '.png';
        if (!imagepng($dst, self::imgDir() . $rel, 6)) {
            throw new \RuntimeException('No se pudo guardar la imagen.');
        }
        imagedestroy($src);
        imagedestroy($dst);
        return $rel;
    }

    /** Borra un logo subido (solo de la carpeta propia y con nombre generado por store()). */
    public static function delete(?string $rel): void
    {
        $rel = (string) $rel;
        if (self::isAllowed($rel) && strpos($rel, self::folder()) === 0 && preg_match('#/logo-(app|ticket)-[0-9a-f]{8}\.png$#', $rel)) {
            @unlink(self::imgDir() . $rel);
        }
    }

    private static function configValue(?\PDO $pdo, string $key): ?string
    {
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }
        try {
            $pdo = $pdo ?? (function_exists('conexion') ? conexion() : null);
            if (!$pdo) {
                return null;
            }
            $st = $pdo->prepare('SELECT valor FROM configuracion WHERE clave = ?');
            $st->execute([$key]);
            $v = $st->fetchColumn();
            return self::$cache[$key] = ($v === false ? null : (string) $v);
        } catch (\Throwable $e) {
            return self::$cache[$key] = null;
        }
    }
}
