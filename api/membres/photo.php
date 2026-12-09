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

// Chemin enregistré en base, quelle que soit sa forme historique :
// « uploads/membres/x.jpg », « /uploads/membres/x.jpg », « membres/x.jpg »,
// URL complète… On ne garde que le nom du fichier, cherché dans
// uploads/membres (aucune remontée de dossier possible).
$photo = str_replace('\\', '/', (string) ($membre['photo'] ?? ''));
$photo = (string) parse_url($photo, PHP_URL_PATH);
$nomFichier = basename($photo);
if ($nomFichier === '' || $nomFichier === '.' || $nomFichier === '..' || $nomFichier[0] === '.') {
    http_response_code(404);
    exit;
}
$absolu = UPLOADS_PATH . '/membres/' . $nomFichier;
if (!is_file($absolu)) {
    error_log('[API membres/photo] Fichier introuvable pour le membre ' . $id . ' : ' . $photo);
    http_response_code(404);
    exit;
}

// Type réel du fichier (et non l'extension) : seules les images sont servies
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($absolu) ?: '';
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
    http_response_code(404);
    exit;
}

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($absolu));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
readfile($absolu);
exit;
