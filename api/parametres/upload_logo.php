<?php
/**
 * ACEDE — API : upload du logo du parti
 * POST /api/parametres/upload_logo.php  (multipart, champ « logo »)
 *
 * Le fichier est enregistré dans /uploads et son chemin stocké dans le
 * paramètre système « logo_parti » (utilisé comme favicon et image Open Graph).
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('parametres.modifier');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();

$fichier = $_FILES['logo'] ?? null;
if (!$fichier || ($fichier['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    Response::validation(['logo' => 'Aucun fichier reçu ou envoi interrompu.']);
}
if ($fichier['size'] > 2 * 1024 * 1024) {
    Response::validation(['logo' => 'Le fichier dépasse la taille maximale de 2 Mo.']);
}

// Type réel du fichier (pas l'extension déclarée)
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($fichier['tmp_name']);
$extensions = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
if (!isset($extensions[$mime]) || getimagesize($fichier['tmp_name']) === false) {
    Response::validation(['logo' => 'Format non supporté. Utilisez une image PNG, JPEG ou WebP.']);
}

try {
    $pdo = Database::getInstance();

    if (!is_dir(UPLOADS_PATH)) {
        mkdir(UPLOADS_PATH, 0755, true);
    }

    // Nom horodaté (l'URL change à chaque upload : pas de cache navigateur périmé)
    $nomFichier = 'logo_' . date('YmdHis') . '.' . $extensions[$mime];
    if (!move_uploaded_file($fichier['tmp_name'], UPLOADS_PATH . '/' . $nomFichier)) {
        Response::serverError('Impossible d\'enregistrer le fichier sur le serveur.');
    }
    $chemin = 'uploads/' . $nomFichier;

    // Ancien logo : suppression du fichier (uniquement ceux gérés par l'application)
    $stmt = $pdo->prepare("SELECT valeur FROM parametres_systeme WHERE cle = 'logo_parti'");
    $stmt->execute();
    $ancien = (string) $stmt->fetchColumn();
    if ($ancien !== '' && preg_match('#^uploads/logo_[\w.]+$#', $ancien) && is_file(ROOT_PATH . '/' . $ancien)) {
        @unlink(ROOT_PATH . '/' . $ancien);
    }

    $stmt = $pdo->prepare(
        "INSERT INTO parametres_systeme (cle, valeur, type, groupe, libelle, description, created_by)
         VALUES ('logo_parti', :valeur, 'texte', 'apparence', 'Logo du parti',
                 'Image utilisée comme logo, favicon et image de partage (Open Graph)', :uid)
         ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)"
    );
    $stmt->execute([':valeur' => $chemin, ':uid' => Auth::id()]);

    Audit::log('parametres', 'modification', 'parametres_systeme', null,
        ['logo_parti' => $ancien ?: null], ['logo_parti' => $chemin]);

    Response::success('Logo mis à jour. Il sera utilisé comme favicon et image de partage.', [
        'chemin' => $chemin,
        'url' => BASE_URL . '/' . $chemin . '?v=' . time(),
    ]);
} catch (Throwable $e) {
    error_log('[API parametres/upload_logo] ' . $e->getMessage());
    Response::serverError('Impossible d\'enregistrer le logo.');
}
