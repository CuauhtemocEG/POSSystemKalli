<?php
define('SAAS_ADMIN_ZONE', true);
require dirname(__DIR__) . '/_bootstrap.php';

$_SESSION = [];
session_destroy();
setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
header('Location: ' . SAAS_PORTAL_URL . '/admin/entrar.php');
