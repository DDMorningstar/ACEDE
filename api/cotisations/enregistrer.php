<?php
/**
 * ACEDE — API : encaisser une cotisation
 * POST { membre_id, annee, mois?, montant, mode, reference?, date_paiement, observation? }
 * Le membre doit être dans la portée du compte ; la devise est celle du tarif
 * de sa catégorie.
 */
require __DIR__ . '/_entete.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();
requirePermission('cotisations.encaisser');

$d = lire_json_requete();
$pdo = Database::getInstance();
$membre = charger_membre_autorise($pdo, (int) ($d['membre_id'] ?? 0));
if (!$membre) {
    Response::error('Membre introuvable ou hors de votre portée.', 404);
}
if (in_array($membre['statut'], ['radie', 'decede', 'archive'], true)) {
    Response::error('Ce membre n\'est plus concerné par les cotisations.');
}

$erreurs = [];
$annee = (int) ($d['annee'] ?? 0);
if ($annee < 2000 || $annee > (int) date('Y') + 1) {
    $erreurs['annee'] = 'Année invalide.';
}
$mois = isset($d['mois']) && $d['mois'] !== '' && $d['mois'] !== null ? (int) $d['mois'] : null;
if ($mois !== null && ($mois < 1 || $mois > 12)) {
    $erreurs['mois'] = 'Mois invalide.';
}
$montant = round((float) ($d['montant'] ?? 0), 2);
if ($montant <= 0 || $montant > 100000000) {
    $erreurs['montant'] = 'Le montant doit être supérieur à zéro.';
}
$mode = (string) ($d['mode'] ?? '');
if (!isset(cotisation_modes()[$mode])) {
    $erreurs['mode'] = 'Mode de paiement invalide.';
}
$reference = mb_substr(nettoyer((string) ($d['reference'] ?? '')), 0, 100);
if ($mode === 'mobile_money' && $reference === '') {
    $erreurs['reference'] = 'La référence de la transaction Mobile Money est obligatoire.';
}
$date = (string) ($d['date_paiement'] ?? '');
$dt = DateTime::createFromFormat('Y-m-d', $date);
if (!$dt || $dt->format('Y-m-d') !== $date || $date > date('Y-m-d')) {
    $erreurs['date_paiement'] = 'Date de paiement invalide (pas dans le futur).';
}
if ($erreurs) {
    Response::validation($erreurs);
}
$observation = mb_substr(nettoyer((string) ($d['observation'] ?? '')), 0, 255);

try {
    $stmt = $pdo->prepare('SELECT devise FROM cotisation_tarifs WHERE categorie = ?');
    $stmt->execute([$membre['categorie']]);
    $devise = (string) ($stmt->fetchColumn() ?: 'CDF');

    if ($reference !== '') {
        $stmt = $pdo->prepare('SELECT numero_recu FROM cotisations WHERE reference = ? AND mode = ? AND annule_le IS NULL LIMIT 1');
        $stmt->execute([$reference, $mode]);
        if ($existant = $stmt->fetchColumn()) {
            Response::error('Cette référence de paiement est déjà enregistrée (reçu ' . $existant . ').', 409);
        }
    }

    $pdo->beginTransaction();
    $numero = generer_numero($pdo, 'cotisations', 'numero_recu', 'REC');
    $stmt = $pdo->prepare(
        'INSERT INTO cotisations (numero_recu, membre_id, province_id, annee, mois, montant, devise, mode,
                                  reference, date_paiement, observation, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$numero, (int) $membre['id'], $membre['province_id'], $annee, $mois, $montant, $devise, $mode,
                    $reference ?: null, $date, $observation ?: null, Auth::id()]);
    $id = (int) $pdo->lastInsertId();
    $pdo->commit();

    Audit::log('cotisations', 'encaissement', 'cotisations', $id, null, [
        'membre_id' => (int) $membre['id'], 'numero_recu' => $numero, 'annee' => $annee,
        'montant' => $montant, 'devise' => $devise, 'mode' => $mode,
    ]);
    Response::success('Cotisation enregistrée : reçu ' . $numero . '.', ['id' => $id, 'numero_recu' => $numero]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[API cotisations/enregistrer] ' . $e->getMessage());
    Response::serverError('Enregistrement de la cotisation impossible.');
}
