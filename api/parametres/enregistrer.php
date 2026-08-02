<?php
/**
 * ACEDE — API : modification des paramètres système
 * POST /api/parametres/enregistrer.php  { parametres: { cle: valeur, ... } }
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();
requirePermission('parametres.modifier');

$donnees = lire_json_requete();
$parametres = is_array($donnees['parametres'] ?? null) ? $donnees['parametres'] : [];
if (empty($parametres)) {
    Response::error('Aucun paramètre à enregistrer.');
}

try {
    $pdo = Database::getInstance();

    $existants = $pdo->query(
        'SELECT cle, valeur, type, modifiable FROM parametres_systeme'
    )->fetchAll(PDO::FETCH_UNIQUE);

    $erreurs = [];
    $modifications = [];

    foreach ($parametres as $cle => $valeur) {
        $cle = (string) $cle;
        if (!isset($existants[$cle])) {
            continue; // clé inconnue : ignorée (pas de création via cette API)
        }
        if (!(int) $existants[$cle]['modifiable']) {
            $erreurs[$cle] = 'Ce paramètre n\'est pas modifiable.';
            continue;
        }
        $valeur = nettoyer((string) $valeur);

        // Validation selon le type déclaré
        switch ($existants[$cle]['type']) {
            case 'nombre':
                if ($valeur !== '' && !is_numeric($valeur)) {
                    $erreurs[$cle] = 'Valeur numérique attendue.';
                    continue 2;
                }
                break;
            case 'booleen':
                $valeur = in_array($valeur, ['1', 'true', 'oui'], true) ? '1' : '0';
                break;
            case 'couleur':
                if (!preg_match('/^#[0-9a-fA-F]{6}$/', $valeur)) {
                    $erreurs[$cle] = 'Couleur hexadécimale attendue (ex : #0033A0).';
                    continue 2;
                }
                break;
            case 'json':
                if ($valeur !== '' && json_decode($valeur) === null && $valeur !== 'null') {
                    $erreurs[$cle] = 'JSON invalide.';
                    continue 2;
                }
                break;
        }

        if ($valeur !== (string) $existants[$cle]['valeur']) {
            $modifications[$cle] = ['avant' => $existants[$cle]['valeur'], 'apres' => $valeur];
        }
    }

    if (!empty($erreurs)) {
        Response::validation($erreurs);
    }
    if (empty($modifications)) {
        Response::success('Aucune modification à enregistrer.');
    }

    $pdo->beginTransaction();
    $stmt = $pdo->prepare('UPDATE parametres_systeme SET valeur = :valeur WHERE cle = :cle AND modifiable = 1');
    foreach ($modifications as $cle => $m) {
        $stmt->execute([':valeur' => $m['apres'], ':cle' => $cle]);
    }
    $pdo->commit();

    Audit::log('parametres', 'modification', 'parametres_systeme', null,
        array_map(fn ($m) => $m['avant'], $modifications),
        array_map(fn ($m) => $m['apres'], $modifications));

    Response::success(count($modifications) . ' paramètre(s) mis à jour.');
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[API parametres/enregistrer] ' . $e->getMessage());
    Response::serverError('Enregistrement impossible.');
}
