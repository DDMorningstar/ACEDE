<?php
/**
 * ACEDE — Vérification publique d'une carte de membre (QR Code)
 * GET /verifier.php?jeton=xxxx
 *
 * Page PUBLIQUE (sans authentification) : affiche uniquement le strict
 * nécessaire (nom, numéro de carte, validité) et journalise chaque tentative
 * dans verifications_cartes.
 */
require_once __DIR__ . '/config/config.php';

$jeton = substr((string) ($_GET['jeton'] ?? ''), 0, 64);
$resultat = null;   // valide | invalide | expiree | annulee
$carte = null;

if ($jeton !== '') {
    try {
        $pdo = Database::getInstance();
        $stmt = $pdo->prepare(
            'SELECT c.id, c.numero_carte, c.statut, c.date_emission, c.date_expiration,
                    m.id AS membre_id, m.categorie, m.nom, m.postnom, m.prenom, m.numero_national, m.statut AS statut_membre,
                    p.nom AS province_nom
             FROM cartes_membres c
             INNER JOIN membres m ON m.id = c.membre_id
             LEFT JOIN provinces p ON p.id = m.province_id
             WHERE c.jeton_qr = :jeton AND c.deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([':jeton' => $jeton]);
        $carte = $stmt->fetch() ?: null;

        if (!$carte) {
            $resultat = 'invalide';
        } elseif (in_array($carte['statut'], ['annulee', 'remplacee'], true)) {
            $resultat = 'annulee';
        } elseif (strtotime($carte['date_expiration']) < strtotime(date('Y-m-d'))
                  || $carte['statut'] === 'expiree') {
            $resultat = 'expiree';
        } elseif (!in_array($carte['statut_membre'], ['actif'], true)) {
            $resultat = 'annulee';
        } else {
            $resultat = 'valide';
        }

        // Cotisation de l'année en cours (si un montant est fixé pour sa catégorie)
        $cotisation = null;
        if ($carte && $resultat === 'valide') {
            try {
                $stmt = $pdo->prepare(
                    "SELECT t.montant * CASE t.periodicite WHEN 'mensuelle' THEN 12 WHEN 'trimestrielle' THEN 4 ELSE 1 END AS du,
                            (SELECT COALESCE(SUM(c.montant), 0) FROM cotisations c
                              WHERE c.membre_id = :m AND c.annee = :a AND c.annule_le IS NULL) AS paye
                     FROM cotisation_tarifs t WHERE t.categorie = :cat"
                );
                $stmt->execute([':m' => $carte['membre_id'], ':a' => (int) date('Y'), ':cat' => $carte['categorie']]);
                $ligne = $stmt->fetch();
                if ($ligne && (float) $ligne['du'] > 0) {
                    $cotisation = (float) $ligne['paye'] >= (float) $ligne['du'];
                }
            } catch (Throwable $e) {
                $cotisation = null; // module pas encore migré
            }
        }
        // Journalisation de la vérification
        $stmt = $pdo->prepare(
            'INSERT INTO verifications_cartes (carte_id, jeton_saisi, resultat, ip, user_agent)
             VALUES (:cid, :jeton, :resultat, :ip, :ua)'
        );
        $stmt->execute([
            ':cid' => $carte['id'] ?? null,
            ':jeton' => $jeton,
            ':resultat' => $resultat,
            ':ip' => client_ip(),
            ':ua' => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
        ]);
    } catch (Throwable $e) {
        error_log('[verifier.php] ' . $e->getMessage());
        $resultat = null;
        $carte = null;
    }
}

$configs = [
    'valide'   => ['#198754', '✔', 'Carte authentique',
                   'Cette carte de membre est valide et authentique.'],
    'expiree'  => ['#fd7e14', '⏱', 'Carte expirée',
                   'Cette carte est authentique mais sa période de validité est dépassée.'],
    'annulee'  => ['#ce1126', '✖', 'Carte non valide',
                   'Cette carte a été annulée, remplacée ou son titulaire n\'est plus actif.'],
    'invalide' => ['#ce1126', '✖', 'Carte inconnue',
                   'Aucune carte ne correspond à ce code. Il peut s\'agir d\'une contrefaçon.'],
];
$nomParti = (string) param_systeme('nom_parti', 'ACEDE');
$sigle = (string) param_systeme('sigle_parti', 'ACEDE');
$couleurPrincipale = (string) param_systeme('couleur_principale', '#0033a0');
$couleurSecondaire = (string) param_systeme('couleur_secondaire', '#ffd100');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $couleurPrincipale)) { $couleurPrincipale = '#0033a0'; }
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $couleurSecondaire)) { $couleurSecondaire = '#ffd100'; }
$couleurFoncee = melanger_couleur($couleurPrincipale, '#000000', 0.4);
$logoParti = param_systeme('logo_parti');
$logoParti = ($logoParti && is_file(ROOT_PATH . '/' . ltrim($logoParti, '/')))
    ? BASE_URL . '/' . ltrim($logoParti, '/') . '?v=' . filemtime(ROOT_PATH . '/' . ltrim($logoParti, '/'))
    : null;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vérification de carte — <?= e($sigle) ?></title>
    <?= branding_head('Vérification de carte') ?>
    <?= branding_styles() ?>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Segoe UI', Arial, sans-serif; min-height: 100vh; display: flex;
            align-items: center; justify-content: center; padding: 20px;
            background: linear-gradient(135deg, <?= e($couleurPrincipale) ?> 0%, <?= e($couleurFoncee) ?> 100%);
        }
        .panneau {
            background: #fff; border-radius: 16px; max-width: 430px; width: 100%;
            box-shadow: 0 18px 50px rgba(0,0,0,.35); overflow: hidden;
        }
        .entete { background: <?= e($couleurPrincipale) ?>; color: #fff; text-align: center; padding: 22px 20px; }
        .entete .logo {
            width: 52px; height: 52px; border-radius: 50%; background: <?= e($couleurSecondaire) ?>; color: <?= e($couleurPrincipale) ?>;
            font-weight: 800; font-size: 20px; display: inline-flex; align-items: center;
            justify-content: center; margin-bottom: 8px; object-fit: contain;
        }
        img.logo { background: #fff; padding: 3px; }
        .entete h1 { font-size: 17px; }
        .entete p { font-size: 12px; opacity: .8; margin-top: 3px; }
        .corps { padding: 26px 24px; text-align: center; }
        .pastille {
            width: 74px; height: 74px; border-radius: 50%; color: #fff; font-size: 34px;
            display: inline-flex; align-items: center; justify-content: center; margin-bottom: 14px;
        }
        .titre-resultat { font-size: 20px; font-weight: 700; margin-bottom: 6px; }
        .texte-resultat { font-size: 14px; color: #5b6779; margin-bottom: 18px; }
        .details {
            text-align: left; background: #f4f6fa; border-radius: 10px; padding: 14px 16px;
            font-size: 14px; color: #23324d;
        }
        .details div { display: flex; justify-content: space-between; gap: 12px; padding: 4px 0; }
        .details .libelle { color: #7a8699; }
        .formulaire { display: flex; gap: 8px; margin-top: 16px; }
        .formulaire input {
            flex: 1; border: 1px solid #ccd3dd; border-radius: 8px; padding: 10px 12px; font-size: 14px;
        }
        .formulaire button {
            border: 0; border-radius: 8px; background: <?= e($couleurPrincipale) ?>; color: #fff; padding: 10px 16px;
            font-size: 14px; cursor: pointer;
        }
        .pied { text-align: center; font-size: 11px; color: #93a0b4; padding: 0 20px 20px; }
    </style>
</head>
<body>
<?php require TEMPLATES_PATH . '/loader.php'; ?>
    <div class="panneau">
        <div class="entete">
            <?php if ($logoParti): ?>
                <img class="logo" src="<?= e($logoParti) ?>" alt="<?= e($sigle) ?>">
            <?php else: ?>
                <div class="logo"><?= e(mb_substr($sigle, 0, 2)) ?></div>
            <?php endif; ?>
            <h1><?= e($nomParti) ?></h1>
            <p>Service de vérification des cartes de membre</p>
        </div>
        <div class="corps">
            <?php if ($resultat !== null): [$couleur, $icone, $titre, $texte] = $configs[$resultat]; ?>
                <div class="pastille" style="background: <?= e($couleur) ?>;"><?= e($icone) ?></div>
                <div class="titre-resultat" style="color: <?= e($couleur) ?>;"><?= e($titre) ?></div>
                <div class="texte-resultat"><?= e($texte) ?></div>

                <?php if ($carte && $resultat !== 'invalide'): ?>
                    <div class="details">
                        <div><span class="libelle">Titulaire</span>
                            <strong><?= e(trim($carte['nom'] . ' ' . ($carte['postnom'] ?? '') . ' ' . ($carte['prenom'] ?? ''))) ?></strong></div>
                        <div><span class="libelle">N° membre</span>
                            <strong><?= e($carte['numero_national'] ?? '—') ?></strong></div>
                        <div><span class="libelle">N° carte</span>
                            <strong><?= e($carte['numero_carte']) ?></strong></div>
                        <div><span class="libelle">Province</span>
                            <strong><?= e($carte['province_nom'] ?? '—') ?></strong></div>
                        <div><span class="libelle">Validité</span>
                            <strong><?= e(format_date_fr($carte['date_emission'])) ?> → <?= e(format_date_fr($carte['date_expiration'])) ?></strong></div>
                        <?php if (isset($cotisation) && $cotisation !== null): ?>
                            <div><span class="libelle">Cotisation <?= (int) date('Y') ?></span>
                                <strong style="color: <?= $cotisation ? '#198754' : '#fd7e14' ?>"><?= $cotisation ? 'En règle' : 'Non à jour' ?></strong></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="pastille" style="background: <?= e($couleurPrincipale) ?>;">🔍</div>
                <div class="titre-resultat">Vérifier une carte</div>
                <div class="texte-resultat">
                    Scannez le QR Code au dos de la carte ou saisissez le code de vérification ci-dessous.
                </div>
            <?php endif; ?>

            <form class="formulaire" method="get" action="">
                <input type="text" name="jeton" maxlength="64" placeholder="Code de vérification"
                       value="<?= e($jeton) ?>" required>
                <button type="submit">Vérifier</button>
            </form>
        </div>
        <div class="pied">
            Chaque vérification est journalisée. En cas de doute, contactez le secrétariat du parti.
        </div>
    </div>
</body>
</html>
