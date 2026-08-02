<?php
/**
 * ACEDE — Génération des icônes PWA avec PHP GD
 *
 * Usage (une seule fois) :
 *   C:\wamp64\bin\php\php8.2.26\php.exe database/generate_icons.php
 *
 * Produit dans /assets/img/icons/ des PNG carrés (72 à 512 px) :
 * fond bleu ACEDE, texte « ACEDE » en jaune, liseré tricolore en bas.
 */

if (PHP_SAPI !== 'cli') {
    die("Ce script doit être exécuté en ligne de commande.\n");
}
if (!extension_loaded('gd')) {
    die("ERREUR : l'extension PHP GD n'est pas activée.\n");
}

$dossierSortie = dirname(__DIR__) . '/assets/img/icons';
if (!is_dir($dossierSortie) && !mkdir($dossierSortie, 0775, true)) {
    die("ERREUR : impossible de créer $dossierSortie\n");
}

$tailles = [72, 96, 128, 144, 152, 192, 384, 512];

// ---------------------------------------------------------------------------
// 1. Créer l'icône maîtresse en 512x512
// ---------------------------------------------------------------------------
$cote = 512;
$img = imagecreatetruecolor($cote, $cote);

$bleu   = imagecolorallocate($img, 0, 51, 160);    // #0033A0
$bleuF  = imagecolorallocate($img, 0, 34, 112);    // #002270 (dégradé simple)
$jaune  = imagecolorallocate($img, 255, 209, 0);   // #FFD100
$rouge  = imagecolorallocate($img, 206, 17, 38);   // #CE1126

// Fond : dégradé vertical bleu (bandes horizontales interpolées)
for ($y = 0; $y < $cote; $y++) {
    $t = $y / $cote;
    $c = imagecolorallocate(
        $img,
        (int) (0 + (0 - 0) * $t),
        (int) (51 - 17 * $t),
        (int) (160 - 48 * $t)
    );
    imageline($img, 0, $y, $cote, $y, $c);
}

// Liseré tricolore en bas (rappel du thème : bleu / jaune / rouge)
$hBande = (int) ($cote * 0.055);
imagefilledrectangle($img, 0, $cote - 2 * $hBande, (int) ($cote / 2), $cote - $hBande, $jaune);
imagefilledrectangle($img, (int) ($cote / 2), $cote - 2 * $hBande, $cote, $cote - $hBande, $rouge);
imagefilledrectangle($img, 0, $cote - $hBande, $cote, $cote, $bleuF);

// Texte « ACEDE » : police TTF Windows si disponible, sinon police GD agrandie
$texte = 'ACEDE';
$policeTtf = null;
foreach (['C:\Windows\Fonts\arialbd.ttf', 'C:\Windows\Fonts\segoeuib.ttf', 'C:\Windows\Fonts\arial.ttf'] as $p) {
    if (is_file($p)) {
        $policeTtf = $p;
        break;
    }
}

if ($policeTtf !== null && function_exists('imagettftext')) {
    // Taille de police ajustée pour occuper ~72 % de la largeur
    $taillePolice = 96;
    do {
        $boite = imagettfbbox($taillePolice, 0, $policeTtf, $texte);
        $largeurTexte = abs($boite[2] - $boite[0]);
        if ($largeurTexte <= $cote * 0.72) {
            break;
        }
        $taillePolice -= 2;
    } while ($taillePolice > 20);

    $hauteurTexte = abs($boite[7] - $boite[1]);
    $x = (int) (($cote - $largeurTexte) / 2);
    $y = (int) (($cote + $hauteurTexte) / 2) - (int) ($cote * 0.02);
    // Légère ombre portée puis texte jaune
    imagettftext($img, $taillePolice, 0, $x + 4, $y + 4, $bleuF, $policeTtf, $texte);
    imagettftext($img, $taillePolice, 0, $x, $y, $jaune, $policeTtf, $texte);
} else {
    // Repli : police bitmap GD n°5 dessinée petite puis agrandie
    $lw = imagefontwidth(5) * strlen($texte);
    $lh = imagefontheight(5);
    $tmp = imagecreatetruecolor($lw, $lh);
    $tBleu = imagecolorallocate($tmp, 0, 51, 160);
    $tJaune = imagecolorallocate($tmp, 255, 209, 0);
    imagefilledrectangle($tmp, 0, 0, $lw, $lh, $tBleu);
    imagestring($tmp, 5, 0, 0, $texte, $tJaune);
    $destL = (int) ($cote * 0.72);
    $destH = (int) ($destL * $lh / $lw);
    imagecopyresized($img, $tmp, (int) (($cote - $destL) / 2), (int) (($cote - $destH) / 2), 0, 0, $destL, $destH, $lw, $lh);
    imagedestroy($tmp);
}

// ---------------------------------------------------------------------------
// 2. Décliner dans toutes les tailles demandées
// ---------------------------------------------------------------------------
foreach ($tailles as $taille) {
    $mini = imagecreatetruecolor($taille, $taille);
    imagecopyresampled($mini, $img, 0, 0, 0, 0, $taille, $taille, $cote, $cote);
    $fichier = $dossierSortie . '/icon-' . $taille . '.png';
    imagepng($mini, $fichier, 6);
    imagedestroy($mini);
    echo "OK  icon-$taille.png\n";
}
imagedestroy($img);

echo "Terminé : " . count($tailles) . " icônes générées dans assets/img/icons/\n";
