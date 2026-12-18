<?php
/**
 * ACEDE — API PUBLIQUE : demande d'adhésion en ligne (sans compte)
 * POST /api/public/adhesion.php (multipart : champs du formulaire + photo facultative)
 *
 * Crée le membre (statut « en cours ») et son dossier d'adhésion au statut
 * « Soumis », source « en ligne », dans la province choisie : le dossier
 * entre directement dans le circuit de validation de cette province.
 *
 * Protections : jeton CSRF de session, champ piège, délai minimal de
 * remplissage, limite par adresse IP et par numéro de téléphone, contrôle
 * de tous les champs côté serveur, photo vérifiée (type réel, 2 Mo).
 * La réponse ne renvoie jamais de donnée d'un autre membre.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();

$d = $_POST;
$val = fn (string $cle, int $max = 150) => mb_substr(nettoyer((string) ($d[$cle] ?? '')), 0, $max);

// --- Anti-robots : champ piège invisible et délai minimal de remplissage ---
if (trim((string) ($d['site_web'] ?? '')) !== '') {
    Response::success('Votre demande a bien été reçue.'); // ne rien révéler au robot
}
$affiche = (int) ($_SESSION['adhesion_publique_affiche'] ?? 0);
if ($affiche === 0 || time() - $affiche < 8) {
    Response::error('Merci de prendre le temps de remplir le formulaire, puis de réessayer.', 429);
}

// --- Validation ---
$erreurs = [];
$categorie = in_array($d['categorie'] ?? '', ['sympathisant', 'effectif'], true) ? $d['categorie'] : '';
if ($categorie === '') { $erreurs['categorie'] = 'Choisissez : sympathisant ou membre effectif.'; }
$nom = mb_strtoupper($val('nom', 80), 'UTF-8');
$prenom = $val('prenom', 80);
if (mb_strlen($nom) < 2) { $erreurs['nom'] = 'Indiquez votre nom.'; }
if (mb_strlen($prenom) < 2) { $erreurs['prenom'] = 'Indiquez votre prénom.'; }
$sexe = in_array($d['sexe'] ?? '', ['M', 'F'], true) ? $d['sexe'] : '';
if ($sexe === '') { $erreurs['sexe'] = 'Indiquez votre sexe.'; }
$naissance = (string) ($d['date_naissance'] ?? '');
$tsNaissance = preg_match('/^\d{4}-\d{2}-\d{2}$/', $naissance) ? strtotime($naissance) : false;
if ($tsNaissance === false) {
    $erreurs['date_naissance'] = 'Indiquez votre date de naissance.';
} elseif ($tsNaissance > strtotime('-16 years') || $tsNaissance < strtotime('-110 years')) {
    $erreurs['date_naissance'] = 'Il faut avoir au moins 16 ans pour adhérer.';
}
$etatCivil = in_array($d['etat_civil'] ?? '', ['celibataire', 'marie', 'veuf', 'divorce'], true) ? $d['etat_civil'] : null;
$telephone = preg_replace('/[^0-9+]/', '', (string) ($d['telephone'] ?? ''));
if (!preg_match('/^\+?[0-9]{9,15}$/', $telephone)) { $erreurs['telephone'] = 'Numéro de téléphone invalide.'; }
$whatsapp = preg_replace('/[^0-9+]/', '', (string) ($d['whatsapp'] ?? ''));
if ($whatsapp !== '' && !preg_match('/^\+?[0-9]{9,15}$/', $whatsapp)) { $erreurs['whatsapp'] = 'Numéro WhatsApp invalide.'; }
$email = $val('email', 150);
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $erreurs['email'] = 'Adresse e-mail invalide.'; }
$niveauxEtudes = ['primaire', 'secondaire', 'certificat_etudes_primaires', 'd4', 'diplome_etat', 'graduat', 'licence', 'master', 'doctorat', 'autre'];
$niveauEtudes = in_array($d['niveau_etudes'] ?? '', $niveauxEtudes, true) ? $d['niveau_etudes'] : null;
$pieces = ['carte_electeur' => 'Carte d\'électeur', 'passeport' => 'Passeport', 'carte_identite' => 'Carte d\'identité', 'aucune' => 'Aucune'];
$pieceType = isset($pieces[$d['piece_type'] ?? '']) ? $d['piece_type'] : 'aucune';
$pieceNumero = $pieceType === 'aucune' ? '' : preg_replace('/[^A-Za-z0-9\/\- ]/', '', $val('piece_numero', 40));
if (empty($d['consentement'])) { $erreurs['consentement'] = 'Vous devez accepter les conditions d\'adhésion.'; }

$pdo = Database::getInstance();
$provinceId = (int) ($d['province_id'] ?? 0);
$stmt = $pdo->prepare('SELECT nom FROM provinces WHERE id = :id AND deleted_at IS NULL');
$stmt->execute([':id' => $provinceId]);
$provinceNom = $stmt->fetchColumn();
if ($provinceNom === false) { $erreurs['province_id'] = 'Choisissez votre province.'; }

// Lieu d'enregistrement : ville → commune (urbain) ou territoire → secteur / chefferie (rural)
$milieu = ($d['milieu'] ?? '') === 'rural' ? 'rural' : 'urbain';
$enr = ['ville_id' => null, 'commune_id' => null, 'territoire_id' => null, 'secteur_id' => null, 'chefferie_id' => null];
$verifier = function (string $sql, int $id) use ($pdo): ?array {
    if ($id <= 0) { return null; }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $id]);
    return $stmt->fetch() ?: null;
};
if (!$erreurs) {
    if ($milieu === 'urbain') {
        $ville = $verifier('SELECT id, province_id FROM villes WHERE id = :id AND deleted_at IS NULL', (int) ($d['ville_id'] ?? 0));
        $commune = $verifier('SELECT id, province_id, ville_id FROM communes WHERE id = :id AND deleted_at IS NULL', (int) ($d['commune_id'] ?? 0));
        if (($ville && (int) $ville['province_id'] !== $provinceId) || ($commune && (int) $commune['province_id'] !== $provinceId)) {
            $erreurs['commune_id'] = 'La ville ou la commune ne correspond pas à la province choisie.';
        }
        $enr['ville_id'] = $ville ? (int) $ville['id'] : ($commune && $commune['ville_id'] ? (int) $commune['ville_id'] : null);
        $enr['commune_id'] = $commune ? (int) $commune['id'] : null;
    } else {
        $territoire = $verifier('SELECT id, province_id FROM territoires WHERE id = :id AND deleted_at IS NULL', (int) ($d['territoire_id'] ?? 0));
        if ($territoire && (int) $territoire['province_id'] !== $provinceId) {
            $erreurs['territoire_id'] = 'Le territoire ne correspond pas à la province choisie.';
        }
        $enr['territoire_id'] = $territoire ? (int) $territoire['id'] : null;
        $sc = (string) ($d['secteur_chefferie'] ?? '');
        if (preg_match('/^([sc])-(\d+)$/', $sc, $m) && $territoire) {
            $table = $m[1] === 's' ? 'secteurs' : 'chefferies';
            $entite = $verifier("SELECT id, territoire_id FROM `$table` WHERE id = :id AND deleted_at IS NULL", (int) $m[2]);
            if (!$entite || (int) $entite['territoire_id'] !== (int) $territoire['id']) {
                $erreurs['secteur_chefferie'] = 'Le secteur ou la chefferie ne correspond pas au territoire.';
            } else {
                $enr[$m[1] === 's' ? 'secteur_id' : 'chefferie_id'] = (int) $entite['id'];
            }
        }
    }
}
// Quartier, groupement et village choisis dans les listes : chacun doit
// appartenir au niveau au-dessus, sinon il est ignoré (le texte libre reste).
$lieu = ['quartier_id' => null, 'groupement_id' => null, 'village_id' => null];
if ($milieu === 'urbain' && $enr['commune_id']) {
    $q = $verifier('SELECT id, commune_id FROM quartiers WHERE id = :id AND deleted_at IS NULL', (int) ($d['quartier_id'] ?? 0));
    if ($q && (int) $q['commune_id'] === $enr['commune_id']) { $lieu['quartier_id'] = (int) $q['id']; }
} elseif ($milieu === 'rural' && ($enr['secteur_id'] || $enr['chefferie_id'])) {
    $g = $verifier('SELECT id, secteur_id, chefferie_id FROM groupements WHERE id = :id AND deleted_at IS NULL', (int) ($d['groupement_id'] ?? 0));
    if ($g && ($enr['secteur_id'] ? (int) $g['secteur_id'] === $enr['secteur_id'] : (int) $g['chefferie_id'] === $enr['chefferie_id'])) {
        $lieu['groupement_id'] = (int) $g['id'];
        $v = $verifier('SELECT id, groupement_id FROM villages WHERE id = :id AND deleted_at IS NULL', (int) ($d['village_id'] ?? 0));
        if ($v && (int) $v['groupement_id'] === $lieu['groupement_id']) { $lieu['village_id'] = (int) $v['id']; }
    }
}
$origineProvinceId = (int) ($d['origine_province_id'] ?? 0) ?: null;
$origineTerritoireId = (int) ($d['origine_territoire_id'] ?? 0) ?: null;
if ($origineTerritoireId) {
    $t = $verifier('SELECT province_id FROM territoires WHERE id = :id AND deleted_at IS NULL', $origineTerritoireId);
    if (!$t || (int) $t['province_id'] !== (int) $origineProvinceId) { $origineTerritoireId = null; }
}
$origine = ['secteur_id' => null, 'chefferie_id' => null, 'groupement_id' => null, 'village_id' => null];
if ($origineTerritoireId && preg_match('/^([sc])-(\d+)$/', (string) ($d['origine_secteur_chefferie'] ?? ''), $m)) {
    $col = $m[1] === 's' ? 'secteur_id' : 'chefferie_id';
    $sc = $verifier('SELECT id, territoire_id FROM `' . ($m[1] === 's' ? 'secteurs' : 'chefferies') . '` WHERE id = :id AND deleted_at IS NULL', (int) $m[2]);
    if ($sc && (int) $sc['territoire_id'] === $origineTerritoireId) {
        $origine[$col] = (int) $sc['id'];
        $g = $verifier('SELECT id, secteur_id, chefferie_id FROM groupements WHERE id = :id AND deleted_at IS NULL', (int) ($d['origine_groupement_id'] ?? 0));
        if ($g && (int) $g[$col] === $origine[$col]) {
            $origine['groupement_id'] = (int) $g['id'];
            $v = $verifier('SELECT id, groupement_id FROM villages WHERE id = :id AND deleted_at IS NULL', (int) ($d['origine_village_id'] ?? 0));
            if ($v && (int) $v['groupement_id'] === $origine['groupement_id']) { $origine['village_id'] = (int) $v['id']; }
        }
    }
}
if ($erreurs) {
    Response::validation($erreurs, 'Vérifiez les champs signalés.');
}

try {
    // --- Limites anti-abus ---
    $ip = client_ip();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM demandes_publiques WHERE ip <=> :ip AND cree_le > DATE_SUB(NOW(), INTERVAL 1 HOUR)');
    $stmt->execute([':ip' => $ip]);
    if ((int) $stmt->fetchColumn() >= 5) {
        Response::error('Trop de demandes envoyées depuis cette connexion. Réessayez dans une heure.', 429);
    }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM demandes_publiques WHERE telephone = :t AND cree_le > DATE_SUB(NOW(), INTERVAL 1 DAY)');
    $stmt->execute([':t' => $telephone]);
    if ((int) $stmt->fetchColumn() > 0) {
        Response::error('Une demande avec ce numéro de téléphone a déjà été reçue aujourd\'hui. Un responsable vous contactera.', 429);
    }
    if ((int) $pdo->query('SELECT COUNT(*) FROM demandes_publiques WHERE cree_le > DATE_SUB(NOW(), INTERVAL 1 HOUR)')->fetchColumn() >= 300) {
        Response::error('Le service reçoit beaucoup de demandes. Réessayez un peu plus tard.', 503);
    }

    // Doublon possible (même téléphone, ou même nom + prénom + date de naissance) : signalé aux agents
    $stmt = $pdo->prepare(
        "SELECT m.id FROM membres m WHERE m.deleted_at IS NULL AND (
            (m.nom = :nom AND IFNULL(m.prenom, '') = :prenom AND m.date_naissance = :naissance)
            OR EXISTS (SELECT 1 FROM membre_contacts mc WHERE mc.membre_id = m.id AND mc.deleted_at IS NULL
                       AND mc.type IN ('telephone', 'whatsapp') AND mc.valeur = :tel))
         LIMIT 1"
    );
    $stmt->execute([':nom' => $nom, ':prenom' => $prenom, ':naissance' => $naissance, ':tel' => $telephone]);
    $doublon = $stmt->fetchColumn();

    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "INSERT INTO membres (nom, postnom, prenom, sexe, date_naissance, lieu_naissance, etat_civil,
                              nationalite, pays_id, province_id, categorie, statut,
                              enr_milieu, enr_ville_id, enr_commune_id, enr_territoire_id, enr_secteur_id, enr_chefferie_id)
         VALUES (:nom, :postnom, :prenom, :sexe, :naissance, :lieu, :etat, 'Congolaise', 1, :province, :categorie, 'en_cours',
                 :milieu, :ville, :commune, :territoire, :secteur, :chefferie)"
    );
    $stmt->execute([
        ':nom' => $nom, ':postnom' => mb_strtoupper($val('postnom', 80), 'UTF-8') ?: null, ':prenom' => $prenom,
        ':sexe' => $sexe, ':naissance' => $naissance, ':lieu' => $val('lieu_naissance', 150) ?: null, ':etat' => $etatCivil,
        ':province' => $provinceId, ':categorie' => $categorie, ':milieu' => $milieu,
        ':ville' => $enr['ville_id'], ':commune' => $enr['commune_id'], ':territoire' => $enr['territoire_id'],
        ':secteur' => $enr['secteur_id'], ':chefferie' => $enr['chefferie_id'],
    ]);
    $membreId = (int) $pdo->lastInsertId();

    // Résidence (texte libre pour le quartier ou le village)
    $quartier = $val('quartier', 120);
    $avenue = $val('avenue', 150);
    if ($quartier !== '' || $avenue !== '' || $enr['commune_id'] || $enr['ville_id'] || $enr['territoire_id']) {
        $stmt = $pdo->prepare(
            'INSERT INTO membre_adresses (membre_id, type, province_id, ville_id, commune_id, quartier_id,
                                          territoire_id, secteur_id, chefferie_id, groupement_id, village_id,
                                          avenue_texte, numero, reference, est_principale)
             VALUES (:m, \'residence\', :p, :v, :c, :q, :t, :s, :ch, :g, :vi, :av, :num, :ref, 1)'
        );
        $stmt->execute([
            ':m' => $membreId, ':p' => $provinceId, ':v' => $enr['ville_id'], ':c' => $enr['commune_id'],
            ':q' => $lieu['quartier_id'], ':t' => $enr['territoire_id'], ':s' => $enr['secteur_id'],
            ':ch' => $enr['chefferie_id'], ':g' => $lieu['groupement_id'], ':vi' => $lieu['village_id'],
            ':av' => $avenue ?: null, ':num' => $val('numero', 20) ?: null,
            ':ref' => $quartier !== '' ? ($milieu === 'rural' ? 'Village / localité : ' : 'Quartier : ') . $quartier : null,
        ]);
    }
    if ($origineProvinceId) {
        $stmt = $pdo->prepare(
            'INSERT INTO membre_origines (membre_id, pays_id, province_id, territoire_id, secteur_id, chefferie_id, groupement_id, village_id)
             VALUES (:m, 1, :p, :t, :s, :c, :g, :v)'
        );
        $stmt->execute([':m' => $membreId, ':p' => $origineProvinceId, ':t' => $origineTerritoireId,
            ':s' => $origine['secteur_id'], ':c' => $origine['chefferie_id'],
            ':g' => $origine['groupement_id'], ':v' => $origine['village_id']]);
    }
    $stmt = $pdo->prepare('INSERT INTO membre_contacts (membre_id, type, valeur, est_principal) VALUES (:m, :t, :v, :p)');
    $stmt->execute([':m' => $membreId, ':t' => 'telephone', ':v' => $telephone, ':p' => 1]);
    if ($whatsapp !== '') { $stmt->execute([':m' => $membreId, ':t' => 'whatsapp', ':v' => $whatsapp, ':p' => 0]); }
    if ($email !== '') { $stmt->execute([':m' => $membreId, ':t' => 'email', ':v' => $email, ':p' => 0]); }
    $profession = $val('profession', 150);
    if ($profession !== '') {
        $stmt = $pdo->prepare('INSERT INTO membre_professions (membre_id, profession, est_actuelle) VALUES (:m, :p, 1)');
        $stmt->execute([':m' => $membreId, ':p' => $profession]);
    }
    if ($niveauEtudes) {
        $stmt = $pdo->prepare('INSERT INTO membre_etudes (membre_id, niveau) VALUES (:m, :n)');
        $stmt->execute([':m' => $membreId, ':n' => $niveauEtudes]);
    }

    // Dossier d'adhésion : directement « Soumis », source « en ligne »
    $statutSoumis = (int) $pdo->query("SELECT id FROM statuts_adhesion WHERE code = 'soumis'")->fetchColumn();
    $numeroDossier = generer_numero($pdo, 'adhesions', 'numero_dossier', (string) param_systeme('prefixe_numero_dossier', 'DOS'));
    $commentaire = 'Demande d\'adhésion en ligne. Pièce d\'identité : ' . $pieces[$pieceType]
        . ($pieceNumero !== '' ? ' n° ' . $pieceNumero : '') . '.'
        . ($doublon ? ' Doublon possible avec le membre n° ' . (int) $doublon . ' : à vérifier.' : '');
    $stmt = $pdo->prepare(
        "INSERT INTO adhesions (membre_id, numero_dossier, statut_id, province_id, soumis_le, commentaire, source, consentement_le)
         VALUES (:m, :n, :s, :p, NOW(), :c, 'en_ligne', NOW())"
    );
    $stmt->execute([':m' => $membreId, ':n' => $numeroDossier, ':s' => $statutSoumis, ':p' => $provinceId, ':c' => $commentaire]);
    $adhesionId = (int) $pdo->lastInsertId();
    $stmt = $pdo->prepare(
        'INSERT INTO historique_statuts_adhesion (adhesion_id, ancien_statut_id, nouveau_statut_id, commentaire)
         VALUES (:a, NULL, :s, :c)'
    );
    $stmt->execute([':a' => $adhesionId, ':s' => $statutSoumis, ':c' => 'Demande déposée en ligne par le membre']);
    $stmt = $pdo->prepare('INSERT INTO demandes_publiques (ip, telephone, adhesion_id) VALUES (:ip, :t, :a)');
    $stmt->execute([':ip' => $ip, ':t' => $telephone, ':a' => $adhesionId]);
    $pdo->commit();

    // Photo (facultative), après validation de la transaction
    $photo = $_FILES['photo'] ?? null;
    if ($photo && ($photo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && $photo['size'] <= 2 * 1024 * 1024
        && is_uploaded_file($photo['tmp_name'])) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($photo['tmp_name']);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (isset($extensions[$mime]) && @getimagesize($photo['tmp_name']) !== false) {
            if (!is_dir(UPLOADS_PATH . '/membres')) { mkdir(UPLOADS_PATH . '/membres', 0755, true); }
            $nomFichier = 'membre_' . $membreId . '_' . date('YmdHis') . '.' . $extensions[$mime];
            if (move_uploaded_file($photo['tmp_name'], UPLOADS_PATH . '/membres/' . $nomFichier)) {
                $stmt = $pdo->prepare('UPDATE membres SET photo = :p WHERE id = :id');
                $stmt->execute([':p' => 'uploads/membres/' . $nomFichier, ':id' => $membreId]);
            }
        }
    }

    // Prévenir les administrateurs de la province (sinon, le niveau national)
    $stmt = $pdo->prepare(
        "SELECT DISTINCT u.id FROM utilisateurs u
         INNER JOIN utilisateur_roles ur ON ur.utilisateur_id = u.id
         INNER JOIN roles r ON r.id = ur.role_id
         WHERE u.actif = 1 AND u.deleted_at IS NULL AND r.code = 'admin_provincial' AND u.province_id = :p"
    );
    $stmt->execute([':p' => $provinceId]);
    $destinataires = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (!$destinataires) {
        $destinataires = $pdo->query(
            "SELECT DISTINCT u.id FROM utilisateurs u
             INNER JOIN utilisateur_roles ur ON ur.utilisateur_id = u.id
             INNER JOIN roles r ON r.id = ur.role_id
             WHERE u.actif = 1 AND u.deleted_at IS NULL AND r.portee = 'national'"
        )->fetchAll(PDO::FETCH_COLUMN);
    }
    foreach ($destinataires as $uid) {
        notifier((int) $uid, 'Nouvelle demande d\'adhésion en ligne',
            'Dossier ' . $numeroDossier . ' (' . $provinceNom . ') à vérifier.', 'info', route('validation'));
    }

    Audit::log('adhesions', 'demande_en_ligne', 'adhesion', $adhesionId, null,
        ['numero_dossier' => $numeroDossier, 'province' => $provinceNom, 'categorie' => $categorie]);
    unset($_SESSION['adhesion_publique_affiche']);

    Response::success('Votre demande d\'adhésion a bien été enregistrée.', [
        'numero_dossier' => $numeroDossier,
        'province' => $provinceNom,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[API public/adhesion] ' . $e->getMessage());
    Response::serverError('Votre demande n\'a pas pu être enregistrée. Réessayez dans quelques minutes.');
}
