<?php
/**
 * ACEDE — API : actions sur un compte utilisateur
 * POST /api/utilisateurs/actions.php  { id, action, motif? }
 *
 *   bloquer / debloquer   (permission utilisateurs.bloquer)
 *   reinitialiser         (permission utilisateurs.modifier) : nouveau mot de
 *                         passe temporaire retourné une seule fois
 *   supprimer             (permission utilisateurs.modifier) : suppression logique
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();

$donnees = lire_json_requete();
$id = (int) ($donnees['id'] ?? 0);
$action = (string) ($donnees['action'] ?? '');
$motif = nettoyer((string) ($donnees['motif'] ?? ''));

$permissions = [
    'bloquer' => 'utilisateurs.bloquer',
    'debloquer' => 'utilisateurs.bloquer',
    'reinitialiser' => 'utilisateurs.modifier',
    'supprimer' => 'utilisateurs.modifier',
];
if ($id <= 0 || !isset($permissions[$action])) {
    Response::error('Requête invalide.');
}
requirePermission($permissions[$action]);
if (Auth::entite() !== null) {
    Response::forbidden('La gestion des comptes est réservée aux niveaux national et provincial.');
}

if ($id === Auth::id() && in_array($action, ['bloquer', 'supprimer'], true)) {
    Response::error('Vous ne pouvez pas effectuer cette action sur votre propre compte.');
}

try {
    $pdo = Database::getInstance();

    $stmt = $pdo->prepare('SELECT * FROM utilisateurs WHERE id = :id AND deleted_at IS NULL');
    $stmt->execute([':id' => $id]);
    $utilisateur = $stmt->fetch();
    if (!$utilisateur) {
        Response::notFound('Utilisateur introuvable.');
    }
    $provinceSession = provinceAutorisee();
    if ($provinceSession !== null && (int) $utilisateur['province_id'] !== $provinceSession) {
        Response::forbidden();
    }

    // Protéger les comptes à rôle national contre les actions de comptes provinciaux
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM utilisateur_roles ur
         INNER JOIN roles r ON r.id = ur.role_id
         WHERE ur.utilisateur_id = :id AND r.portee = 'national'"
    );
    $stmt->execute([':id' => $id]);
    if ((int) $stmt->fetchColumn() > 0 && !Auth::estNational()) {
        Response::forbidden('Ce compte à portée nationale ne peut pas être géré depuis une province.');
    }

    switch ($action) {
        case 'bloquer':
            $stmt = $pdo->prepare('UPDATE utilisateurs SET est_bloque = 1 WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $message = 'Compte bloqué.';
            break;

        case 'debloquer':
            $stmt = $pdo->prepare(
                'UPDATE utilisateurs SET est_bloque = 0, bloque_jusqua = NULL WHERE id = :id'
            );
            $stmt->execute([':id' => $id]);
            // Purger les échecs récents pour lever le verrouillage temporaire
            $stmt = $pdo->prepare(
                'DELETE FROM tentatives_connexion WHERE username = :username AND succes = 0'
            );
            $stmt->execute([':username' => $utilisateur['username']]);
            $message = 'Compte débloqué.';
            break;

        case 'reinitialiser':
            // Mot de passe temporaire lisible : Acede-XXXXXX!
            $temporaire = 'Acede-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6)) . '!';
            $stmt = $pdo->prepare(
                'UPDATE utilisateurs SET mot_de_passe = :mdp, doit_changer_mdp = 1 WHERE id = :id'
            );
            $stmt->execute([':mdp' => password_hash($temporaire, PASSWORD_BCRYPT), ':id' => $id]);
            notifier($id, 'Mot de passe réinitialisé',
                'Votre mot de passe a été réinitialisé par un administrateur. Changez-le dès votre prochaine connexion.',
                'avertissement');
            Audit::log('utilisateurs', 'reinitialisation_mdp', 'utilisateur', $id);
            Response::success(
                'Mot de passe réinitialisé. Communiquez ce mot de passe temporaire à l\'utilisateur (affiché une seule fois).',
                ['mot_de_passe_temporaire' => $temporaire]
            );
            break;

        case 'supprimer':
            if ($motif === '') {
                Response::validation(['motif' => 'Le motif de suppression est obligatoire.']);
            }
            $stmt = $pdo->prepare(
                'UPDATE utilisateurs
                 SET deleted_at = NOW(), deleted_by = :par, deletion_reason = :motif, actif = 0
                 WHERE id = :id'
            );
            $stmt->execute([':par' => Auth::id(), ':motif' => mb_substr($motif, 0, 255), ':id' => $id]);
            $message = 'Utilisateur supprimé (suppression logique).';
            break;
    }

    Audit::log('utilisateurs', $action, 'utilisateur', $id, null, ['motif' => $motif ?: null]);
    Response::success($message);
} catch (Throwable $e) {
    error_log('[API utilisateurs/actions] ' . $e->getMessage());
    Response::serverError('Action impossible.');
}
