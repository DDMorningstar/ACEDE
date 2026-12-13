<?php
/**
 * ACEDE — API : supprimer la photo actuelle d'un membre
 * POST /api/membres/supprimer_photo.php  { id }
 *
 * Vide le champ photo de la fiche et efface le fichier dans uploads/membres
 * s'il n'est utilisé par aucune autre fiche. Les cartes déjà générées gardent
 * l'ancienne photo tant qu'elles ne sont pas régénérées.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();
requirePermission('membres.modifier');

$d = lire_json_requete();
$id = (int) ($d['id'] ?? 0);
if ($id <= 0) {
    Response::validation(['id' => 'Membre invalide.']);
}

try {
    $pdo = Database::getInstance();
    $membre = charger_membre_autorise($pdo, $id);
    if (!$membre) {
        Response::forbidden('Membre introuvable ou hors de votre portée.');
    }

    $ancienne = (string) ($membre['photo'] ?? '');
    if ($ancienne === '') {
        Response::success('Ce membre n\'a pas de photo.', ['id' => $id]);
    }

    $pdo->prepare('UPDATE membres SET photo = NULL WHERE id = :id')->execute([':id' => $id]);

    // Effacement du fichier : uniquement un nom simple dans uploads/membres,
    // et seulement si aucune autre fiche ne l'utilise encore.
    $nomFichier = basename((string) parse_url(str_replace('\\', '/', $ancienne), PHP_URL_PATH));
    if ($nomFichier !== '' && $nomFichier[0] !== '.') {
        $autres = $pdo->prepare('SELECT COUNT(*) FROM membres WHERE id <> :id AND photo LIKE :nom');
        $autres->execute([':id' => $id, ':nom' => '%' . $nomFichier]);
        $absolu = UPLOADS_PATH . '/membres/' . $nomFichier;
        if ((int) $autres->fetchColumn() === 0 && is_file($absolu) && !@unlink($absolu)) {
            error_log('[API membres/supprimer_photo] Fichier non effacé : ' . $absolu);
        }
    }

    Audit::log('membres', 'supprimer_photo', 'membre', $id, ['photo' => $ancienne], ['photo' => null]);
    Response::success('Photo supprimée.', ['id' => $id]);
} catch (Throwable $e) {
    error_log('[API membres/supprimer_photo] ' . $e->getMessage());
    Response::serverError('Suppression de la photo impossible.');
}
