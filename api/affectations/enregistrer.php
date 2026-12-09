<?php
/**
 * ACEDE — API : affecter un membre à une structure avec une fonction
 * POST /api/affectations/enregistrer.php { membre_id, structure_id, fonction_id, date_debut? }
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';
require_once HELPERS_PATH . '/affectations.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();
requirePermission('membres.modifier');

$d = lire_json_requete();
$membreId = (int) ($d['membre_id'] ?? 0);
$structureId = (int) ($d['structure_id'] ?? 0);
$fonctionId = (int) ($d['fonction_id'] ?? 0);
$dateDebut = trim((string) ($d['date_debut'] ?? '')) ?: date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateDebut) || strtotime($dateDebut) === false || $dateDebut > date('Y-m-d')) {
    Response::validation(['date_debut' => 'Date de prise de fonction invalide (pas dans le futur).']);
}

try {
    $pdo = Database::getInstance();

    $membre = charger_membre_autorise($pdo, $membreId);
    if (!$membre) {
        Response::notFound('Membre introuvable ou hors de votre portée.');
    }
    if (in_array($membre['statut'], ['radie', 'decede', 'archive'], true)) {
        Response::validation(['membre_id' => 'Ce membre n\'est plus actif dans le parti.']);
    }
    $structure = affectation_structure_autorisee($pdo, $structureId);
    if (!$structure) {
        Response::forbidden('Structure introuvable ou que vous ne pouvez pas gérer.');
    }
    [$fonction, $erreur] = affectation_verifier_fonction($pdo, $fonctionId, $structure);
    if ($erreur) {
        Response::validation(['fonction_id' => $erreur]);
    }

    // Déjà affecté à ce poste ?
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM affectations_politiques
         WHERE deleted_at IS NULL AND membre_id = :m AND structure_id = :s AND fonction_id = :f
           AND (date_fin IS NULL OR date_fin >= CURDATE())'
    );
    $stmt->execute([':m' => $membreId, ':s' => $structureId, ':f' => $fonctionId]);
    if ((int) $stmt->fetchColumn() > 0) {
        Response::validation(['fonction_id' => 'Ce membre occupe déjà cette fonction dans cette structure.']);
    }

    // Poste à titulaire unique déjà occupé ?
    if (strpos($fonction['code'], 'membre_') !== 0) {
        $stmt = $pdo->prepare(
            "SELECT TRIM(CONCAT(m.nom, ' ', COALESCE(m.prenom, ''))) FROM affectations_politiques ap
             INNER JOIN membres m ON m.id = ap.membre_id AND m.deleted_at IS NULL
             WHERE ap.deleted_at IS NULL AND ap.structure_id = :s AND ap.fonction_id = :f
               AND (ap.date_fin IS NULL OR ap.date_fin >= CURDATE()) LIMIT 1"
        );
        $stmt->execute([':s' => $structureId, ':f' => $fonctionId]);
        $titulaire = $stmt->fetchColumn();
        if ($titulaire !== false) {
            Response::validation(['fonction_id' => 'Le poste « ' . $fonction['nom'] . ' » est déjà occupé par '
                . $titulaire . '. Terminez d\'abord son affectation.']);
        }
    }

    $stmt = $pdo->prepare(
        'INSERT INTO affectations_politiques (membre_id, structure_id, fonction_id, date_debut, est_active, created_by)
         VALUES (:m, :s, :f, :d, 1, :u)'
    );
    $stmt->execute([':m' => $membreId, ':s' => $structureId, ':f' => $fonctionId, ':d' => $dateDebut, ':u' => Auth::id()]);
    $id = (int) $pdo->lastInsertId();

    Audit::log('structures', 'affectation', 'affectation', $id, null, [
        'membre_id' => $membreId, 'structure' => $structure['nom'], 'fonction' => $fonction['nom'], 'date_debut' => $dateDebut,
    ]);
    Response::success($fonction['nom'] . ' — ' . $structure['nom'] . ' : affectation enregistrée.', ['id' => $id]);
} catch (Throwable $e) {
    error_log('[API affectations/enregistrer] ' . $e->getMessage());
    Response::serverError('Affectation impossible.');
}
