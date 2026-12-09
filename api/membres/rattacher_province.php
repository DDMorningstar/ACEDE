<?php
/**
 * ACEDE — API : rattachement de membres à une province (national uniquement)
 * POST /api/membres/rattacher_province.php  { membre_ids: [..], province_id }
 *
 * Sert à remettre de l'ordre dans les données : membres importés sans
 * province, ou enregistrés dans la mauvaise province. Les dossiers
 * d'adhésion des membres suivent leur nouvelle province, pour que les
 * comptes provinciaux concernés les voient et les traitent.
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
if (!Auth::estNational()) {
    Response::forbidden('Le rattachement de membres à une province est réservé au niveau national.');
}

$d = lire_json_requete();
$membreIds = array_values(array_unique(array_filter(array_map('intval', (array) ($d['membre_ids'] ?? [])))));
$provinceId = (int) ($d['province_id'] ?? 0);
if (!$membreIds) {
    Response::validation(['membre_ids' => 'Sélectionnez au moins un membre.']);
}
if (count($membreIds) > 500) {
    Response::validation(['membre_ids' => 'Maximum 500 membres par opération.']);
}

try {
    $pdo = Database::getInstance();

    $stmt = $pdo->prepare('SELECT nom FROM provinces WHERE id = :id AND deleted_at IS NULL');
    $stmt->execute([':id' => $provinceId]);
    $provinceNom = $stmt->fetchColumn();
    if ($provinceNom === false) {
        Response::validation(['province_id' => 'Choisissez une province valide.']);
    }

    $marqueurs = implode(',', array_fill(0, count($membreIds), '?'));
    $stmt = $pdo->prepare("SELECT id, province_id FROM membres WHERE id IN ($marqueurs) AND deleted_at IS NULL");
    $stmt->execute($membreIds);
    $avant = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $ids = array_keys($avant);
    if (!$ids) {
        Response::notFound('Aucun des membres sélectionnés n\'a été trouvé.');
    }
    $marqueurs = implode(',', array_fill(0, count($ids), '?'));

    $pdo->beginTransaction();
    $stmt = $pdo->prepare("UPDATE membres SET province_id = ? WHERE id IN ($marqueurs)");
    $stmt->execute(array_merge([$provinceId], $ids));
    $stmt = $pdo->prepare("UPDATE adhesions SET province_id = ? WHERE deleted_at IS NULL AND membre_id IN ($marqueurs)");
    $stmt->execute(array_merge([$provinceId], $ids));
    $dossiers = $stmt->rowCount();
    $pdo->commit();

    Audit::log('membres', 'rattachement_province', 'province', $provinceId,
        ['membres' => $avant], ['province_id' => $provinceId, 'province' => $provinceNom, 'membres' => $ids]);

    Response::success(
        count($ids) . ' membre(s) rattaché(s) à la province ' . $provinceNom
            . ($dossiers ? ' (' . $dossiers . ' dossier(s) d\'adhésion mis à jour)' : '') . '.',
        ['membres' => count($ids), 'dossiers' => $dossiers]
    );
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[API membres/rattacher_province] ' . $e->getMessage());
    Response::serverError('Rattachement impossible.');
}
