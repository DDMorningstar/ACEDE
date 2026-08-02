<?php
/**
 * ACEDE — API : création / modification d'une structure du parti
 * POST /api/structures/enregistrer.php
 *   { id?, type_structure_id, nom, code?, parent_id?, province_id?, adresse?, est_active }
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();
requirePermission('structures.gerer');

$d = lire_json_requete();
$id = (int) ($d['id'] ?? 0);

$erreurs = valider_requis($d, ['nom' => 'Nom de la structure', 'type_structure_id' => 'Type de structure']);
if (!empty($erreurs)) {
    Response::validation($erreurs);
}

try {
    $pdo = Database::getInstance();

    $typeId = (int) $d['type_structure_id'];
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM types_structures WHERE id = :id');
    $stmt->execute([':id' => $typeId]);
    if (!(int) $stmt->fetchColumn()) {
        Response::validation(['type_structure_id' => 'Type de structure inconnu.']);
    }

    $parentId = (int) ($d['parent_id'] ?? 0) ?: null;
    if ($parentId !== null) {
        if ($parentId === $id) {
            Response::validation(['parent_id' => 'Une structure ne peut pas être sa propre parente.']);
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM structures_parti WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute([':id' => $parentId]);
        if (!(int) $stmt->fetchColumn()) {
            Response::validation(['parent_id' => 'Structure parente inconnue.']);
        }
    }

    $provinceId = (int) ($d['province_id'] ?? 0) ?: null;
    if ($provinceId !== null) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM provinces WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute([':id' => $provinceId]);
        if (!(int) $stmt->fetchColumn()) {
            Response::validation(['province_id' => 'Province inconnue.']);
        }
    }
    // Les comptes provinciaux ne gèrent que les structures de leur province
    $provinceSession = provinceAutorisee();
    if ($provinceSession !== null && $provinceId !== $provinceSession) {
        Response::forbidden('Vous ne pouvez gérer que les structures de votre province.');
    }

    $valeurs = [
        ':type' => $typeId,
        ':parent' => $parentId,
        ':code' => mb_substr(strtoupper(nettoyer((string) ($d['code'] ?? ''))), 0, 30) ?: null,
        ':nom' => mb_substr(nettoyer((string) $d['nom']), 0, 150),
        ':province' => $provinceId,
        ':adresse' => mb_substr(nettoyer((string) ($d['adresse'] ?? '')), 0, 255) ?: null,
        ':active' => !empty($d['est_active']) ? 1 : 0,
    ];

    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT * FROM structures_parti WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute([':id' => $id]);
        $existante = $stmt->fetch();
        if (!$existante) {
            Response::notFound('Structure introuvable.');
        }
        if ($provinceSession !== null && (int) $existante['province_id'] !== $provinceSession) {
            Response::forbidden();
        }

        $stmt = $pdo->prepare(
            'UPDATE structures_parti
             SET type_structure_id = :type, parent_id = :parent, code = :code, nom = :nom,
                 province_id = :province, adresse = :adresse, est_active = :active
             WHERE id = :id'
        );
        $stmt->execute(array_merge($valeurs, [':id' => $id]));

        Audit::log('structures', 'modification', 'structure', $id, null, $d);
        Response::success('Structure modifiée avec succès.');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO structures_parti
         (type_structure_id, parent_id, code, nom, province_id, adresse, est_active, created_by)
         VALUES (:type, :parent, :code, :nom, :province, :adresse, :active, :uid)'
    );
    $stmt->execute(array_merge($valeurs, [':uid' => Auth::id()]));
    $nouvelId = (int) $pdo->lastInsertId();

    Audit::log('structures', 'creation', 'structure', $nouvelId, null, $d);
    Response::success('Structure créée avec succès.', ['id' => $nouvelId]);
} catch (Throwable $e) {
    if ((int) $e->getCode() === 23000 || str_contains($e->getMessage(), 'Duplicate')) {
        Response::error('Une structure portant ce code existe déjà.');
    }
    error_log('[API structures/enregistrer] ' . $e->getMessage());
    Response::serverError('Enregistrement impossible.');
}
