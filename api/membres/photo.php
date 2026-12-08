<?php
/**
 * ACEDE — API : photo d'un membre (accès authentifié)
 * GET /api/membres/photo.php?id=N
 *
 * Les photos ne sont plus servies directement depuis /uploads/membres
 * (bloqué dans .htaccess) : ce point d'accès vérifie la session, la
 * permission et la portée provinciale avant d'envoyer l'image.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requireOnePermission(['membres.voir', 'cartes.imprimer']);

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(404);
    exit;
}

$membre = charger_membre_autorise(Database::getInstance(), $id);
$photo = (string) ($membre['photo'] ?? '');

// Seuls les fichiers produits par l'application sont servis
if ($photo === '' || !preg_match('#^uploads/membres/membre_\d+_[\w.]+\.(jpg|png|webp)$#', $photo, $m)) {
    http_response_code(404);
    exit;
}
$absolu = ROOT_PATH . '/' . $photo;
if (!is_file($absolu)) {
    http_response_code(404);
    exit;
}

$types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: ' . $types[$m[1]]);
header('Content-Length: ' . filesize($absolu));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
readfile($absolu);
exit;
