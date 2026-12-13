<?php
/**
 * ACEDE — Génération PNG recto/verso + ZIP des cartes de membre
 * (même principe que design/design.php : fond + overlays GD + archive ZIP)
 *
 * Ne redessine PAS les libellés de la maquette (N° Membre, Fonction, Province, Adhésion) :
 * seules les valeurs texte et la photo (taille CARTE_PHOTO_*) sont ajoutées.
 */

require_once HELPERS_PATH . '/barcode_code128.php';

/** Taille imposée de la photo sur la carte (px). */
const CARTE_PHOTO_LARGEUR = 410;
const CARTE_PHOTO_HAUTEUR = 530;
/** Rayon des coins arrondis de la photo (px). */
const CARTE_PHOTO_RAYON = 52;

/**
 * Formate un N° membre court pour la carte (ex: ACEDE-00001).
 */
function numero_membre_court(?string $numeroNational, string $sigle = 'ACEDE'): string
{
    $sigle = strtoupper(trim($sigle) !== '' ? trim($sigle) : 'ACEDE');
    if ($numeroNational === null || trim($numeroNational) === '') {
        return $sigle . '-00000';
    }
    $numeroNational = trim($numeroNational);
    if (preg_match('/^' . preg_quote($sigle, '/') . '-\d{1,6}$/i', $numeroNational)) {
        return strtoupper($numeroNational);
    }
    if (preg_match('/(\d+)\s*$/', $numeroNational, $m)) {
        $n = (int) $m[1];
        return $sigle . '-' . str_pad((string) $n, 5, '0', STR_PAD_LEFT);
    }
    return mb_strtoupper(mb_substr($numeroNational, 0, 12), 'UTF-8');
}

function carte_police(bool $gras = false): string
{
    $fichier = ROOT_PATH . '/assets/fonts/' . ($gras ? 'arialbd.ttf' : 'arial.ttf');
    if (is_file($fichier)) {
        return $fichier;
    }
    $win = 'C:/Windows/Fonts/' . ($gras ? 'arialbd.ttf' : 'arial.ttf');
    return is_file($win) ? $win : $fichier;
}

function carte_remplir_rect($img, int $x, int $y, int $w, int $h, int $r, int $g, int $b): void
{
    $coul = imagecolorallocate($img, $r, $g, $b);
    imagefilledrectangle($img, $x, $y, $x + $w - 1, $y + $h - 1, $coul);
}

function carte_texte_centre($img, float $size, int $y, $couleur, string $font, string $texte, ?int $maxLargeur = null): void
{
    $box = imagettfbbox($size, 0, $font, $texte);
    $tw = (int) abs($box[2] - $box[0]);
    if ($maxLargeur !== null && $tw > $maxLargeur) {
        while ($size > 10 && $tw > $maxLargeur) {
            $size -= 1;
            $box = imagettfbbox($size, 0, $font, $texte);
            $tw = (int) abs($box[2] - $box[0]);
        }
    }
    $x = (int) ((imagesx($img) - $tw) / 2);
    imagettftext($img, $size, 0, $x, $y, $couleur, $font, $texte);
}

/**
 * Bandeau « catégorie du membre » posé à cheval sur le bas de la photo :
 * pilule bleue à bord doré, texte blanc centré (taille réduite si besoin).
 * @param resource|\GdImage $img
 */
function carte_bandeau_categorie($img, string $texte, int $photoX, int $photoBas, int $photoW, string $font): void
{
    $hauteur = 58;
    $bord = 4;
    $taille = 22;
    $largeurMax = $photoW - 40;

    $box = imagettfbbox($taille, 0, $font, $texte);
    $tw = (int) abs($box[2] - $box[0]);
    while ($taille > 13 && $tw > $largeurMax - 60) {
        $taille -= 1;
        $box = imagettfbbox($taille, 0, $font, $texte);
        $tw = (int) abs($box[2] - $box[0]);
    }
    $largeur = min($largeurMax, max(220, $tw + 70));
    $x = (int) ($photoX + ($photoW - $largeur) / 2);
    $y = $photoBas - 34;

    $pilule = function (int $px, int $py, int $pw, int $ph, $couleur) use ($img): void {
        $r = (int) floor($ph / 2);
        imagefilledrectangle($img, $px + $r, $py, $px + $pw - $r, $py + $ph, $couleur);
        imagefilledellipse($img, $px + $r, $py + $r, $ph, $ph, $couleur);
        imagefilledellipse($img, $px + $pw - $r, $py + $r, $ph, $ph, $couleur);
    };
    $pilule($x, $y, $largeur, $hauteur, imagecolorallocate($img, 212, 175, 55));
    $pilule($x + $bord, $y + $bord, $largeur - 2 * $bord, $hauteur - 2 * $bord, imagecolorallocate($img, 13, 71, 161));

    $th = (int) abs($box[7] - $box[1]);
    $tx = (int) ($x + ($largeur - $tw) / 2 - $box[0]);
    $ty = (int) ($y + ($hauteur + $th) / 2 - 2);
    imagettftext($img, $taille, 0, $tx, $ty, imagecolorallocate($img, 255, 255, 255), $font, $texte);
}

/**
 * Libellé de la catégorie d'un membre pour la carte. Lecture protégée :
 * « Membre effectif » si la colonne n'existe pas encore ou en cas d'erreur.
 */
function carte_categorie_membre(PDO $pdo, int $membreId): string
{
    try {
        $stmt = $pdo->prepare('SELECT categorie FROM membres WHERE id = :id');
        $stmt->execute([':id' => $membreId]);
        return libelle_categorie_membre($stmt->fetchColumn() ?: null);
    } catch (Throwable $e) {
        return libelle_categorie_membre(null);
    }
}

/**
 * Applique des coins arrondis (alpha) sur les 4 côtés.
 * @param resource|\GdImage $img
 * @return resource|\GdImage
 */
function carte_photo_coins_arrondis($img, int $rayon = CARTE_PHOTO_RAYON)
{
    $w = imagesx($img);
    $h = imagesy($img);
    $rayon = max(0, min($rayon, (int) floor(min($w, $h) / 2)));
    if ($rayon < 1) {
        return $img;
    }

    $out = imagecreatetruecolor($w, $h);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    $transparent = imagecolorallocatealpha($out, 0, 0, 0, 127);
    imagefilledrectangle($out, 0, 0, $w - 1, $h - 1, $transparent);

    // Masque blanc = zone visible (rectangle + 4 quarts de cercle)
    $mask = imagecreatetruecolor($w, $h);
    $noir = imagecolorallocate($mask, 0, 0, 0);
    $blanc = imagecolorallocate($mask, 255, 255, 255);
    imagefilledrectangle($mask, 0, 0, $w - 1, $h - 1, $noir);
    imagefilledrectangle($mask, $rayon, 0, $w - $rayon - 1, $h - 1, $blanc);
    imagefilledrectangle($mask, 0, $rayon, $w - 1, $h - $rayon - 1, $blanc);
    imagefilledellipse($mask, $rayon, $rayon, $rayon * 2, $rayon * 2, $blanc);
    imagefilledellipse($mask, $w - $rayon - 1, $rayon, $rayon * 2, $rayon * 2, $blanc);
    imagefilledellipse($mask, $rayon, $h - $rayon - 1, $rayon * 2, $rayon * 2, $blanc);
    imagefilledellipse($mask, $w - $rayon - 1, $h - $rayon - 1, $rayon * 2, $rayon * 2, $blanc);

    for ($x = 0; $x < $w; $x++) {
        for ($y = 0; $y < $h; $y++) {
            if ((imagecolorat($mask, $x, $y) & 0xFF) === 0) {
                continue;
            }
            $rgb = imagecolorat($img, $x, $y);
            $c = imagecolorallocatealpha(
                $out,
                ($rgb >> 16) & 0xFF,
                ($rgb >> 8) & 0xFF,
                $rgb & 0xFF,
                0
            );
            imagesetpixel($out, $x, $y, $c);
        }
    }
    imagedestroy($mask);
    imagedestroy($img);
    return $out;
}

/**
 * Redimensionne la photo (cover + recadrage centré + coins arrondis).
 * @param resource|\GdImage $source
 * @return resource|\GdImage
 */
function carte_photo_453x558($source, ?int $largeur = null, ?int $hauteur = null, ?int $rayon = null)
{
    $sw = imagesx($source);
    $sh = imagesy($source);
    $tw = max(1, $largeur ?? CARTE_PHOTO_LARGEUR);
    $th = max(1, $hauteur ?? CARTE_PHOTO_HAUTEUR);
    $rayon = $rayon ?? CARTE_PHOTO_RAYON;
    $scale = max($tw / max(1, $sw), $th / max(1, $sh));
    $rw = (int) round($sw * $scale);
    $rh = (int) round($sh * $scale);
    $tmp = imagecreatetruecolor($rw, $rh);
    imagecopyresampled($tmp, $source, 0, 0, 0, 0, $rw, $rh, $sw, $sh);

    $out = imagecreatetruecolor($tw, $th);
    $fond = imagecolorallocate($out, 245, 247, 250);
    imagefilledrectangle($out, 0, 0, $tw - 1, $th - 1, $fond);
    $ox = (int) (($tw - $rw) / 2);
    $oy = (int) (($th - $rh) / 2);
    imagecopy($out, $tmp, $ox, $oy, 0, 0, $rw, $rh);
    imagedestroy($tmp);

    return carte_photo_coins_arrondis($out, $rayon);
}

/**
 * @return resource|\GdImage|null
 */
function carte_charger_photo(?string $cheminRelatif)
{
    if (!$cheminRelatif) {
        return null;
    }
    $absolu = ROOT_PATH . '/' . ltrim($cheminRelatif, '/');
    if (!is_file($absolu)) {
        return null;
    }
    $info = @getimagesize($absolu);
    if ($info === false) {
        return null;
    }
    switch ($info[2] ?? 0) {
        case IMAGETYPE_JPEG: return @imagecreatefromjpeg($absolu);
        case IMAGETYPE_PNG:  return @imagecreatefrompng($absolu);
        case IMAGETYPE_GIF:  return @imagecreatefromgif($absolu);
        case IMAGETYPE_WEBP: return function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absolu) : null;
        default: return null;
    }
}

/**
 * @return resource|\GdImage|null
 */
function carte_creer_qr(string $contenu, int $taillePx = 320)
{
    $lib = ROOT_PATH . '/lib/phpqrcode/phpqrcode.php';
    if (!is_file($lib)) {
        return null;
    }
    require_once $lib;

    $tmp = tempnam(sys_get_temp_dir(), 'acede_qr_');
    if ($tmp === false) {
        return null;
    }
    $fichier = $tmp . '.png';
    @unlink($tmp);

    QRcode::png($contenu, $fichier, QR_ECLEVEL_M, 6, 2);
    if (!is_file($fichier)) {
        return null;
    }
    $src = @imagecreatefrompng($fichier);
    @unlink($fichier);
    if ($src === false) {
        return null;
    }

    $out = imagecreatetruecolor($taillePx, $taillePx);
    $blanc = imagecolorallocate($out, 255, 255, 255);
    imagefilledrectangle($out, 0, 0, $taillePx - 1, $taillePx - 1, $blanc);
    imagecopyresampled($out, $src, 0, 0, 0, 0, $taillePx, $taillePx, imagesx($src), imagesy($src));
    imagedestroy($src);
    return $out;
}

/**
 * Crée (si besoin) l'enregistrement cartes_membres pour un membre actif validé.
 * @return array Ligne carte
 */
function assurer_carte_membre(PDO $pdo, int $membreId): array
{
    $stmt = $pdo->prepare(
        "SELECT * FROM cartes_membres
         WHERE membre_id = :mid AND deleted_at IS NULL
           AND statut IN ('generee','imprimee','delivree')
         ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([':mid' => $membreId]);
    $carte = $stmt->fetch();
    if ($carte) {
        return $carte;
    }

    $stmt = $pdo->prepare(
        "SELECT id, numero_national, statut FROM membres
         WHERE id = :id AND deleted_at IS NULL AND statut = 'actif' AND numero_national IS NOT NULL"
    );
    $stmt->execute([':id' => $membreId]);
    $membre = $stmt->fetch();
    if (!$membre) {
        throw new RuntimeException('Membre non éligible à une carte (doit être actif avec N° national).');
    }

    $validite = max(1, (int) param_systeme('validite_carte_annees', 5));
    $modeleId = $pdo->query(
        'SELECT id FROM modeles_cartes WHERE est_actif = 1 AND deleted_at IS NULL ORDER BY id LIMIT 1'
    )->fetchColumn() ?: null;

    $numeroCarte = generer_numero($pdo, 'cartes_membres', 'numero_carte', 'ACEDE-CM');
    $jeton = bin2hex(random_bytes(16));

    $stmt = $pdo->prepare(
        'INSERT INTO cartes_membres
         (membre_id, modele_id, numero_carte, jeton_qr, date_emission, date_expiration, statut, created_by)
         VALUES (:mid, :modele, :numero, :jeton, CURDATE(), DATE_ADD(CURDATE(), INTERVAL :validite YEAR),
                 \'generee\', :uid)'
    );
    $stmt->execute([
        ':mid' => $membreId,
        ':modele' => $modeleId,
        ':numero' => $numeroCarte,
        ':jeton' => $jeton,
        ':validite' => $validite,
        ':uid' => Auth::id(),
    ]);

    $stmt = $pdo->prepare('SELECT * FROM cartes_membres WHERE id = :id');
    $stmt->execute([':id' => (int) $pdo->lastInsertId()]);
    return $stmt->fetch();
}

/**
 * Convertit une face de carte PNG en PDF d'une page au format CR80
 * (85,6 × 54 mm), image JPEG pleine résolution (aucune bibliothèque externe).
 */
function carte_png_vers_pdf(string $pngAbs, string $pdfAbs, int $qualite = 95): void
{
    $img = imagecreatefrompng($pngAbs);
    if (!$img) {
        throw new RuntimeException('Lecture de l\'image de carte impossible.');
    }
    $w = imagesx($img);
    $h = imagesy($img);
    // Fond blanc sous la transparence éventuelle avant passage en JPEG
    $fond = imagecreatetruecolor($w, $h);
    imagefill($fond, 0, 0, imagecolorallocate($fond, 255, 255, 255));
    imagecopy($fond, $img, 0, 0, 0, 0, $w, $h);
    imagedestroy($img);
    ob_start();
    imagejpeg($fond, null, $qualite);
    $jpeg = (string) ob_get_clean();
    imagedestroy($fond);

    $pageW = 85.6 / 25.4 * 72; // points
    $pageH = 54.0 / 25.4 * 72;
    $contenu = sprintf("q %.2F 0 0 %.2F 0 0 cm /Im0 Do Q", $pageW, $pageH);

    $objets = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>', $pageW, $pageH),
        "<< /Type /XObject /Subtype /Image /Width $w /Height $h /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($jpeg) . " >>\nstream\n" . $jpeg . "\nendstream",
        '<< /Length ' . strlen($contenu) . " >>\nstream\n" . $contenu . "\nendstream",
    ];

    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $positions = [];
    foreach ($objets as $i => $obj) {
        $positions[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $obj . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objets) + 1) . "\n0000000000 65535 f \n";
    foreach ($positions as $pos) {
        $pdf .= sprintf("%010d 00000 n \n", $pos);
    }
    $pdf .= "trailer\n<< /Size " . (count($objets) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";

    if (file_put_contents($pdfAbs, $pdf) === false) {
        throw new RuntimeException('Écriture du PDF de carte impossible.');
    }
}


/**
 * @param array $donnees cles: numero_court, nom_complet, fonction, province, date_adhesion,
 *                       photo, url_verification, membre_id, carte_id, categorie (optionnelle)
 * @return array{dossier:string,recto:string,verso:string,zip:string,file_base:string}
 */
function generer_fichiers_carte_membre(array $donnees): array
{
    $font = carte_police(false);
    $fontBold = carte_police(true);
    if (!is_file($font)) {
        throw new RuntimeException('Police Arial introuvable (assets/fonts/arial.ttf).');
    }

    $numeroCourt = (string) $donnees['numero_court'];
    $nomComplet = (string) $donnees['nom_complet'];
    $fonction = (string) $donnees['fonction'];
    $province = (string) $donnees['province'];
    $dateAdhesion = (string) $donnees['date_adhesion'];
    $urlVerif = (string) $donnees['url_verification'];
    $membreId = (int) $donnees['membre_id'];
    $carteId = (int) $donnees['carte_id'];

    $safeNom = trim(preg_replace('/[^A-Za-z0-9]+/', '_', @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nomComplet) ?: $nomComplet), '_');
    $safeNumero = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $numeroCourt), '_');
    $fileBase = ($safeNom !== '' ? $safeNom : 'membre') . '_' . ($safeNumero !== '' ? $safeNumero : ('C' . $carteId));

    $dossier = UPLOADS_PATH . '/cartes/' . $carteId;
    if (!is_dir($dossier) && !mkdir($dossier, 0755, true) && !is_dir($dossier)) {
        throw new RuntimeException('Impossible de créer le dossier de carte.');
    }

    $rectoTpl = ROOT_PATH . '/assets/img/cartes/recto.png';
    $versoTpl = ROOT_PATH . '/assets/img/cartes/verso.png';
    if (!is_file($rectoTpl) || !is_file($versoTpl)) {
        $rectoTpl = ROOT_PATH . '/design/1.png';
        $versoTpl = ROOT_PATH . '/design/2.png';
    }
    if (!is_file($rectoTpl) || !is_file($versoTpl)) {
        throw new RuntimeException('Maquettes de carte introuvables.');
    }

    // ------------------------------------------------------------------
    // RECTO — maquette 1573×1000 px
    // Pas de fond blanc derrière les textes (maquette sans texte d'exemple).
    // Ajuster les coordonnées ci-dessous pour l'alignement.
    // ------------------------------------------------------------------
    $recto = imagecreatefrompng($rectoTpl);
    imagesavealpha($recto, true);
    $bleuFonce = imagecolorallocate($recto, 11, 42, 102);

    // --- Positions = DÉBUT (calibrage temps réel, 1573×1000) ---
    $photoX = 103;
    $photoY = 283;
    $photoW = 410;
    $photoH = 530;
    $photoR = 52;
    $nomTaille = 28;
    $nomX = 626;
    $nomY = 574;
    $tailleValeur = 25;
    $decalageValeursY = 0;
    $valeurs = [
        ['x' => 945, 'y' => 651, 'texte' => $numeroCourt],
        ['x' => 947, 'y' => 700, 'texte' => $fonction],
        ['x' => 950, 'y' => 752, 'texte' => $province],
        ['x' => 946, 'y' => 807, 'texte' => $dateAdhesion],
    ];
    $barcodeX = 377;
    $barcodeY = 859;
    $barcodeW = 820;
    $barcodeH = 95;

    // --- PHOTO (taille calibrable, coins arrondis, recadrage cover) ---
    $photo = carte_charger_photo($donnees['photo'] ?? null);
    if ($photo) {
        $photoFixe = carte_photo_453x558($photo, $photoW, $photoH, $photoR);
        imagedestroy($photo);
        // Copie pixel à pixel pour respecter l’alpha des coins (évite coins noirs)
        $pw = imagesx($photoFixe);
        $ph = imagesy($photoFixe);
        for ($px = 0; $px < $pw; $px++) {
            for ($py = 0; $py < $ph; $py++) {
                $rgba = imagecolorat($photoFixe, $px, $py);
                if ((($rgba & 0x7F000000) >> 24) >= 120) {
                    continue;
                }
                $coul = imagecolorallocate(
                    $recto,
                    ($rgba >> 16) & 0xFF,
                    ($rgba >> 8) & 0xFF,
                    $rgba & 0xFF
                );
                imagesetpixel($recto, $photoX + $px, $photoY + $py, $coul);
            }
        }
        imagedestroy($photoFixe);
    }

    // --- CATÉGORIE (bandeau sur le bas de la photo) ---
    $categorie = mb_strtoupper(trim((string) ($donnees['categorie'] ?? '')), 'UTF-8');
    if ($categorie !== '') {
        carte_bandeau_categorie($recto, $categorie, $photoX, $photoY + $photoH, $photoW, $fontBold);
    }

    // --- NOM COMPLET (aligné au début, pas centré) ---
    $tailleNom = $nomTaille;
    $boxNom = imagettfbbox($tailleNom, 0, $fontBold, $nomComplet);
    $largeurNom = (int) abs($boxNom[2] - $boxNom[0]);
    while ($tailleNom > 14 && $largeurNom > (imagesx($recto) - $nomX - 40)) {
        $tailleNom -= 1;
        $boxNom = imagettfbbox($tailleNom, 0, $fontBold, $nomComplet);
        $largeurNom = (int) abs($boxNom[2] - $boxNom[0]);
    }
    imagettftext($recto, $tailleNom, 0, $nomX, $nomY, $bleuFonce, $fontBold, $nomComplet);

    // --- VALEURS (début = x,y de chaque ligne + décalage commun) ---
    foreach ($valeurs as $v) {
        imagettftext(
            $recto,
            $tailleValeur,
            0,
            (int) $v['x'],
            (int) $v['y'] + $decalageValeursY,
            $bleuFonce,
            $fontBold,
            $v['texte']
        );
    }

    // --- CODE-BARRES (depuis coin haut-gauche) ---
    $barcode = code128_creer_image($numeroCourt, 90, 2);
    $bw = imagesx($barcode);
    $bh = imagesy($barcode);
    imagecopyresampled($recto, $barcode, $barcodeX, $barcodeY, 0, 0, $barcodeW, $barcodeH, $bw, $bh);
    imagedestroy($barcode);

    $rectoPathRel = 'uploads/cartes/' . $carteId . '/' . $fileBase . '_recto.png';
    $rectoPathAbs = ROOT_PATH . '/' . $rectoPathRel;
    imagepng($recto, $rectoPathAbs);
    imagedestroy($recto);

    // ------------------------------------------------------------------
    // VERSO
    // ------------------------------------------------------------------
    $verso = imagecreatefrompng($versoTpl);
    imagesavealpha($verso, true);
    $blanc = imagecolorallocate($verso, 255, 255, 255);

    // --- Positions verso = début (calibrage.php) ---
    $qrX = 646;
    $qrY = 180;
    $qrW = 277;
    $qrH = 270;
    $numeroVersoX = 623;
    $numeroVersoY = 958;
    $qr = carte_creer_qr($urlVerif, max($qrW, $qrH));
    if ($qr) {
        $qrDest = imagecreatetruecolor($qrW, $qrH);
        $fondQr = imagecolorallocate($qrDest, 255, 255, 255);
        imagefilledrectangle($qrDest, 0, 0, $qrW - 1, $qrH - 1, $fondQr);
        imagecopyresampled($qrDest, $qr, 0, 0, 0, 0, $qrW, $qrH, imagesx($qr), imagesy($qr));
        imagedestroy($qr);

        $or = imagecolorallocate($verso, 212, 175, 55);
        imagerectangle($verso, $qrX - 6, $qrY - 6, $qrX + $qrW + 5, $qrY + $qrH + 5, $or);
        imagerectangle($verso, $qrX - 5, $qrY - 5, $qrX + $qrW + 4, $qrY + $qrH + 4, $or);
        imagecopy($verso, $qrDest, $qrX, $qrY, 0, 0, $qrW, $qrH);
        imagedestroy($qrDest);
    }

    // --- N° capsule (début du texte) ---
    imagettftext($verso, 22, 0, $numeroVersoX, $numeroVersoY, $blanc, $fontBold, 'N° ' . $numeroCourt);

    $versoPathRel = 'uploads/cartes/' . $carteId . '/' . $fileBase . '_verso.png';
    $versoPathAbs = ROOT_PATH . '/' . $versoPathRel;
    imagepng($verso, $versoPathAbs);
    imagedestroy($verso);

    $zipName = $fileBase . '.zip';
    $zipAbs = $dossier . '/' . $zipName;
    $zipRel = 'uploads/cartes/' . $carteId . '/' . $zipName;

    $zip = new ZipArchive();
    if ($zip->open($zipAbs, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Impossible de créer le fichier ZIP.');
    }
    $dossierZip = $safeNom !== '' ? $safeNom : ('membre_' . $membreId);
    $zip->addFile($rectoPathAbs, $dossierZip . '/' . $fileBase . '_recto.png');
    $zip->addFile($versoPathAbs, $dossierZip . '/' . $fileBase . '_verso.png');
    $zip->close();

    // --- Version PDF (une page CR80 par face) + archive ZIP dédiée ---
    $rectoPdfAbs = $dossier . '/' . $fileBase . '_recto.pdf';
    $versoPdfAbs = $dossier . '/' . $fileBase . '_verso.pdf';
    carte_png_vers_pdf($rectoPathAbs, $rectoPdfAbs);
    carte_png_vers_pdf($versoPathAbs, $versoPdfAbs);

    $zipPdfName = $fileBase . '_pdf.zip';
    $zipPdfAbs = $dossier . '/' . $zipPdfName;
    $zipPdfRel = 'uploads/cartes/' . $carteId . '/' . $zipPdfName;
    $zipPdf = new ZipArchive();
    if ($zipPdf->open($zipPdfAbs, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Impossible de créer le fichier ZIP (PDF).');
    }
    $zipPdf->addFile($rectoPdfAbs, $dossierZip . '/' . $fileBase . '_recto.pdf');
    $zipPdf->addFile($versoPdfAbs, $dossierZip . '/' . $fileBase . '_verso.pdf');
    $zipPdf->close();

    return [
        'dossier' => $dossier,
        'recto' => $rectoPathRel,
        'verso' => $versoPathRel,
        'zip' => $zipRel,
        'zip_pdf' => $zipPdfRel,
        'file_base' => $fileBase,
    ];
}
