<?php
// Ordre des includes
require_once __DIR__ . '/vendor/autoload.php';
require_once 'includes/config.php';
require_once 'includes/auth.php';
require_once 'includes/header.php';

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Output\QRGdImagePNG;

// Récupération des IDs via GET
$id_proprietaire = $_GET['id'] ?? null;
$id_engin = $_GET['id_engin'] ?? null;

if (!$id_proprietaire || !$id_engin) {
    $_SESSION['error'] = "Paramètres manquants.";
    redirect('dashboard.php');
}

// Récupérer les données du propriétaire
$stmt = $pdo->prepare("SELECT * FROM proprietaires WHERE id = ?");
$stmt->execute([$id_proprietaire]);
$proprietaire = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$proprietaire) {
    $_SESSION['error'] = "Propriétaire introuvable.";
    redirect('proprietaire.php');
}

// Récupérer les données de l'engin lié au propriétaire
$stmt = $pdo->prepare("SELECT * FROM engins WHERE id_proprietaire = ? AND id = ?");
$stmt->execute([$id_proprietaire, $id_engin]);
$engin = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$engin) {
    $_SESSION['error'] = "Engin introuvable.";
    redirect('engins.php');
}

// ── Nom de fichier basé sur le propriétaire + la plaque ──
$raw_nom    = ($proprietaire['nom'] ?? '') . '_' . ($proprietaire['prenom'] ?? '');
$raw_plaque = $engin['numero_plaque'] ?? 'PLAQUE';
// Translittération UTF-8 → ASCII puis suppression des caractères non sûrs
$safe_nom    = trim(preg_replace('/[^A-Za-z0-9]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $raw_nom)), '_');
$safe_plaque = trim(preg_replace('/[^A-Za-z0-9]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $raw_plaque)), '_');
$fileBase    = $safe_nom . '_' . $safe_plaque;

// ── Dossier uploads/<NOM_Prenom>/ ────────────────────────────────────────────
$uploadDir = __DIR__ . '/uploads/' . $safe_nom;
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Chargement de la police
$font = __DIR__ . '/fonts/arial.ttf';
if (!file_exists($font)) {
    $_SESSION['error'] = "Police introuvable, contactez l'administrateur.";
    redirect('dashboard.php');
}

// ---------- IMAGE RECTO ----------
$imageRectoPath = __DIR__ . '/1.png';
$imageRecto = imagecreatefrompng($imageRectoPath);
$black = imagecolorallocate($imageRecto, 0, 0, 0);

$x = 420;
$y = 300;
$lineHeight = 48;

$dateCirculation = !empty($engin['date_circulation'])
    ? date('d/m/Y', strtotime($engin['date_circulation']))
    : '';

$nomComplet = trim(($proprietaire['nom'] ?? '') . ' ' . ($proprietaire['prenom'] ?? ''));
imagettftext($imageRecto, 25, 0, $x, $y, $black, $font, $nomComplet); $y += $lineHeight;

// ── Adresse : 2 lignes adaptives, sans débordement ──────────────────────────
$adresseText = trim((string)($proprietaire['adresse'] ?? ''));
$adresseLen  = mb_strlen($adresseText, 'UTF-8');

if ($adresseLen <= 32) {
    // Courte : une ligne taille normale
    imagettftext($imageRecto, 22, 0, $x, $y, $black, $font, $adresseText);
} elseif ($adresseLen <= 55) {
    // Moyenne : une ligne réduite, centrée verticalement dans le slot
    imagettftext($imageRecto, 16, 0, $x, $y + 8, $black, $font, $adresseText);
} else {
    // Longue : découpage en 2 lignes à la coupure de mot la plus proche du milieu
    $mid   = (int)($adresseLen / 2);
    $cut   = $mid;
    // Chercher le dernier espace avant ou autour du milieu
    for ($i = 0; $i <= 15; $i++) {
        if ($mid - $i >= 0 && mb_substr($adresseText, $mid - $i, 1, 'UTF-8') === ' ') { $cut = $mid - $i; break; }
        if ($mid + $i < $adresseLen && mb_substr($adresseText, $mid + $i, 1, 'UTF-8') === ' ') { $cut = $mid + $i; break; }
    }
    $line1 = mb_substr($adresseText, 0, $cut, 'UTF-8');
    $line2 = mb_substr($adresseText, $cut + 1, null, 'UTF-8');
    // Taille selon la longueur de la ligne la plus longue
    $maxLine = max(mb_strlen($line1, 'UTF-8'), mb_strlen($line2, 'UTF-8'));
    $sz = $maxLine <= 30 ? 15 : ($maxLine <= 40 ? 13 : 11);
    // Décalage pour centrer les 2 lignes dans le slot de 48px
    $gap = (int)($sz * 1.4); // interligne
    $topOffset = (int)(($lineHeight - ($gap + $sz)) / 2);
    imagettftext($imageRecto, $sz, 0, $x, 313 + $topOffset + $sz,           $black, $font, $line1);
    imagettftext($imageRecto, $sz, 0, $x, 313 + $topOffset + $sz + $gap,    $black, $font, $line2);
}
$y += $lineHeight;

// Numéro impôt — génération automatique si absent, sauvegardée en DB pour cohérence
if (empty($proprietaire['numero_impot'])) {
    $impotVal = '47' . str_pad((string)rand(1, 999999), 6, '0', STR_PAD_LEFT) . rand(1, 9);
    $pdo->prepare("UPDATE proprietaires SET numero_impot = ? WHERE id = ?")->execute([$impotVal, $id_proprietaire]);
    $proprietaire['numero_impot'] = $impotVal;
} else {
    $impotVal = $proprietaire['numero_impot'];
}
imagettftext($imageRecto, 25, 0, $x, $y, $black, $font, (string)$impotVal); $y += $lineHeight;
imagettftext($imageRecto, 25, 0, $x, $y, $black, $font, $dateCirculation); $y += $lineHeight;
imagettftext($imageRecto, 25, 0, $x, $y, $black, $font, (string)($engin['usage'] ?? '')); $y += $lineHeight;
imagettftext($imageRecto, 25, 0, $x, $y, $black, $font, (string)($engin['numero_plaque'] ?? ''));
imagettftext($imageRecto, 15, 0, 840, 568, $black, $font, date('d/m/Y', strtotime($proprietaire['date_creation'])));
$idText  = 'ID/PT/DGIPT/000' . $proprietaire['id'];
$bbox    = imagettfbbox(35, 0, $font, $idText);
$xCenter = (int)(( imagesx($imageRecto) - ($bbox[2] - $bbox[0]) ) / 2);
imagettftext($imageRecto, 35, 0, $xCenter, 225, $black, $font, $idText);

// Sauvegarder le recto
$rectoPath     = 'uploads/' . $safe_nom . '/' . $fileBase . '_recto.png';
imagepng($imageRecto, __DIR__ . '/' . $rectoPath);
imagedestroy($imageRecto);

// ---------- IMAGE VERSO ----------
$imageVersoPath = __DIR__ . '/2.png';
$imageVerso = imagecreatefrompng($imageVersoPath);
$black2 = imagecolorallocate($imageVerso, 0, 0, 0);

$x2 = 350;
$y2 = 120;
$lineHeight2 = 31;

imagettftext($imageVerso, 18, 0, $x2, $y2, $black2, $font, (string)($engin['marque'] ?? '')); $y2 += $lineHeight2;
imagettftext($imageVerso, 18, 0, $x2, $y2, $black2, $font, (string)($engin['type'] ?? '')); $y2 += $lineHeight2;
imagettftext($imageVerso, 18, 0, $x2, $y2, $black2, $font, (string)($engin['genre'] ?? '')); $y2 += $lineHeight2;
imagettftext($imageVerso, 18, 0, $x2, $y2, $black2, $font, (string)($engin['numero_chassis'] ?? '')); $y2 += $lineHeight2;
imagettftext($imageVerso, 18, 0, $x2, $y2, $black2, $font, (string)($engin['numero_moteur'] ?? '')); $y2 += $lineHeight2;
imagettftext($imageVerso, 18, 0, $x2, $y2, $black2, $font, (string)($engin['annee_fabrication'] ?? '')); $y2 += $lineHeight2;
imagettftext($imageVerso, 18, 0, $x2, $y2, $black2, $font, (string)($engin['puissance_fiscale'] ?? '')); $y2 += $lineHeight2;
imagettftext($imageVerso, 18, 0, $x2, $y2, $black2, $font, (string)($engin['couleur'] ?? ''));
$line1 = 'André BOMBONDO';
$line2 = 'BOTATE';
// Calculer le centre du texte original (position gauche 758 + moitié de sa largeur)
$bboxFull  = imagettfbbox(15, 0, $font, 'Jacques LOMALISSA BOTOWAMUNGU');
$centerX   = 695 + (int)(($bboxFull[2] - $bboxFull[0]) / 2);
$bbox1     = imagettfbbox(15, 0, $font, $line1);
$bbox2     = imagettfbbox(15, 0, $font, $line2);
$x1Center  = $centerX - (int)(($bbox1[2] - $bbox1[0]) / 2);
$x2Center  = $centerX - (int)(($bbox2[2] - $bbox2[0]) / 2);
imagettftext($imageVerso, 15, 0, $x1Center, 460, $black2, $font, $line1);
imagettftext($imageVerso, 15, 0, $x2Center, 478, $black2, $font, $line2);

// ── QR Code verso ────────────────────────────────────────────────────────────
$qrData = implode("\n", [
    'ID: '     . $idText,
    'NOM: '    . trim(($proprietaire['nom'] ?? '') . ' ' . ($proprietaire['prenom'] ?? '')),
    'PLAQUE: ' . ($engin['numero_plaque'] ?? ''),
    'CHASSIS: '. ($engin['numero_chassis'] ?? ''),
    'USAGE: '  . ($engin['usage'] ?? ''),
]);
$qrOptionsV = new QROptions(['outputInterface' => QRGdImagePNG::class, 'scale' => 5, 'quietzoneSize' => 2, 'returnResource' => true]);
$qrSrcV = (new QRCode($qrOptionsV))->render($qrData);
if ($qrSrcV instanceof GdImage) {
    $qrSizeV  = 140;
    $qrDestXV = 20;
    $qrDestYV = 20;
    $whiteV = imagecolorallocate($imageVerso, 255, 255, 255);
    imagefilledrectangle($imageVerso, $qrDestXV - 4, $qrDestYV - 4, $qrDestXV + $qrSizeV + 4, $qrDestYV + $qrSizeV + 4, $whiteV);
    imagecopyresampled($imageVerso, $qrSrcV, $qrDestXV, $qrDestYV, 0, 0, $qrSizeV, $qrSizeV, imagesx($qrSrcV), imagesy($qrSrcV));
    imagedestroy($qrSrcV);
}

// Sauvegarder le verso
$versoPath     = 'uploads/' . $safe_nom . '/' . $fileBase . '_verso.png';
imagepng($imageVerso, __DIR__ . '/' . $versoPath);
imagedestroy($imageVerso);

// ── Création du ZIP avec dossier intégré ────────────────────────────────────
$zipName = $fileBase . '.zip';
$zipPath = __DIR__ . '/uploads/' . $safe_nom . '/' . $zipName;
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
    // Ajoute les images dans un sous-dossier portant le nom du propriétaire
    $zip->addFile(__DIR__ . '/' . $rectoPath, $safe_nom . '/' . $fileBase . '_recto.png');
    $zip->addFile(__DIR__ . '/' . $versoPath, $safe_nom . '/' . $fileBase . '_verso.png');
    $zip->close();
    $zipUrl = 'uploads/' . $safe_nom . '/' . $zipName;
} else {
    $zipUrl = null;
}

$downloadRectoUrl = 'download_carte_rose.php?id_proprietaire=' . $id_proprietaire . '&id_engin=' . $id_engin . '&type=recto';
$downloadVersoUrl = 'download_carte_rose.php?id_proprietaire=' . $id_proprietaire . '&id_engin=' . $id_engin . '&type=verso';
$downloadZipUrl   = 'download_carte_rose.php?id_proprietaire=' . $id_proprietaire . '&id_engin=' . $id_engin . '&type=zip';
?>
    <style>
        .image-container {
            position: relative;
            margin-bottom: 2rem;
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-md);
            transition: transform var(--transition);
        }
        .image-container:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }
        .image-container img {
            width: 100%;
            display: block;
            border: 1px solid var(--border);
        }
        .section-title {
            font-weight: 700;
            color: var(--primary);
            margin: 1.5rem 0 1rem;
            position: relative;
            padding-bottom: 0.5rem;
        }
        .section-title::after {
            content: '';
            position: absolute;
            left: 0;
            bottom: 0;
            width: 40px;
            height: 3px;
            background: var(--primary);
            border-radius: 2px;
        }
        .btn-download {
            background: var(--primary);
            border: none;
            padding: 0.7rem 1.4rem;
            font-weight: 600;
            letter-spacing: 0.3px;
            transition: all var(--transition);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: var(--radius-md);
        }
        .btn-download:hover {
            background: #4338ca;
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(var(--primary-rgb), .35);
        }
        .btn-download i { margin-right: 8px; }
        .info-badge {
            background-color: var(--surface);
            color: var(--text);
            font-weight: 500;
            padding: 0.45rem 1rem;
            border-radius: 50px;
            display: inline-block;
            margin-bottom: 1rem;
            border: 1px solid var(--border);
        }
    </style>
<?php include 'includes/sidebar.php'; ?>
<main class="main-content">
    <div class="page-header d-flex align-items-center justify-content-between mb-4">
        <div>
            <h4 class="fw-bold mb-1">Carte de Propriétaire</h4>
            <p class="text-muted mb-0 small">Génération et téléchargement de la carte rose</p>
        </div>
        <a href="dashboard.php" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Retour
        </a>
    </div>
        <div class="card">
            <div class="card-header text-center">
                <h1 class="card-title"><i class="fas fa-id-card me-2"></i>Carte de propriétaire générée</h1>
            </div>
            
            <div class="card-body">
                <div class="text-center mb-4">
                    <span class="info-badge">
                        <i class="fas fa-user-circle me-2"></i>
                        Propriétaire: <?= htmlspecialchars($proprietaire['nom']) ?>
                    </span>
                    <span class="info-badge ms-2">
                        <i class="fas fa-car me-2"></i>
                        Plaque: <?= htmlspecialchars($engin['numero_plaque'] ?? '') ?>
                    </span>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-4 mb-md-0">
                        <h3 class="section-title"><i class="fas fa-id-card me-2"></i>Recto de la carte</h3>
                        <div class="image-container">
                            <img src="<?= $rectoPath ?>" alt="Recto de la carte" class="img-fluid">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <h3 class="section-title"><i class="fas fa-id-card me-2"></i>Verso de la carte</h3>
                        <div class="image-container">
                            <img src="<?= $versoPath ?>" alt="Verso de la carte" class="img-fluid">
                        </div>
                    </div>
                </div>

                <!-- ── Bouton unique de téléchargement ── -->
                <div class="text-center mt-4">
                    <?php if ($zipUrl): ?>
                    <a href="<?= escape($downloadZipUrl) ?>" download="<?= escape($fileBase) ?>.zip"
                       class="btn btn-download text-white px-5 py-3 fs-5">
                        <i class="bi bi-file-zip me-2"></i>Télécharger le dossier
                    </a>
                    <div class="mt-2 text-muted" style="font-size:.8rem">
                        <i class="bi bi-folder2-open me-1"></i>
                        Le ZIP contient&nbsp;: <code><?= escape($safe_nom) ?>/<?= escape($fileBase) ?>_recto.png</code>
                        &amp; <code><?= escape($safe_nom) ?>/<?= escape($fileBase) ?>_verso.png</code>
                    </div>
                    <?php else: ?>
                    <div class="alert alert-warning d-inline-block">
                        <i class="bi bi-exclamation-triangle me-2"></i>Impossible de créer le ZIP.
                    </div>
                    <?php endif; ?>
                </div>

                <div class="mt-3"></div>
            </div><!-- /.card-body -->
            
            <div class="card-footer text-muted text-center">
                <small>
                    <i class="fas fa-info-circle me-2"></i>
                    Carte générée le <?= date('d/m/Y à H:i') ?> &nbsp;|&nbsp;
                    <i class="bi bi-folder2-open me-1"></i>Dossier&nbsp;:
                    <code>uploads/<?= escape($safe_nom) ?>/</code>
                </small>
            </div>
        </div>
    </div>


<?php require_once 'includes/footer.php'; ?>    
<script>
    // Animation au chargement
    document.addEventListener('DOMContentLoaded', function() {
        const elements = document.querySelectorAll('.image-container, .btn-download');
        elements.forEach((el, index) => {
            setTimeout(() => {
                el.style.opacity = '1';
                el.style.transform = 'translateY(0)';
            }, 100 * index);
        });
    });
</script>
</body>
</html>