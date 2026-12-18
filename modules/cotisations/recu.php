<?php
/**
 * ACEDE — Reçu de cotisation imprimable (A5).
 * GET ?id=  — le membre doit être dans la portée du compte.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';
require_once HELPERS_PATH . '/cotisations.php';

requirePermission('cotisations.voir');

$pdo = Database::getInstance();
$stmt = $pdo->prepare(
    'SELECT c.*, u.username AS encaisse_par, p.nom AS province
     FROM cotisations c
     LEFT JOIN utilisateurs u ON u.id = c.created_by
     LEFT JOIN provinces p ON p.id = c.province_id
     WHERE c.id = ?'
);
$stmt->execute([(int) ($_GET['id'] ?? 0)]);
$c = $stmt->fetch();
$membre = $c ? charger_membre_autorise($pdo, (int) $c['membre_id']) : null;
if (!$c || !$membre) {
    http_response_code(404);
    exit('Reçu introuvable.');
}

$sigle = (string) (param_systeme('sigle_parti', 'ACEDE') ?: 'ACEDE');
$nomParti = (string) param_systeme('nom_parti', $sigle);
$logo = param_systeme('logo_parti');
$logo = ($logo && is_file(ROOT_PATH . '/' . ltrim($logo, '/'))) ? BASE_URL . '/' . ltrim($logo, '/') : null;
$moisNoms = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$periode = ($c['mois'] ? $moisNoms[(int) $c['mois']] . ' ' : '') . $c['annee'];
$nom = trim($membre['nom'] . ' ' . ($membre['postnom'] ?? '') . ' ' . ($membre['prenom'] ?? ''));
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Reçu <?= e($c['numero_recu']) ?></title>
<style>
    @page { size: A5 landscape; margin: 10mm; }
    body { font-family: Arial, sans-serif; color: #1a1a1a; margin: 0; padding: 16px; }
    .recu { border: 2px solid #1d3b7a; border-radius: 8px; padding: 16px 20px; max-width: 720px; margin: auto; position: relative; }
    .entete { display: flex; align-items: center; gap: 14px; border-bottom: 1px solid #ccc; padding-bottom: 10px; margin-bottom: 12px; }
    .entete img { height: 56px; }
    .entete h1 { font-size: 18px; margin: 0; }
    .entete .num { margin-left: auto; text-align: right; font-size: 13px; }
    table { width: 100%; border-collapse: collapse; font-size: 14px; }
    td { padding: 5px 0; vertical-align: top; }
    td:first-child { width: 38%; color: #555; }
    .montant { font-size: 22px; font-weight: bold; color: #1d3b7a; }
    .pied { display: flex; justify-content: space-between; margin-top: 26px; font-size: 12px; color: #555; }
    .annule { position: absolute; top: 40%; left: 15%; font-size: 60px; color: rgba(200,0,0,.25); transform: rotate(-18deg); font-weight: bold; }
    .actions { text-align: center; margin-top: 14px; }
    @media print { .actions { display: none; } body { padding: 0; } }
</style>
</head>
<body>
<div class="recu">
    <?php if ($c['annule_le']): ?><div class="annule">ANNULÉ</div><?php endif; ?>
    <div class="entete">
        <?php if ($logo): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?>
        <div><h1><?= e($nomParti) ?></h1><div style="font-size:13px">Reçu de cotisation</div></div>
        <div class="num"><strong><?= e($c['numero_recu']) ?></strong><br><?= e(date('d/m/Y', strtotime($c['date_paiement']))) ?></div>
    </div>
    <table>
        <tr><td>Membre</td><td><strong><?= e($nom) ?></strong></td></tr>
        <tr><td>N° de membre</td><td><?= e($membre['numero_national'] ?? '—') ?></td></tr>
        <tr><td>Catégorie</td><td><?= e(libelle_categorie_membre($membre['categorie'] ?? null)) ?></td></tr>
        <tr><td>Province</td><td><?= e($c['province'] ?? '—') ?></td></tr>
        <tr><td>Période couverte</td><td><?= e($periode) ?></td></tr>
        <tr><td>Mode de paiement</td><td><?= e(cotisation_modes()[$c['mode']] ?? $c['mode']) ?><?= $c['reference'] ? ' — réf. ' . e($c['reference']) : '' ?></td></tr>
        <?php if ($c['observation']): ?><tr><td>Observation</td><td><?= e($c['observation']) ?></td></tr><?php endif; ?>
        <tr><td>Montant reçu</td><td class="montant"><?= e(number_format((float) $c['montant'], 2, ',', ' ')) ?> <?= e($c['devise']) ?></td></tr>
    </table>
    <div class="pied">
        <div>Encaissé par : <?= e($c['encaisse_par'] ?? '—') ?></div>
        <div>Signature et cachet : ____________________</div>
    </div>
</div>
<div class="actions"><button onclick="window.print()">Imprimer</button></div>
</body>
</html>
