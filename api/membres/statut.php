<?php
/**
 * ACEDE — API : changement de statut d'un membre
 * POST /api/membres/statut.php  { id, action: suspendre|reactiver|decede|radier, motif? }
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();
requirePermission('membres.suspendre');

$donnees = lire_json_requete();
$id = (int) ($donnees['id'] ?? 0);
$action = (string) ($donnees['action'] ?? '');
$motif = nettoyer((string) ($donnees['motif'] ?? ''));

$transitions = [
    'suspendre' => 'suspendu',
    'reactiver' => 'actif',
    'decede'    => 'decede',
    'radier'    => 'radie',
];
if ($id <= 0 || !isset($transitions[$action])) {
    Response::error('Requête invalide.');
}

try {
    $pdo = Database::getInstance();
    $membre = charger_membre_autorise($pdo, $id);
    if (!$membre) {
        Response::notFound('Membre introuvable ou hors de votre portée.');
    }

    $nouveauStatut = $transitions[$action];
    if ($membre['statut'] === $nouveauStatut) {
        Response::error('Le membre est déjà dans ce statut.');
    }
    if ($action === 'reactiver' && !in_array($membre['statut'], ['suspendu', 'radie'], true)) {
        Response::error('Seul un membre suspendu ou radié peut être réactivé.');
    }

    $stmt = $pdo->prepare(
        "UPDATE membres SET statut = :statut, statut_vital = :vital WHERE id = :id"
    );
    $stmt->execute([
        ':statut' => $nouveauStatut,
        ':vital'  => $nouveauStatut === 'decede' ? 'decede' : 'vivant',
        ':id'     => $id,
    ]);

    Audit::log('membres', $action, 'membre', $id,
        ['statut' => $membre['statut']],
        ['statut' => $nouveauStatut, 'motif' => $motif ?: null]);

    Response::success('Statut du membre mis à jour.');
} catch (Throwable $e) {
    error_log('[API membres/statut] ' . $e->getMessage());
    Response::serverError('Impossible de modifier le statut du membre.');
}
