<?php
/**
 * ACEDE — API : changement du mot de passe de l'utilisateur connecté
 * POST /api/profil/changer_mdp.php  { mot_de_passe_actuel, nouveau, confirmation }
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();

$d = lire_json_requete();
$actuel = (string) ($d['mot_de_passe_actuel'] ?? '');
$nouveau = (string) ($d['nouveau'] ?? '');
$confirmation = (string) ($d['confirmation'] ?? '');

$erreurs = [];
if ($actuel === '') {
    $erreurs['mot_de_passe_actuel'] = 'Le mot de passe actuel est obligatoire.';
}
if (strlen($nouveau) < 8
    || !preg_match('/[A-Z]/', $nouveau)
    || !preg_match('/[a-z]/', $nouveau)
    || !preg_match('/\d/', $nouveau)) {
    $erreurs['nouveau'] = 'Nouveau mot de passe : 8 caractères minimum avec majuscule, minuscule et chiffre.';
}
if ($nouveau !== $confirmation) {
    $erreurs['confirmation'] = 'La confirmation ne correspond pas au nouveau mot de passe.';
}
if ($nouveau !== '' && $nouveau === $actuel) {
    $erreurs['nouveau'] = 'Le nouveau mot de passe doit être différent de l\'actuel.';
}
if (!empty($erreurs)) {
    Response::validation($erreurs);
}

try {
    $pdo = Database::getInstance();

    $stmt = $pdo->prepare('SELECT mot_de_passe FROM utilisateurs WHERE id = :id AND deleted_at IS NULL');
    $stmt->execute([':id' => Auth::id()]);
    $hash = $stmt->fetchColumn();

    if (!$hash || !password_verify($actuel, $hash)) {
        Response::validation(['mot_de_passe_actuel' => 'Le mot de passe actuel est incorrect.']);
    }

    $stmt = $pdo->prepare(
        'UPDATE utilisateurs SET mot_de_passe = :mdp, doit_changer_mdp = 0 WHERE id = :id'
    );
    $stmt->execute([':mdp' => password_hash($nouveau, PASSWORD_BCRYPT), ':id' => Auth::id()]);

    Audit::log('profil', 'changement_mdp', 'utilisateur', Auth::id());
    Response::success('Mot de passe modifié avec succès.');
} catch (Throwable $e) {
    error_log('[API profil/changer_mdp] ' . $e->getMessage());
    Response::serverError('Changement de mot de passe impossible.');
}
