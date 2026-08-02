<?php
/**
 * ACEDE — Aperçu et impression d'une carte de membre (format CR80)
 * GET /modules/cartes/imprimer.php?id=N
 *
 * Page autonome (hors layout) optimisée pour l'impression recto/verso.
 * Le QR Code pointe vers la page publique de vérification (verifier.php).
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('cartes.imprimer');

$carteId = (int) ($_GET['id'] ?? 0);
if ($carteId <= 0) {
    http_response_code(400);
    exit('Identifiant de carte manquant.');
}

$pdo = Database::getInstance();
$stmt = $pdo->prepare(
    'SELECT c.*, m.nom, m.postnom, m.prenom, m.sexe, m.date_naissance, m.numero_national,
            m.province_id, p.nom AS province_nom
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
if ($provinceSession !== null && (int) $carte['province_id'] !== $provinceSession) {
    http_response_code(403);
    exit('Cette carte n\'appartient pas à votre province.');
}

$nomParti = (string) param_systeme('nom_parti', 'ACEDE');
$sigle = (string) param_systeme('sigle_parti', 'ACEDE');
$devise = (string) param_systeme('devise_parti', '');
$couleurPrincipale = (string) param_systeme('couleur_principale', '#0033A0');
$couleurSecondaire = (string) param_systeme('couleur_secondaire', '#FFD100');
$urlVerification = BASE_URL . '/verifier.php?jeton=' . urlencode($carte['jeton_qr']);
$nomComplet = trim($carte['nom'] . ' ' . ($carte['postnom'] ?? '') . ' ' . ($carte['prenom'] ?? ''));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Impression carte <?= e($carte['numero_carte']) ?> — <?= e(APP_NAME) ?></title>
    <style>
        :root {
            --principale: <?= e($couleurPrincipale) ?>;
            --secondaire: <?= e($couleurSecondaire) ?>;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #eef1f6; padding: 24px; }
        .barre-outils { max-width: 760px; margin: 0 auto 20px; display: flex; gap: 10px; justify-content: center; }
        .barre-outils button, .barre-outils a {
            border: 0; border-radius: 8px; padding: 10px 18px; font-size: 14px; cursor: pointer;
            text-decoration: none; color: #fff; background: var(--principale);
        }
        .barre-outils a.secondaire { background: #6c757d; }
        .planche { display: flex; flex-wrap: wrap; gap: 24px; justify-content: center; }

        /* Format CR80 : 85,6 mm x 54 mm */
        .carte-cr80 {
            width: 85.6mm; height: 54mm; border-radius: 3mm; overflow: hidden; position: relative;
            background: #fff; box-shadow: 0 6px 18px rgba(0,0,0,.18); color: #16233d;
        }
        .recto .bandeau {
            background: var(--principale); color: #fff; padding: 3mm 4mm 2mm; display: flex;
            align-items: center; gap: 3mm;
        }
        .recto .logo {
            width: 9mm; height: 9mm; border-radius: 50%; background: var(--secondaire);
            color: var(--principale); font-weight: 800; font-size: 4mm; display: flex;
            align-items: center; justify-content: center; flex: 0 0 auto;
        }
        .recto .titre-parti { font-size: 2.6mm; font-weight: 700; line-height: 1.25; }
        .recto .sous-titre { font-size: 2mm; opacity: .85; }
        .recto .corps { display: flex; padding: 3mm 4mm; gap: 4mm; }
        .recto .infos { flex: 1; }
        .recto .libelle { font-size: 1.9mm; text-transform: uppercase; color: #7a8699; letter-spacing: .2mm; }
        .recto .valeur { font-size: 3mm; font-weight: 700; margin-bottom: 1.6mm; }
        .recto .valeur.nom { font-size: 3.4mm; color: var(--principale); }
        .recto .photo {
            width: 17mm; height: 21mm; border: .4mm solid var(--principale); border-radius: 1.5mm;
            display: flex; align-items: center; justify-content: center; font-size: 8mm; color: #b9c2d0;
            background: #f4f6fa;
        }
        .recto .pied {
            position: absolute; bottom: 0; left: 0; right: 0; height: 4mm;
            background: linear-gradient(90deg, var(--principale) 33%, var(--secondaire) 33%, var(--secondaire) 66%, #ce1126 66%);
        }
        .verso { display: flex; flex-direction: column; }
        .verso .haut { padding: 3mm 4mm; display: flex; gap: 4mm; align-items: center; flex: 1; }
        .verso .qr { width: 20mm; height: 20mm; flex: 0 0 auto; }
        .verso .qr img, .verso .qr canvas { width: 20mm !important; height: 20mm !important; }
        .verso .texte { font-size: 2.2mm; line-height: 1.5; color: #3d4a5e; }
        .verso .devise {
            text-align: center; font-size: 2.4mm; font-weight: 700; color: var(--principale);
            padding: 1.5mm; border-top: .3mm dashed #c6cdd8;
        }
        .verso .bande-signature { margin: 0 4mm; height: 6mm; background: #e9edf3; border-radius: 1mm; }
        .verso .signature-libelle { font-size: 1.8mm; color: #7a8699; margin: .8mm 4mm 1.5mm; }

        @media print {
            body { background: #fff; padding: 0; }
            .barre-outils { display: none; }
            .planche { gap: 10mm; }
            .carte-cr80 { box-shadow: none; border: .2mm solid #ccd3dd; }
        }
    </style>
</head>
<body>
    <div class="barre-outils">
        <button type="button" id="btnImprimer">🖨️ Imprimer la carte</button>
        <a class="secondaire" href="<?= e(BASE_URL) ?>/modules/cartes/index.php">← Retour aux cartes</a>
    </div>

    <div class="planche">
        <!-- RECTO -->
        <div class="carte-cr80 recto">
            <div class="bandeau">
                <div class="logo"><?= e(mb_substr($sigle, 0, 2)) ?></div>
                <div>
                    <div class="titre-parti"><?= e($nomParti) ?></div>
                    <div class="sous-titre">Carte de membre — République démocratique du Congo</div>
                </div>
            </div>
            <div class="corps">
                <div class="infos">
                    <div class="libelle">Nom complet</div>
                    <div class="valeur nom"><?= e($nomComplet) ?></div>
                    <div class="libelle">N° national</div>
                    <div class="valeur"><?= e($carte['numero_national'] ?? '—') ?></div>
                    <div style="display:flex; gap:5mm;">
                        <div>
                            <div class="libelle">Sexe</div>
                            <div class="valeur"><?= $carte['sexe'] === 'M' ? 'M' : 'F' ?></div>
                        </div>
                        <div>
                            <div class="libelle">Province</div>
                            <div class="valeur"><?= e($carte['province_nom'] ?? '—') ?></div>
                        </div>
                    </div>
                </div>
                <div class="photo">👤</div>
            </div>
            <div class="pied"></div>
        </div>

        <!-- VERSO -->
        <div class="carte-cr80 verso">
            <div class="haut">
                <div class="qr" id="qrcode"></div>
                <div class="texte">
                    <strong>Carte n° <?= e($carte['numero_carte']) ?></strong><br>
                    Émise le : <?= e(format_date_fr($carte['date_emission'])) ?><br>
                    Expire le : <?= e(format_date_fr($carte['date_expiration'])) ?><br>
                    Scannez le QR Code pour vérifier l'authenticité de cette carte.
                </div>
            </div>
            <div class="bande-signature"></div>
            <div class="signature-libelle">Signature du titulaire</div>
            <div class="devise"><?= e($devise ?: $sigle) ?></div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
    <script>
        new QRCode(document.getElementById('qrcode'), {
            text: <?= json_encode($urlVerification) ?>,
            width: 160,
            height: 160,
            correctLevel: QRCode.CorrectLevel.M
        });

        document.getElementById('btnImprimer').addEventListener('click', function () {
            // Marquer la carte comme imprimée puis lancer l'impression
            fetch(<?= json_encode(BASE_URL . '/api/cartes/action.php') ?>, {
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
