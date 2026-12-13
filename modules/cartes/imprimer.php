<?php
/**
 * ACEDE — Aperçu, impression et téléchargement ZIP d'une carte de membre
 * GET /modules/cartes/imprimer.php?id=N
 *
 * Même modèle que design/design.php :
 * génération PNG recto/verso (GD) + archive ZIP téléchargeable.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';
require_once HELPERS_PATH . '/carte_membre.php';

requirePermission('cartes.imprimer');

$carteId = (int) ($_GET['id'] ?? 0);
if ($carteId <= 0) {
    http_response_code(400);
    exit('Identifiant de carte manquant.');
}

$pdo = Database::getInstance();
$stmt = $pdo->prepare(
    'SELECT c.*, m.id AS mid, m.nom, m.postnom, m.prenom, m.numero_national, m.photo, m.province_id,
            p.nom AS province_nom
     FROM cartes_membres c
     INNER JOIN membres m ON m.id = c.membre_id
     LEFT JOIN provinces p ON p.id = m.province_id
     WHERE c.id = :id AND c.deleted_at IS NULL'
);
$stmt->execute([':id' => $carteId]);
$carte = $stmt->fetch();

if (!$carte) {
    http_response_code(404);
    exit('Carte introuvable.');
}
$provinceSession = Auth::provinceAutorisee();
if (($provinceSession !== null && (int) $carte['province_id'] !== $provinceSession)
    || (Auth::entite() !== null && !charger_membre_autorise($pdo, (int) $carte['mid']))) {
    http_response_code(403);
    exit('Cette carte n\'appartient pas à votre province.');
}

$stmt = $pdo->prepare(
    'SELECT f.nom FROM affectations_politiques ap
     INNER JOIN fonctions_politiques f ON f.id = ap.fonction_id
     WHERE ap.membre_id = :mid AND ap.deleted_at IS NULL
       AND (ap.date_fin IS NULL OR ap.date_fin >= CURDATE())
     ORDER BY f.rang ASC, ap.id DESC LIMIT 1'
);
$stmt->execute([':mid' => $carte['mid']]);
$fonction = (string) ($stmt->fetchColumn() ?: 'MEMBRE');

$stmt = $pdo->prepare(
    'SELECT DATE_FORMAT(COALESCE(a.date_adhesion, DATE(a.valide_national_le)), "%d/%m/%Y")
     FROM adhesions a WHERE a.membre_id = :mid AND a.deleted_at IS NULL
     ORDER BY a.id DESC LIMIT 1'
);
$stmt->execute([':mid' => $carte['mid']]);
$dateAdhesion = (string) ($stmt->fetchColumn() ?: format_date_fr($carte['date_emission']));

$sigle = (string) param_systeme('sigle_parti', 'ACEDE');
$numeroCourt = numero_membre_court($carte['numero_national'] ?? null, $sigle);
$nomComplet = mb_strtoupper(trim(
    $carte['nom'] . ' ' . ($carte['postnom'] ?? '') . ' ' . ($carte['prenom'] ?? '')
), 'UTF-8');

$erreurGeneration = null;
$fichiers = null;
try {
    $fichiers = generer_fichiers_carte_membre([
        'carte_id' => $carteId,
        'membre_id' => (int) $carte['mid'],
        'numero_court' => $numeroCourt,
        'nom_complet' => $nomComplet,
        'fonction' => mb_strtoupper($fonction, 'UTF-8'),
        'categorie' => carte_categorie_membre($pdo, (int) $carte['mid']),
        'province' => mb_strtoupper((string) ($carte['province_nom'] ?? '—'), 'UTF-8'),
        'date_adhesion' => $dateAdhesion,
        'photo' => $carte['photo'] ?? null,
        'url_verification' => route('verifier', ['jeton' => $carte['jeton_qr']]),
    ]);
} catch (Throwable $e) {
    error_log('[cartes/imprimer] ' . $e->getMessage());
    $erreurGeneration = $e->getMessage();
}

$urlZip = url('api/cartes/telecharger', ['id' => $carteId, 'type' => 'zip']);
$urlZipPdf = url('api/cartes/telecharger', ['id' => $carteId, 'type' => 'zip_pdf']);
$urlRecto = url('api/cartes/telecharger', ['id' => $carteId, 'type' => 'recto']);
$urlVerso = url('api/cartes/telecharger', ['id' => $carteId, 'type' => 'verso']);
$urlApercuRecto = url('api/cartes/telecharger', ['id' => $carteId, 'type' => 'recto', 'apercu' => 1, 'v' => time()]);
$urlApercuVerso = url('api/cartes/telecharger', ['id' => $carteId, 'type' => 'verso', 'apercu' => 1, 'v' => time()]);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Carte <?= e($carte['numero_carte']) ?> — <?= e(APP_NAME) ?></title>
    <style>
        :root { --bleu: #0033a0; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Arial, Helvetica, sans-serif; background: #e8edf5; padding: 24px; color: #16233d; }
        .barre-outils {
            max-width: 980px; margin: 0 auto 20px;
            display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;
        }
        .barre-outils a, .barre-outils button {
            border: 0; border-radius: 8px; padding: 11px 18px; font-size: 14px; font-weight: 600;
            cursor: pointer; text-decoration: none; color: #fff; background: var(--bleu);
            display: inline-flex; align-items: center; gap: 8px;
        }
        .barre-outils a.secondaire, .barre-outils button.secondaire { background: #6c757d; }
        .barre-outils a.zip { background: #146c43; }
        .info {
            max-width: 980px; margin: 0 auto 16px; text-align: center; color: #5b6b82; font-size: 14px;
        }
        .info strong { color: var(--bleu); }
        .alerte {
            max-width: 980px; margin: 0 auto 16px; padding: 12px 16px;
            background: #fff3cd; border: 1px solid #ffecb5; border-radius: 8px; color: #664d03;
        }
        .planche {
            max-width: 980px; margin: 0 auto;
            display: grid; grid-template-columns: 1fr 1fr; gap: 24px;
        }
        @media (max-width: 900px) { .planche { grid-template-columns: 1fr; } }
        .face h3 {
            font-size: 15px; margin-bottom: 10px; color: var(--bleu); font-weight: 700;
        }
        .face img {
            width: 100%; display: block; border-radius: 12px;
            box-shadow: 0 8px 24px rgba(0,0,0,.16); background: #fff;
        }
        .aide {
            max-width: 980px; margin: 18px auto 0; text-align: center;
            font-size: 12px; color: #6c757d;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .barre-outils, .info, .aide, .alerte, .face h3 { display: none !important; }
            .planche { max-width: none; gap: 8mm; }
            .face img { box-shadow: none; border-radius: 0; }
        }
    </style>
</head>
<body>
<?php require TEMPLATES_PATH . '/loader.php'; ?>
    <div class="barre-outils">
        <button type="button" id="btnImprimer">Imprimer</button>
        <?php if ($fichiers): ?>
            <a class="zip" href="<?= e($urlZip) ?>">Télécharger ZIP (PNG)</a>
            <a class="zip" href="<?= e($urlZipPdf) ?>">Télécharger ZIP (PDF)</a>
            <a class="secondaire" href="<?= e($urlRecto) ?>">Recto PNG</a>
            <a class="secondaire" href="<?= e($urlVerso) ?>">Verso PNG</a>
        <?php endif; ?>
        <a class="secondaire" href="<?= e(route('cartes')) ?>">Retour</a>
    </div>

    <div class="info">
        Membre : <strong><?= e($nomComplet) ?></strong>
        &nbsp;|&nbsp; N° carte : <strong><?= e($numeroCourt) ?></strong>
        <?php if (!empty($carte['numero_national']) && $carte['numero_national'] !== $numeroCourt): ?>
            <span style="opacity:.75;">(ref. <?= e($carte['numero_national']) ?>)</span>
        <?php endif; ?>
    </div>

    <?php if ($erreurGeneration): ?>
        <div class="alerte">Génération impossible : <?= e($erreurGeneration) ?></div>
    <?php elseif ($fichiers): ?>
        <div class="planche">
            <div class="face">
                <h3>Recto</h3>
                <img src="<?= e($urlApercuRecto) ?>" alt="Recto de la carte">
            </div>
            <div class="face">
                <h3>Verso</h3>
                <img src="<?= e($urlApercuVerso) ?>" alt="Verso de la carte">
            </div>
        </div>
        <div class="aide">
            Le ZIP (PNG) contient&nbsp;:
            <code><?= e(basename(dirname($fichiers['zip']))) ?>/<?= e($fichiers['file_base']) ?>_recto.png</code>
            &amp;
            <code><?= e($fichiers['file_base']) ?>_verso.png</code>
            — le ZIP (PDF) contient les mêmes faces en PDF au format carte (85,6 × 54 mm).
        </div>
    <?php endif; ?>

    <script>
        document.getElementById('btnImprimer').addEventListener('click', function () {
            fetch(<?= json_encode(url('api/cartes/action')) ?>, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json; charset=utf-8',
                    'X-CSRF-Token': <?= json_encode(Csrf::token()) ?>
                },
                credentials: 'same-origin',
                body: JSON.stringify({ carte_id: <?= (int) $carteId ?>, action: 'imprimer' })
            }).finally(function () { window.print(); });
        });
    </script>
</body>
</html>
