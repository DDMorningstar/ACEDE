<?php
/**
 * ACEDE — API : création / modification d'une entité territoriale
 * POST /api/territoire/enregistrer.php
 *   { niveau, id?, nom, code?, chef_lieu?, <colonne_parent>? }
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();
requirePermission('territoire.gerer');

$niveaux = require __DIR__ . '/_niveaux.php';
$donnees = lire_json_requete();
$niveau = (string) ($donnees['niveau'] ?? '');
if (!isset($niveaux[$niveau])) {
    Response::error('Niveau territorial inconnu.');
}
$def = $niveaux[$niveau];
$table = $def['table'];

$id = (int) ($donnees['id'] ?? 0);
$nom = nettoyer((string) ($donnees['nom'] ?? ''));
if ($nom === '') {
    Response::validation(['nom' => 'Le nom est obligatoire.']);
}

try {
    $pdo = Database::getInstance();

    // Valeurs des colonnes éditables
    $valeurs = ['nom' => mb_substr($nom, 0, 150)];
    if (in_array('code', $def['colonnes'], true)) {
        $code = strtoupper(nettoyer((string) ($donnees['code'] ?? '')));
        if ($code === '') {
            Response::validation(['code' => 'Le code est obligatoire.']);
        }
        $valeurs['code'] = mb_substr($code, 0, 5);
    }
    if (in_array('chef_lieu', $def['colonnes'], true)) {
        $valeurs['chef_lieu'] = nettoyer((string) ($donnees['chef_lieu'] ?? '')) ?: null;
    }

    // Parents : au moins un requis à la CRÉATION si le niveau en définit.
    // En modification, les parents absents de la requête sont conservés tels quels.
    $parentsFournis = 0;
    foreach ($def['parents'] as $colonne => $niveauParent) {
        $valeurParent = (int) ($donnees[$colonne] ?? 0);
        if ($valeurParent > 0) {
            $parentsFournis++;
            // Vérifier l'existence du parent
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM `' . $niveaux[$niveauParent]['table'] . '` WHERE id = :id AND deleted_at IS NULL');
            $stmt->execute([':id' => $valeurParent]);
            if (!(int) $stmt->fetchColumn()) {
                Response::error('L\'entité parente sélectionnée n\'existe pas.');
            }
            $valeurs[$colonne] = $valeurParent;
        } elseif ($id === 0) {
            $valeurs[$colonne] = null;
        }
    }
    if ($id === 0 && !empty($def['parents']) && $parentsFournis === 0) {
        Response::validation(['parent' => 'Veuillez sélectionner le rattachement parent.']);
    }
    // Province : rattachée d'office à la RDC
    if ($niveau === 'provinces') {
        $valeurs['pays_id'] = 1;
    }

    if ($id > 0) {
        // --- Modification ---
        $stmt = $pdo->prepare("SELECT * FROM `$table` WHERE id = :id AND deleted_at IS NULL");
        $stmt->execute([':id' => $id]);
        $existant = $stmt->fetch();
        if (!$existant) {
            Response::notFound('Entité introuvable.');
        }
        $affectations = implode(', ', array_map(fn ($c) => "`$c` = :$c", array_keys($valeurs)));
        $stmt = $pdo->prepare("UPDATE `$table` SET $affectations WHERE id = :id");
        $stmt->execute(array_merge($valeurs, ['id' => $id]));

        Audit::log('territoire', 'modification', $niveau, $id,
            array_intersect_key($existant, $valeurs), $valeurs);
        Response::success(ucfirst($def['libelle']) . ' modifié(e) avec succès.');
    }

    // --- Création ---
    $colonnesSql = implode(', ', array_map(fn ($c) => "`$c`", array_keys($valeurs)));
    $marqueurs = implode(', ', array_map(fn ($c) => ":$c", array_keys($valeurs)));
    $stmt = $pdo->prepare("INSERT INTO `$table` ($colonnesSql, created_by) VALUES ($marqueurs, :created_by)");
    $stmt->execute(array_merge($valeurs, ['created_by' => Auth::id()]));
    $nouvelId = (int) $pdo->lastInsertId();

    Audit::log('territoire', 'creation', $niveau, $nouvelId, null, $valeurs);
    Response::success(ucfirst($def['libelle']) . ' ajouté(e) avec succès.', ['id' => $nouvelId]);
} catch (Throwable $e) {
    if ((int) $e->getCode() === 23000 || str_contains($e->getMessage(), 'Duplicate')) {
        Response::error('Une entité portant ce nom (ou ce code) existe déjà à ce niveau.');
    }
    error_log('[API territoire/enregistrer] ' . $e->getMessage());
    Response::serverError('Enregistrement impossible.');
}
