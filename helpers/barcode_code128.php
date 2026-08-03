<?php
/**
 * ACEDE — Générateur CODE128 (subset B) en image GD, sans dépendance.
 */
function code128_encoder_valeur(string $char): int
{
    $code = ord($char);
    if ($code < 32 || $code > 126) {
        return 0; // espace
    }
    return $code - 32;
}

/**
 * Table des motifs CODE128 (107 symboles) — barres/espaces en largeurs 1-4.
 * @return string[]
 */
function code128_motifs(): array
{
    return [
        '212222','222122','222221','121223','121322','131222','122213','122312','132212','221213',
        '221312','231212','112232','122132','122231','113222','123122','123221','223211','221132',
        '221231','213212','223112','312131','311222','321122','321221','312212','322112','322211',
        '212123','212321','232121','111323','131123','131321','112313','132113','132311','211313',
        '231113','231311','112133','112331','132131','113123','113321','133121','313121','211331',
        '231131','213113','213311','213131','311123','311321','331121','312113','312311','332111',
        '314111','221411','431111','111224','111422','121124','121421','141122','141221','112214',
        '112412','122114','122411','142112','142211','241211','221114','413111','241112','134111',
        '111242','121142','121241','114212','124112','124211','411212','421112','421211','212141',
        '214121','412121','111143','111341','131141','114113','114311','411113','411311','113141',
        '114131','311141','411131','211412','211214','211232','2331112',
    ];
}

/**
 * Dessine un code-barres CODE128B dans une image GD.
 * @return resource|\GdImage
 */
function code128_creer_image(string $texte, int $hauteur = 80, int $epaisseur = 2)
{
    $texte = preg_replace('/[^\x20-\x7E]/', '?', $texte);
    if ($texte === '') {
        $texte = '0';
    }

    $motifs = code128_motifs();
    $startB = 104;
    $stop = 106;

    $valeurs = [$startB];
    $checksum = $startB;
    $longueur = strlen($texte);
    for ($i = 0; $i < $longueur; $i++) {
        $v = code128_encoder_valeur($texte[$i]);
        $valeurs[] = $v;
        $checksum += $v * ($i + 1);
    }
    $valeurs[] = $checksum % 103;
    $valeurs[] = $stop;

    $modules = 0;
    foreach ($valeurs as $v) {
        $motif = $motifs[$v];
        for ($j = 0, $jl = strlen($motif); $j < $jl; $j++) {
            $modules += (int) $motif[$j];
        }
    }

    $largeur = ($modules * $epaisseur) + 20;
    $img = imagecreatetruecolor($largeur, $hauteur);
    $blanc = imagecolorallocate($img, 255, 255, 255);
    $noir = imagecolorallocate($img, 17, 17, 17);
    imagefilledrectangle($img, 0, 0, $largeur - 1, $hauteur - 1, $blanc);

    $x = 10;
    foreach ($valeurs as $v) {
        $motif = $motifs[$v];
        $barre = true;
        for ($j = 0, $jl = strlen($motif); $j < $jl; $j++) {
            $w = (int) $motif[$j] * $epaisseur;
            if ($barre) {
                imagefilledrectangle($img, $x, 4, $x + $w - 1, $hauteur - 5, $noir);
            }
            $x += $w;
            $barre = !$barre;
        }
    }

    return $img;
}
