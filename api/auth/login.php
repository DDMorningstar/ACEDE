<?php
/**
 * ACEDE — API : connexion
 * POST /api/auth/login.php  { username, password }
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}

// Protection CSRF (en-tête X-CSRF-Token ou champ _csrf)
Csrf::validerRequete();

// Accepte JSON (fetch) ou formulaire classique
$donnees = lire_json_requete();
if (empty($donnees)) {
    $donnees = $_POST;
}

$erreurs = valider_requis($donnees, [
    'username' => 'Nom d\'utilisateur',
    'password' => 'Mot de passe',
]);
if (!empty($erreurs)) {
    Response::validation($erreurs);
}

try {
    $resultat = Auth::tenterConnexion(nettoyer((string) $donnees['username']), (string) $donnees['password']);

    if ($resultat['success']) {
        $u = Auth::utilisateur();
        Response::success($resultat['message'], [
            'redirect'    => BASE_URL . '/index.php',
            'nom_complet' => $u['nom_complet'],
            'role'        => $u['role_libelle'],
        ]);
    }

    Response::json(false, $resultat['message'], null, null, null, 401);
} catch (Throwable $e) {
    error_log('[API login] ' . $e->getMessage());
    Response::serverError('Connexion impossible pour le moment. Vérifiez que la base de données est installée.');
}
