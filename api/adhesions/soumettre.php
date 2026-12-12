<?php
/**
 * ACEDE — API : soumission d'un dossier d'adhésion pour vérification
 * POST /api/adhesions/soumettre.php  { adhesion_id }
 *
 * brouillon / incomplet  -> soumis
 * retourne_correction    -> corrige
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();
requirePermission('membres.creer');

$donnees = lire_json_requete();
$adhesionId = (int) ($donnees['adhesion_id'] ?? 0);
if ($adhesionId <= 0) {
    Response::error('Identifiant du dossier manquant.');
}

try {
    $pdo = Database::getInstance();

    $stmt = $pdo->prepare(
        'SELECT a.*, s.code AS statut_code FROM adhesions a
         INNER JOIN statuts_adhesion s ON s.id = a.statut_id
         WHERE a.id = :id AND a.deleted_at IS NULL'
    );
    $stmt->execute([':id' => $adhesionId]);
    $adhesion = $stmt->fetch();
    if (!$adhesion) {
        Response::notFound('Dossier introuvable.');
    }

    // Portée : même province / mêmes saisies pour les OPS
    $provinceSession = provinceAutorisee();
    if ($provinceSession !== null && (int) $adhesion['province_id'] !== $provinceSession) {
        Response::forbidden();
    }
    if (Auth::entite() !== null && !charger_membre_autorise($pdo, (int) $adhesion['membre_id'])) {
        Response::forbidden('Ce dossier n\'appartient pas à votre entité.');
    }
    if (Auth::aRole('ops_provincial') && (int) $adhesion['created_by'] !== Auth::id()) {
        Response::forbidden();
    }

    if (!in_array($adhesion['statut_code'], ['brouillon', 'incomplet', 'retourne_correction'], true)) {
        Response::error('Ce dossier ne peut pas être soumis (statut actuel : ' . $adhesion['statut_code'] . ').');
    }

    $codeCible = $adhesion['statut_code'] === 'retourne_correction' ? 'corrige' : 'soumis';
    $statuts = $pdo->query('SELECT code, id FROM statuts_adhesion')->fetchAll(PDO::FETCH_KEY_PAIR);

    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        'UPDATE adhesions SET statut_id = :statut, soumis_par = :uid, soumis_le = NOW() WHERE id = :id'
    );
    $stmt->execute([':statut' => $statuts[$codeCible], ':uid' => Auth::id(), ':id' => $adhesionId]);

    $stmt = $pdo->prepare(
        'INSERT INTO historique_statuts_adhesion (adhesion_id, ancien_statut_id, nouveau_statut_id, modifie_par)
         VALUES (:aid, :ancien, :nouveau, :uid)'
    );
    $stmt->execute([
        ':aid' => $adhesionId,
        ':ancien' => $adhesion['statut_id'],
        ':nouveau' => $statuts[$codeCible],
        ':uid' => Auth::id(),
    ]);
    $pdo->commit();

    // Notifier les administrateurs de la province
    $stmt = $pdo->prepare(
        "SELECT u.id FROM utilisateurs u
         INNER JOIN utilisateur_roles ur ON ur.utilisateur_id = u.id
         INNER JOIN roles r ON r.id = ur.role_id
         WHERE r.code = 'admin_provincial' AND u.province_id = :province
           AND u.actif = 1 AND u.deleted_at IS NULL"
    );
    $stmt->execute([':province' => $adhesion['province_id']]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $adminId) {
        notifier((int) $adminId, 'Dossier soumis',
            'Le dossier ' . $adhesion['numero_dossier'] . ' attend votre vérification.',
            'info', route('validation'));
    }

    Audit::log('membres', 'soumission', 'adhesion', $adhesionId,
        ['statut' => $adhesion['statut_code']], ['statut' => $codeCible]);

    Response::success('Dossier ' . $adhesion['numero_dossier'] . ' soumis pour vérification.');
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[API adhesions/soumettre] ' . $e->getMessage());
    Response::serverError('Soumission impossible.');
}
