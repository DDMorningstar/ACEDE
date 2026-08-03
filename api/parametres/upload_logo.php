<?php
/**
 * ACEDE — API : upload du logo du parti
 * POST /api/parametres/upload_logo.php  (multipart, champ « logo »)
 *
 * Enregistre une image normalisée dans /uploads/branding et met à jour
 * le paramètre système « logo_parti » (logo, favicon, Open Graph).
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

$tailleMaxOctets = 8 * 1024 * 1024; // 8 Mo

$fichier = $_FILES['logo'] ?? null;
if (!$fichier || !is_array($fichier)) {
    Response::validation(['logo' => 'Aucun fichier reçu. Choisissez une image puis cliquez sur Envoyer.']);
}

$codeErreur = (int) ($fichier['error'] ?? UPLOAD_ERR_NO_FILE);
if ($codeErreur !== UPLOAD_ERR_OK) {
    $limitePhp = ini_get('upload_max_filesize') ?: '2M';
    $messages = [
        UPLOAD_ERR_INI_SIZE   => "Le fichier dépasse la limite du serveur ($limitePhp). Compressez l'image (PNG/JPEG ≤ 8 Mo) puis réessayez.",
        UPLOAD_ERR_FORM_SIZE  => 'Le fichier dépasse la taille maximale autorisée (8 Mo).',
        UPLOAD_ERR_PARTIAL    => 'Envoi interrompu. Réessayez.',
        UPLOAD_ERR_NO_FILE    => 'Aucun fichier sélectionné.',
        UPLOAD_ERR_NO_TMP_DIR => 'Dossier temporaire manquant sur le serveur (WAMP tmp).',
        UPLOAD_ERR_CANT_WRITE => 'Impossible d\'écrire le fichier sur le disque.',
        UPLOAD_ERR_EXTENSION  => 'Envoi bloqué par une extension PHP.',
    ];
    Response::validation(['logo' => $messages[$codeErreur] ?? ('Envoi du fichier impossible (code ' . $codeErreur . ').')]);
}

if ((int) $fichier['size'] <= 0) {
    Response::validation(['logo' => 'Le fichier reçu est vide.']);
}
if ((int) $fichier['size'] > $tailleMaxOctets) {
    Response::validation(['logo' => 'Le fichier dépasse 8 Mo. Réduisez ou compressez l\'image.']);
}

$tmp = (string) ($fichier['tmp_name'] ?? '');
if ($tmp === '' || !is_uploaded_file($tmp)) {
    Response::validation(['logo' => 'Fichier temporaire invalide. Réessayez l\'envoi.']);
}

// Type réel (pas l'extension déclarée) + alias fréquents
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
$aliases = [
    'image/jpg'   => 'image/jpeg',
    'image/pjpeg' => 'image/jpeg',
    'image/x-png' => 'image/png',
];
if (isset($aliases[$mime])) {
    $mime = $aliases[$mime];
}

$formatsAcceptes = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];
if (!in_array($mime, $formatsAcceptes, true)) {
    $hint = (strpos($mime, 'svg') !== false)
        ? 'Les fichiers SVG ne sont pas acceptés : exportez le logo en PNG ou JPEG.'
        : 'Format non supporté (' . ($mime !== '' ? $mime : 'inconnu') . '). Utilisez PNG, JPEG, WebP ou GIF.';
    Response::validation(['logo' => $hint]);
}

if (@getimagesize($tmp) === false) {
    Response::validation(['logo' => 'Le fichier n\'est pas une image valide.']);
}

/**
 * Charge une image source selon son MIME.
 * @return resource|\GdImage|false
 */
function acede_charger_image(string $chemin, string $mime)
{
    if ($mime === 'image/jpeg') {
        return @imagecreatefromjpeg($chemin);
    }
    if ($mime === 'image/png') {
        return @imagecreatefrompng($chemin);
    }
    if ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
        return @imagecreatefromwebp($chemin);
    }
    if ($mime === 'image/gif') {
        return @imagecreatefromgif($chemin);
    }
    return false;
}

try {
    $pdo = Database::getInstance();

    $dossier = UPLOADS_PATH . '/branding';
    if (!is_dir($dossier) && !mkdir($dossier, 0755, true) && !is_dir($dossier)) {
        Response::serverError('Impossible de créer le dossier uploads/branding.');
    }
    if (!is_writable($dossier)) {
        Response::serverError('Le dossier uploads/branding n\'est pas accessible en écriture.');
    }

    // Normalisation : max 1024 px, PNG (transparence) pour un logo propre
    $source = acede_charger_image($tmp, $mime);
    if ($source === false) {
        Response::validation(['logo' => 'Impossible de lire l\'image (fichier corrompu ou format non géré par GD).']);
    }

    $largeurOrig = imagesx($source);
    $hauteurOrig = imagesy($source);
    $coteMax = 1024;
    $ratio = max($largeurOrig, $hauteurOrig) > $coteMax
        ? ($coteMax / max($largeurOrig, $hauteurOrig))
        : 1.0;
    $largeur = max(1, (int) round($largeurOrig * $ratio));
    $hauteur = max(1, (int) round($hauteurOrig * $ratio));

    $cible = imagecreatetruecolor($largeur, $hauteur);
    imagealphablending($cible, false);
    imagesavealpha($cible, true);
    $transparent = imagecolorallocatealpha($cible, 0, 0, 0, 127);
    imagefilledrectangle($cible, 0, 0, $largeur, $hauteur, $transparent);
    imagealphablending($cible, true);
    imagecopyresampled($cible, $source, 0, 0, 0, 0, $largeur, $hauteur, $largeurOrig, $hauteurOrig);
    imagedestroy($source);

    $nomFichier = 'logo_' . date('YmdHis') . '.png';
    $cheminAbsolu = $dossier . '/' . $nomFichier;
    if (!imagepng($cible, $cheminAbsolu, 6)) {
        imagedestroy($cible);
        Response::serverError('Impossible d\'enregistrer le fichier sur le serveur.');
    }
    imagedestroy($cible);

    $chemin = 'uploads/branding/' . $nomFichier;

    // Ancien logo : suppression du fichier géré par l'application
    $stmt = $pdo->prepare("SELECT valeur FROM parametres_systeme WHERE cle = 'logo_parti'");
    $stmt->execute();
    $ancien = (string) $stmt->fetchColumn();
    if ($ancien !== ''
        && preg_match('#^uploads/(?:branding/)?logo_[\w.-]+$#', $ancien)
        && is_file(ROOT_PATH . '/' . $ancien)
        && $ancien !== $chemin
    ) {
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
        ['logo_parti' => $ancien !== '' ? $ancien : null], ['logo_parti' => $chemin]);

    Response::success('Logo mis à jour. Il sera utilisé comme favicon et image de partage.', [
        'chemin' => $chemin,
        'url' => BASE_URL . '/' . $chemin . '?v=' . time(),
    ]);
} catch (Throwable $e) {
    error_log('[API parametres/upload_logo] ' . $e->getMessage());
    Response::serverError('Impossible d\'enregistrer le logo.');
}
