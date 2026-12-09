<?php
/**
 * ACEDE — API : changer la catégorie d'un ou plusieurs membres
 * POST /api/membres/categorie.php  { membre_ids: [..], categorie }
 *
 * Réglage direct, sans passer par le formulaire d'adhésion (qui créerait un
 * dossier pour les membres importés sans dossier). Chaque membre est
 * contrôlé selon la portée de l'utilisateur (province, saisies de l'OPS).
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
$categorie = (string) ($d['categorie'] ?? '');
$membreIds = array_values(array_unique(array_filter(array_map('intval', (array) ($d['membre_ids'] ?? [])))));
if (!array_key_exists($categorie, categories_membre())) {
    Response::validation(['categorie' => 'Catégorie inconnue.']);
}
if (!$membreIds) {
    Response::validation(['membre_ids' => 'Sélectionnez au moins un membre.']);
}
if (count($membreIds) > 500) {
    Response::validation(['membre_ids' => 'Maximum 500 membres par opération.']);
}

try {
    $pdo = Database::getInstance();
    $autorises = [];
    $avant = [];
    foreach ($membreIds as $id) {
        $membre = charger_membre_autorise($pdo, $id);
        if ($membre) {
            $autorises[] = $id;
            $avant[$id] = $membre['categorie'] ?? null;
        }
    }
    if (!$autorises) {
        Response::forbidden('Aucun des membres sélectionnés n\'est dans votre portée.');
    }

    $marqueurs = implode(',', array_fill(0, count($autorises), '?'));
    $stmt = $pdo->prepare("UPDATE membres SET categorie = ? WHERE id IN ($marqueurs)");
    $stmt->execute(array_merge([$categorie], $autorises));

    $libelle = libelle_categorie_membre($categorie);
    Audit::log('membres', 'categorie', 'membre', count($autorises) === 1 ? $autorises[0] : null,
        ['categories' => $avant], ['categorie' => $categorie, 'membres' => $autorises]);

    $ignores = count($membreIds) - count($autorises);
    Response::success(
        count($autorises) . ' membre(s) passé(s) en « ' . $libelle . ' »'
            . ($ignores ? ' (' . $ignores . ' hors de votre portée ignoré(s))' : '') . '.',
        ['membres' => count($autorises), 'categorie' => $categorie, 'libelle' => $libelle]
    );
} catch (Throwable $e) {
    error_log('[API membres/categorie] ' . $e->getMessage());
    Response::serverError('Changement de catégorie impossible.');
}
