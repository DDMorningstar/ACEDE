<?php
/**
 * ACEDE — API : annuler une cotisation (erreur de saisie). Le paiement reste
 * dans le journal, marqué annulé, avec le motif et l'auteur.
 * POST { id, motif }
 */
require __DIR__ . '/_entete.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();
requirePermission('cotisations.encaisser');

$d = lire_json_requete();
$motif = mb_substr(nettoyer((string) ($d['motif'] ?? '')), 0, 255);
if (mb_strlen($motif) < 5) {
    Response::validation(['motif' => 'Indiquez le motif de l\'annulation.']);
}
$pdo = Database::getInstance();
$stmt = $pdo->prepare('SELECT * FROM cotisations WHERE id = ?');
$stmt->execute([(int) ($d['id'] ?? 0)]);
$cotisation = $stmt->fetch();
if (!$cotisation || !charger_membre_autorise($pdo, (int) $cotisation['membre_id'])) {
    Response::error('Cotisation introuvable ou hors de votre portée.', 404);
}
if ($cotisation['annule_le'] !== null) {
    Response::error('Cette cotisation est déjà annulée.');
}
$pdo->prepare('UPDATE cotisations SET annule_le = NOW(), annule_par = ?, motif_annulation = ? WHERE id = ? AND annule_le IS NULL')
    ->execute([Auth::id(), $motif, (int) $cotisation['id']]);
Audit::log('cotisations', 'annulation', 'cotisations', (int) $cotisation['id'], $cotisation, ['motif' => $motif]);
Response::success('Reçu ' . $cotisation['numero_recu'] . ' annulé.');
