<?php
/**
 * ACEDE — API : enregistrement d'un dossier d'adhésion (création / modification)
 * POST /api/adhesions/enregistrer.php
 *
 * Reçoit l'ensemble du formulaire : identité, adresse, contacts, profession,
 * études, parrain + action ('brouillon' ou 'soumettre').
 * - création : membre + dossier d'adhésion (numéro généré) en transaction
 * - modification : membre_id fourni, remplace les informations saisies
 * - détection de doublons potentiels (nom/prénom/date de naissance, téléphone)
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();
requirePermission('membres.creer');

// Accepte JSON (fetch classique) ou multipart (upload de photo)
$d = lire_json_requete();
if (empty($d) && !empty($_POST)) {
    $d = $_POST;
    foreach (['adresse', 'origine', 'enregistrement'] as $cleJson) {
        if (isset($d[$cleJson]) && is_string($d[$cleJson])) {
            $decoded = json_decode($d[$cleJson], true);
            if (is_array($decoded)) {
                $d[$cleJson] = $decoded;
            }
        }
    }
}
$membreId = (int) ($d['membre_id'] ?? 0);
$action = ($d['action'] ?? 'brouillon') === 'soumettre' ? 'soumettre' : 'brouillon';

// ---------------------------------------------------------------------------
// Validation
// ---------------------------------------------------------------------------
$erreurs = valider_requis($d, ['nom' => 'Nom', 'sexe' => 'Sexe']);
if (!in_array($d['sexe'] ?? '', ['M', 'F'], true)) {
    $erreurs['sexe'] = 'Le sexe doit être « M » ou « F ».';
}
$dateNaissance = nettoyer((string) ($d['date_naissance'] ?? ''));
if ($dateNaissance !== '') {
    $ts = strtotime($dateNaissance);
    if (!$ts || $ts > time()) {
        $erreurs['date_naissance'] = 'Date de naissance invalide.';
    } elseif ($ts > strtotime('-16 years')) {
        $erreurs['date_naissance'] = 'Le membre doit avoir au moins 16 ans.';
    }
}
$etatCivil = in_array($d['etat_civil'] ?? '', ['celibataire', 'marie', 'veuf', 'divorce'], true) ? $d['etat_civil'] : null;
$categorie = array_key_exists((string) ($d['categorie'] ?? ''), categories_membre()) ? (string) $d['categorie'] : 'effectif';
$groupeSanguin = in_array($d['groupe_sanguin'] ?? '', ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true) ? $d['groupe_sanguin'] : null;
$email = nettoyer((string) ($d['email'] ?? ''));
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $erreurs['email'] = 'Adresse e-mail invalide.';
}

// Province : imposée par la session pour les comptes provinciaux
$provinceSession = provinceAutorisee();
$provinceId = $provinceSession !== null ? $provinceSession : (int) ($d['province_id'] ?? 0);
if ($provinceId <= 0) {
    $erreurs['province_id'] = 'La province d\'enregistrement est obligatoire.';
}
if (!empty($erreurs)) {
    Response::validation($erreurs);
}

try {
    $pdo = Database::getInstance();

    // Vérifier la province
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM provinces WHERE id = :id AND deleted_at IS NULL');
    $stmt->execute([':id' => $provinceId]);
    if (!(int) $stmt->fetchColumn()) {
        Response::validation(['province_id' => 'Province inconnue.']);
    }

    $champsMembre = [
        ':nom'              => mb_substr(nettoyer((string) $d['nom']), 0, 80),
        ':postnom'          => mb_substr(nettoyer((string) ($d['postnom'] ?? '')), 0, 80) ?: null,
        ':prenom'           => mb_substr(nettoyer((string) ($d['prenom'] ?? '')), 0, 80) ?: null,
        ':sexe'             => $d['sexe'],
        ':date_naissance'   => $dateNaissance !== '' ? date('Y-m-d', strtotime($dateNaissance)) : null,
        ':lieu_naissance'   => mb_substr(nettoyer((string) ($d['lieu_naissance'] ?? '')), 0, 150) ?: null,
        ':etat_civil'       => $etatCivil,
        ':nombre_enfants'   => ($d['nombre_enfants'] ?? '') === '' || $d['nombre_enfants'] === null
            ? null
            : max(0, min(50, (int) $d['nombre_enfants'])),
        ':nationalite'      => mb_substr(nettoyer((string) ($d['nationalite'] ?? 'Congolaise')), 0, 80) ?: 'Congolaise',
        ':pays_id'          => (int) ($d['pays_id'] ?? 1) ?: 1,
        ':groupe_sanguin'   => $groupeSanguin,
        ':signe_particulier'=> mb_substr(nettoyer((string) ($d['signe_particulier'] ?? '')), 0, 255) ?: null,
        ':province_id'      => $provinceId,
        ':categorie'        => $categorie,
    ];

    $pdo->beginTransaction();

    // ------------------------------------------------------------------
    // Création ou modification du membre
    // ------------------------------------------------------------------
    if ($membreId > 0) {
        $membre = charger_membre_autorise($pdo, $membreId);
        if (!$membre) {
            $pdo->rollBack();
            Response::notFound('Membre introuvable ou hors de votre portée.');
        }
        // Dossier le plus récent : les OPS ne modifient que les dossiers non engagés
        $stmt = $pdo->prepare(
            'SELECT a.*, s.code AS statut_code FROM adhesions a
             INNER JOIN statuts_adhesion s ON s.id = a.statut_id
             WHERE a.membre_id = :id AND a.deleted_at IS NULL
             ORDER BY a.created_at DESC LIMIT 1'
        );
        $stmt->execute([':id' => $membreId]);
        $adhesion = $stmt->fetch();
        $statutsModifiables = ['brouillon', 'incomplet', 'retourne_correction'];
        if (Auth::aRole('ops_provincial') && $adhesion && !in_array($adhesion['statut_code'], $statutsModifiables, true)) {
            $pdo->rollBack();
            Response::error('Ce dossier n\'est plus modifiable (statut : ' . $adhesion['statut_code'] . ').');
        }

        $stmt = $pdo->prepare(
            'UPDATE membres SET nom = :nom, postnom = :postnom, prenom = :prenom, sexe = :sexe,
                    date_naissance = :date_naissance, lieu_naissance = :lieu_naissance,
                    etat_civil = :etat_civil, nombre_enfants = :nombre_enfants,
                    nationalite = :nationalite, pays_id = :pays_id, groupe_sanguin = :groupe_sanguin,
                    signe_particulier = :signe_particulier, province_id = :province_id,
                    categorie = :categorie
             WHERE id = :id'
        );
        $stmt->execute(array_merge($champsMembre, [':id' => $membreId]));

        // Remplacement des informations liées (ressaisies intégralement)
        foreach (['membre_adresses', 'membre_origines', 'membre_contacts', 'membre_professions', 'membre_etudes', 'membre_parrains'] as $tableLiee) {
            $stmt = $pdo->prepare("DELETE FROM `$tableLiee` WHERE membre_id = :id");
            $stmt->execute([':id' => $membreId]);
        }
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO membres (nom, postnom, prenom, sexe, date_naissance, lieu_naissance,
                                  etat_civil, nombre_enfants, nationalite, pays_id, groupe_sanguin,
                                  signe_particulier, province_id, categorie, statut, created_by)
             VALUES (:nom, :postnom, :prenom, :sexe, :date_naissance, :lieu_naissance,
                     :etat_civil, :nombre_enfants, :nationalite, :pays_id, :groupe_sanguin,
                     :signe_particulier, :province_id, :categorie, \'en_cours\', :created_by)'
        );
        $stmt->execute(array_merge($champsMembre, [':created_by' => Auth::id()]));
        $membreId = (int) $pdo->lastInsertId();
        $adhesion = null;
    }

    // ------------------------------------------------------------------
    // Informations liées
    // ------------------------------------------------------------------
    // Adresse de résidence
    // ------------------------------------------------------------------
    // Lieu d'enregistrement (niveaux 3 et 4) : ville → commune (urbain)
    // ou territoire → secteur / chefferie (rural), dans la province
    // d'enregistrement. Les comptes de ville, territoire ou commune
    // n'enregistrent que dans leur entité.
    // ------------------------------------------------------------------
    $enr = is_array($d['enregistrement'] ?? null) ? $d['enregistrement'] : [];
    $enrIds = [];
    foreach (['ville_id', 'commune_id', 'territoire_id', 'secteur_id', 'chefferie_id'] as $champ) {
        $enrIds[$champ] = (int) ($enr[$champ] ?? 0) ?: null;
    }
    $enrMilieu = ($enr['milieu'] ?? '') === 'rural' ? 'rural' : (($enr['milieu'] ?? '') === 'urbain' ? 'urbain' : null);

    $entiteCompte = Auth::entite();
    if ($entiteCompte !== null) {
        // L'entité du compte est imposée ; ses parents sont déduits plus bas
        $enrIds[$entiteCompte['type'] . '_id'] = (int) $entiteCompte['id'];
        $enrMilieu = in_array($entiteCompte['type'], ['ville', 'commune'], true) ? 'urbain' : 'rural';
        if ($entiteCompte['niveau'] === 4) {
            foreach (['ville_id', 'commune_id', 'territoire_id', 'secteur_id', 'chefferie_id'] as $champ) {
                if ($champ !== $entiteCompte['type'] . '_id') {
                    $enrIds[$champ] = null;
                }
            }
        }
    }
    if ($enrMilieu === 'urbain') {
        $enrIds['territoire_id'] = $enrIds['secteur_id'] = $enrIds['chefferie_id'] = null;
    } elseif ($enrMilieu === 'rural') {
        $enrIds['ville_id'] = $enrIds['commune_id'] = null;
    }
    if ($enrIds['secteur_id'] && $enrIds['chefferie_id']) {
        $pdo->rollBack();
        Response::validation(['enregistrement' => 'Choisissez un secteur ou une chefferie, pas les deux.']);
    }
    // Parents déduits des sous-entités (commune → ville, secteur/chefferie → territoire)
    if ($enrIds['commune_id']) {
        $stmt = $pdo->prepare('SELECT ville_id, province_id FROM communes WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute([':id' => $enrIds['commune_id']]);
        $c = $stmt->fetch();
        if (!$c || (int) $c['province_id'] !== (int) $provinceId) {
            $pdo->rollBack();
            Response::validation(['enregistrement' => 'La commune n\'appartient pas à la province d\'enregistrement.']);
        }
        if ($c['ville_id'] && $enrIds['ville_id'] && (int) $c['ville_id'] !== $enrIds['ville_id']) {
            $pdo->rollBack();
            Response::validation(['enregistrement' => 'La commune n\'appartient pas à la ville choisie.']);
        }
        $enrIds['ville_id'] = $c['ville_id'] ? (int) $c['ville_id'] : $enrIds['ville_id'];
    }
    foreach (['secteur_id' => 'secteurs', 'chefferie_id' => 'chefferies'] as $champ => $table) {
        if ($enrIds[$champ]) {
            $stmt = $pdo->prepare("SELECT territoire_id FROM `$table` WHERE id = :id AND deleted_at IS NULL");
            $stmt->execute([':id' => $enrIds[$champ]]);
            $terr = $stmt->fetchColumn();
            if ($terr === false || ($enrIds['territoire_id'] && (int) $terr !== $enrIds['territoire_id'])) {
                $pdo->rollBack();
                Response::validation(['enregistrement' => 'Le secteur ou la chefferie n\'appartient pas au territoire choisi.']);
            }
            $enrIds['territoire_id'] = (int) $terr;
        }
    }
    foreach (['ville_id' => 'villes', 'territoire_id' => 'territoires'] as $champ => $table) {
        if ($enrIds[$champ]) {
            $stmt = $pdo->prepare("SELECT province_id FROM `$table` WHERE id = :id AND deleted_at IS NULL");
            $stmt->execute([':id' => $enrIds[$champ]]);
            if ((int) $stmt->fetchColumn() !== (int) $provinceId) {
                $pdo->rollBack();
                Response::validation(['enregistrement' => 'Le lieu d\'enregistrement n\'appartient pas à la province choisie.']);
            }
        }
    }
    // Un compte de niveau 3 garde son entité même si une sous-entité d'ailleurs a été envoyée
    if ($entiteCompte !== null && (int) ($enrIds[$entiteCompte['type'] . '_id'] ?? 0) !== (int) $entiteCompte['id']) {
        $pdo->rollBack();
        Response::forbidden('Vous ne pouvez enregistrer des membres que dans votre entité.');
    }
    if (!$enrMilieu) {
        $enrMilieu = ($enrIds['ville_id'] || $enrIds['commune_id']) ? 'urbain'
            : (($enrIds['territoire_id'] || $enrIds['secteur_id'] || $enrIds['chefferie_id']) ? 'rural' : null);
    }
    $stmt = $pdo->prepare(
        'UPDATE membres SET enr_milieu = :milieu, enr_ville_id = :ville, enr_commune_id = :commune,
                enr_territoire_id = :territoire, enr_secteur_id = :secteur, enr_chefferie_id = :chefferie
         WHERE id = :id'
    );
    $stmt->execute([
        ':milieu' => $enrMilieu, ':ville' => $enrIds['ville_id'], ':commune' => $enrIds['commune_id'],
        ':territoire' => $enrIds['territoire_id'], ':secteur' => $enrIds['secteur_id'],
        ':chefferie' => $enrIds['chefferie_id'], ':id' => $membreId,
    ]);

    // ------------------------------------------------------------------
    // Origine : province d'origine (distincte de la province
    // d'enregistrement) -> territoire -> secteur/chefferie -> groupement -> village
    // ------------------------------------------------------------------
    $origine = is_array($d['origine'] ?? null) ? $d['origine'] : [];
    $origineIds = [];
    foreach (['province_id', 'territoire_id', 'secteur_id', 'chefferie_id', 'groupement_id', 'village_id'] as $champ) {
        $origineIds[$champ] = (int) ($origine[$champ] ?? 0) ?: null;
    }
    if ($origineIds['secteur_id'] && $origineIds['chefferie_id']) {
        $pdo->rollBack();
        Response::validation(['origine' => 'Choisissez un secteur ou une chefferie, pas les deux.']);
    }
    if (array_filter($origineIds)) {
        if (!$origineIds['province_id']) {
            $pdo->rollBack();
            Response::validation(['origine' => 'Indiquez la province d\'origine.']);
        }
        $verifsOrigine = [
            ['provinces', 'province_id', null, null, 'Province d\'origine inconnue.'],
            ['territoires', 'territoire_id', 'province_id', $origineIds['province_id'], 'Le territoire n\'appartient pas à la province d\'origine.'],
            ['secteurs', 'secteur_id', 'territoire_id', $origineIds['territoire_id'], 'Le secteur n\'appartient pas au territoire d\'origine.'],
            ['chefferies', 'chefferie_id', 'territoire_id', $origineIds['territoire_id'], 'La chefferie n\'appartient pas au territoire d\'origine.'],
            ['groupements', 'groupement_id', $origineIds['secteur_id'] ? 'secteur_id' : 'chefferie_id',
             $origineIds['secteur_id'] ?: $origineIds['chefferie_id'], 'Le groupement n\'appartient pas au secteur/à la chefferie d\'origine.'],
            ['villages', 'village_id', 'groupement_id', $origineIds['groupement_id'], 'Le village n\'appartient pas au groupement d\'origine.'],
        ];
        foreach ($verifsOrigine as [$table, $champEnfant, $colonneParent, $parentAttendu, $messageErreur]) {
            if (!$origineIds[$champEnfant]) {
                continue;
            }
            if ($colonneParent === null) {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE id = :id");
                $stmt->execute([':id' => $origineIds[$champEnfant]]);
            } else {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE id = :id AND `$colonneParent` = :parent AND deleted_at IS NULL");
                $stmt->execute([':id' => $origineIds[$champEnfant], ':parent' => (int) $parentAttendu]);
            }
            if ((int) $stmt->fetchColumn() === 0) {
                $pdo->rollBack();
                Response::validation(['origine' => $messageErreur]);
            }
        }
        $stmt = $pdo->prepare(
            'INSERT INTO membre_origines
             (membre_id, pays_id, province_id, territoire_id, secteur_id, chefferie_id, groupement_id, village_id, created_by)
             VALUES (:mid, 1, :province_id, :territoire_id, :secteur_id, :chefferie_id, :groupement_id, :village_id, :uid)'
        );
        $stmt->execute([
            ':mid'           => $membreId,
            ':province_id'   => $origineIds['province_id'],
            ':territoire_id' => $origineIds['territoire_id'],
            ':secteur_id'    => $origineIds['secteur_id'],
            ':chefferie_id'  => $origineIds['chefferie_id'],
            ':groupement_id' => $origineIds['groupement_id'],
            ':village_id'    => $origineIds['village_id'],
            ':uid'           => Auth::id(),
        ]);
    }

    // ------------------------------------------------------------------
    // Adresse de résidence (province d'enregistrement : ville, commune, quartier)
    // ------------------------------------------------------------------
    $adresse = is_array($d['adresse'] ?? null) ? $d['adresse'] : [];
    // Les champs territoire/secteur/chefferie/groupement/village relèvent de l'origine
    unset($adresse['territoire_id'], $adresse['secteur_id'], $adresse['chefferie_id'],
          $adresse['groupement_id'], $adresse['village_id']);
    $aUneAdresse = false;
    foreach (['ville_id', 'commune_id', 'quartier_id', 'avenue_texte', 'numero', 'reference'] as $champ) {
        if (!empty($adresse[$champ])) {
            $aUneAdresse = true;
            break;
        }
    }
    if ($aUneAdresse) {
        // Milieu urbain et milieu rural mutuellement exclusifs
        $estRural = !empty($adresse['territoire_id']);

        // Cohérence hiérarchique : chaque entité doit appartenir à son parent sélectionné
        $verifsHierarchie = $estRural
            ? [
                ['territoires', 'territoire_id', 'province_id', $provinceId, 'Le territoire n\'appartient pas à la province sélectionnée.'],
                ['secteurs', 'secteur_id', 'territoire_id', (int) ($adresse['territoire_id'] ?? 0), 'Le secteur n\'appartient pas au territoire sélectionné.'],
                ['chefferies', 'chefferie_id', 'territoire_id', (int) ($adresse['territoire_id'] ?? 0), 'La chefferie n\'appartient pas au territoire sélectionné.'],
                ['groupements', 'groupement_id', !empty($adresse['secteur_id']) ? 'secteur_id' : 'chefferie_id',
                 (int) ($adresse['secteur_id'] ?? 0) ?: (int) ($adresse['chefferie_id'] ?? 0),
                 'Le groupement n\'appartient pas au secteur/à la chefferie sélectionné(e).'],
                ['villages', 'village_id', 'groupement_id', (int) ($adresse['groupement_id'] ?? 0), 'Le village n\'appartient pas au groupement sélectionné.'],
            ]
            : [
                ['villes', 'ville_id', 'province_id', $provinceId, 'La ville n\'appartient pas à la province sélectionnée.'],
                ['communes', 'commune_id', 'province_id', $provinceId, 'La commune n\'appartient pas à la province sélectionnée.'],
                ['quartiers', 'quartier_id', 'commune_id', (int) ($adresse['commune_id'] ?? 0), 'Le quartier n\'appartient pas à la commune sélectionnée.'],
            ];
        foreach ($verifsHierarchie as [$table, $champEnfant, $colonneParent, $parentAttendu, $messageErreur]) {
            $enfantId = (int) ($adresse[$champEnfant] ?? 0);
            if ($enfantId === 0) {
                continue;
            }
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE id = :id AND `$colonneParent` = :parent AND deleted_at IS NULL");
            $stmt->execute([':id' => $enfantId, ':parent' => $parentAttendu]);
            if ((int) $stmt->fetchColumn() === 0) {
                $pdo->rollBack();
                Response::validation(['adresse' => $messageErreur]);
            }
        }
        $stmt = $pdo->prepare(
            'INSERT INTO membre_adresses
             (membre_id, type, province_id, ville_id, commune_id, quartier_id,
              territoire_id, secteur_id, chefferie_id, groupement_id, village_id,
              avenue_texte, numero, reference, est_principale, created_by)
             VALUES (:mid, \'residence\', :province_id, :ville_id, :commune_id, :quartier_id,
                     :territoire_id, :secteur_id, :chefferie_id, :groupement_id, :village_id,
                     :avenue, :numero, :reference, 1, :uid)'
        );
        $stmt->execute([
            ':mid'           => $membreId,
            ':province_id'   => $provinceId,
            ':ville_id'      => $estRural ? null : ((int) ($adresse['ville_id'] ?? 0) ?: null),
            ':commune_id'    => $estRural ? null : ((int) ($adresse['commune_id'] ?? 0) ?: null),
            ':quartier_id'   => $estRural ? null : ((int) ($adresse['quartier_id'] ?? 0) ?: null),
            ':territoire_id' => (int) ($adresse['territoire_id'] ?? 0) ?: null,
            ':secteur_id'    => $estRural ? ((int) ($adresse['secteur_id'] ?? 0) ?: null) : null,
            ':chefferie_id'  => $estRural ? ((int) ($adresse['chefferie_id'] ?? 0) ?: null) : null,
            ':groupement_id' => $estRural ? ((int) ($adresse['groupement_id'] ?? 0) ?: null) : null,
            ':village_id'    => $estRural ? ((int) ($adresse['village_id'] ?? 0) ?: null) : null,
            ':avenue'        => mb_substr(nettoyer((string) ($adresse['avenue_texte'] ?? '')), 0, 150) ?: null,
            ':numero'        => mb_substr(nettoyer((string) ($adresse['numero'] ?? '')), 0, 20) ?: null,
            ':reference'     => mb_substr(nettoyer((string) ($adresse['reference'] ?? '')), 0, 255) ?: null,
            ':uid'           => Auth::id(),
        ]);
    }

    // Contacts
    $telephone = nettoyer((string) ($d['telephone'] ?? ''));
    $contacts = [];
    if ($telephone !== '') {
        $contacts[] = ['telephone', $telephone, 1];
    }
    if (!empty($d['whatsapp'])) {
        $contacts[] = ['whatsapp', nettoyer((string) $d['whatsapp']), 0];
    }
    if ($email !== '') {
        $contacts[] = ['email', $email, 0];
    }
    if ($contacts) {
        $stmt = $pdo->prepare(
            'INSERT INTO membre_contacts (membre_id, type, valeur, est_principal, created_by)
             VALUES (:mid, :type, :valeur, :principal, :uid)'
        );
        foreach ($contacts as [$type, $valeur, $principal]) {
            $stmt->execute([
                ':mid' => $membreId, ':type' => $type,
                ':valeur' => mb_substr($valeur, 0, 150), ':principal' => $principal, ':uid' => Auth::id(),
            ]);
        }
    }

    // Profession
    if (!empty($d['profession'])) {
        $stmt = $pdo->prepare(
            'INSERT INTO membre_professions (membre_id, profession, employeur, secteur_activite, est_actuelle, created_by)
             VALUES (:mid, :profession, :employeur, :secteur, 1, :uid)'
        );
        $stmt->execute([
            ':mid' => $membreId,
            ':profession' => mb_substr(nettoyer((string) $d['profession']), 0, 150),
            ':employeur' => mb_substr(nettoyer((string) ($d['employeur'] ?? '')), 0, 150) ?: null,
            ':secteur' => mb_substr(nettoyer((string) ($d['secteur_activite'] ?? '')), 0, 100) ?: null,
            ':uid' => Auth::id(),
        ]);
    }

    // Études
    $niveauxEtudes = [
        'certificat_etudes_primaires', 'd4', 'diplome_etat',
        'graduat', 'licence', 'master', 'doctorat', 'autre',
        // Valeurs héritées (anciens dossiers)
        'primaire', 'secondaire',
    ];
    if (!empty($d['niveau_etudes']) && in_array($d['niveau_etudes'], $niveauxEtudes, true)) {
        $stmt = $pdo->prepare(
            'INSERT INTO membre_etudes (membre_id, niveau, etablissement, filiere, diplome, created_by)
             VALUES (:mid, :niveau, :etablissement, :filiere, :diplome, :uid)'
        );
        $stmt->execute([
            ':mid' => $membreId,
            ':niveau' => $d['niveau_etudes'],
            ':etablissement' => mb_substr(nettoyer((string) ($d['etablissement'] ?? '')), 0, 150) ?: null,
            ':filiere' => mb_substr(nettoyer((string) ($d['filiere'] ?? '')), 0, 150) ?: null,
            ':diplome' => mb_substr(nettoyer((string) ($d['diplome'] ?? '')), 0, 150) ?: null,
            ':uid' => Auth::id(),
        ]);
    }

    // Parrain
    if (!empty($d['nom_parrain'])) {
        $stmt = $pdo->prepare(
            'INSERT INTO membre_parrains (membre_id, nom_parrain, telephone_parrain, lien, created_by)
             VALUES (:mid, :nom, :telephone, :lien, :uid)'
        );
        $stmt->execute([
            ':mid' => $membreId,
            ':nom' => mb_substr(nettoyer((string) $d['nom_parrain']), 0, 150),
            ':telephone' => mb_substr(nettoyer((string) ($d['telephone_parrain'] ?? '')), 0, 30) ?: null,
            ':lien' => mb_substr(nettoyer((string) ($d['lien_parrain'] ?? '')), 0, 100) ?: null,
            ':uid' => Auth::id(),
        ]);
    }

    // ------------------------------------------------------------------
    // Dossier d'adhésion : création ou transition de statut
    // ------------------------------------------------------------------
    $statuts = $pdo->query('SELECT code, id FROM statuts_adhesion')->fetchAll(PDO::FETCH_KEY_PAIR);

    if (empty($adhesion)) {
        $prefixe = (string) param_systeme('prefixe_numero_dossier', 'DOS');
        $numeroDossier = generer_numero($pdo, 'adhesions', 'numero_dossier', $prefixe);
        $codeStatut = $action === 'soumettre' ? 'soumis' : 'brouillon';

        $stmt = $pdo->prepare(
            'INSERT INTO adhesions (membre_id, numero_dossier, statut_id, province_id,
                                    soumis_par, soumis_le, created_by)
             VALUES (:mid, :numero, :statut, :province, :soumis_par, :soumis_le, :uid)'
        );
        $stmt->execute([
            ':mid' => $membreId,
            ':numero' => $numeroDossier,
            ':statut' => $statuts[$codeStatut],
            ':province' => $provinceId,
            ':soumis_par' => $action === 'soumettre' ? Auth::id() : null,
            ':soumis_le' => $action === 'soumettre' ? date('Y-m-d H:i:s') : null,
            ':uid' => Auth::id(),
        ]);
        $adhesionId = (int) $pdo->lastInsertId();

        $stmt = $pdo->prepare(
            'INSERT INTO historique_statuts_adhesion (adhesion_id, ancien_statut_id, nouveau_statut_id, modifie_par)
             VALUES (:aid, NULL, :nouveau, :uid)'
        );
        $stmt->execute([':aid' => $adhesionId, ':nouveau' => $statuts[$codeStatut], ':uid' => Auth::id()]);
    } else {
        $adhesionId = (int) $adhesion['id'];
        $numeroDossier = $adhesion['numero_dossier'];
        if ($action === 'soumettre'
            && in_array($adhesion['statut_code'], ['brouillon', 'incomplet', 'retourne_correction'], true)) {
            $codeStatut = $adhesion['statut_code'] === 'retourne_correction' ? 'corrige' : 'soumis';
            $stmt = $pdo->prepare(
                'UPDATE adhesions SET statut_id = :statut, soumis_par = :uid, soumis_le = NOW() WHERE id = :id'
            );
            $stmt->execute([':statut' => $statuts[$codeStatut], ':uid' => Auth::id(), ':id' => $adhesionId]);

            $stmt = $pdo->prepare(
                'INSERT INTO historique_statuts_adhesion (adhesion_id, ancien_statut_id, nouveau_statut_id, modifie_par)
                 VALUES (:aid, :ancien, :nouveau, :uid)'
            );
            $stmt->execute([
                ':aid' => $adhesionId,
                ':ancien' => $adhesion['statut_id'],
                ':nouveau' => $statuts[$codeStatut],
                ':uid' => Auth::id(),
            ]);
        }
    }

    // ------------------------------------------------------------------
    // Détection de doublons potentiels (hors dossier courant)
    // ------------------------------------------------------------------
    // NB : émulation PDO désactivée => marqueurs distincts pour chaque occurrence
    $doublons = [];
    $stmt = $pdo->prepare(
        "SELECT m.id, CONCAT_WS(' ', m.nom, m.postnom, m.prenom) AS nom_complet,
                m.date_naissance,
                CASE
                    WHEN m.nom = :nom1 AND IFNULL(m.prenom,'') = :prenom1
                         AND m.date_naissance IS NOT NULL AND m.date_naissance = :naissance THEN 90
                    WHEN m.nom = :nom2 AND IFNULL(m.prenom,'') = :prenom2 THEN 60
                    ELSE 50
                END AS score
         FROM membres m
         WHERE m.deleted_at IS NULL AND m.id <> :id
           AND ((m.nom = :nom3 AND IFNULL(m.prenom,'') = :prenom3)
                OR (:telephone1 <> '' AND EXISTS (
                        SELECT 1 FROM membre_contacts mc
                        WHERE mc.membre_id = m.id AND mc.type = 'telephone' AND mc.valeur = :telephone2)))
         LIMIT 5"
    );
    $stmt->execute([
        ':nom1' => $champsMembre[':nom'],
        ':nom2' => $champsMembre[':nom'],
        ':nom3' => $champsMembre[':nom'],
        ':prenom1' => (string) $champsMembre[':prenom'],
        ':prenom2' => (string) $champsMembre[':prenom'],
        ':prenom3' => (string) $champsMembre[':prenom'],
        ':naissance' => $champsMembre[':date_naissance'] ?? '0000-00-00',
        ':telephone1' => $telephone,
        ':telephone2' => $telephone,
        ':id' => $membreId,
    ]);
    foreach ($stmt->fetchAll() as $suspect) {
        $doublons[] = $suspect;
        $stmt2 = $pdo->prepare(
            'INSERT INTO doublons_detectes (membre_id, membre_suspect_id, score, criteres)
             SELECT :mid1, :sid1, :score, :criteres
             WHERE NOT EXISTS (SELECT 1 FROM doublons_detectes
                               WHERE membre_id = :mid2 AND membre_suspect_id = :sid2 AND statut = \'a_traiter\')'
        );
        $stmt2->execute([
            ':mid1' => $membreId,
            ':mid2' => $membreId,
            ':sid1' => $suspect['id'],
            ':sid2' => $suspect['id'],
            ':score' => $suspect['score'],
            ':criteres' => json_encode(['nom', 'prenom', 'telephone'], JSON_UNESCAPED_UNICODE),
        ]);
    }

    $pdo->commit();

    // ------------------------------------------------------------------
    // Photo de profil (facultative) — après commit pour éviter les orphelins
    // ------------------------------------------------------------------
    $photoErreur = null;
    $fichierPhoto = $_FILES['photo'] ?? null;
    if ($fichierPhoto && ($fichierPhoto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (($fichierPhoto['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $photoErreur = 'Envoi de la photo interrompu.';
        } elseif ($fichierPhoto['size'] > 2 * 1024 * 1024) {
            $photoErreur = 'La photo dépasse 2 Mo.';
        } else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($fichierPhoto['tmp_name']);
            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if (!isset($extensions[$mime]) || getimagesize($fichierPhoto['tmp_name']) === false) {
                $photoErreur = 'Format de photo non supporté (JPEG, PNG ou WebP).';
            } else {
                $dossier = UPLOADS_PATH . '/membres';
                if (!is_dir($dossier)) {
                    mkdir($dossier, 0755, true);
                }
                $nomFichier = 'membre_' . $membreId . '_' . date('YmdHis') . '.' . $extensions[$mime];
                $cheminRelatif = 'uploads/membres/' . $nomFichier;
                if (!move_uploaded_file($fichierPhoto['tmp_name'], $dossier . '/' . $nomFichier)) {
                    $photoErreur = 'Impossible d\'enregistrer la photo sur le serveur.';
                } else {
                    $stmt = $pdo->prepare('SELECT photo FROM membres WHERE id = :id');
                    $stmt->execute([':id' => $membreId]);
                    $ancienne = (string) $stmt->fetchColumn();
                    if ($ancienne !== '' && preg_match('#^uploads/membres/membre_\d+_[\w.]+$#', $ancienne)
                        && is_file(ROOT_PATH . '/' . $ancienne)) {
                        @unlink(ROOT_PATH . '/' . $ancienne);
                    }
                    $stmt = $pdo->prepare('UPDATE membres SET photo = :photo WHERE id = :id');
                    $stmt->execute([':photo' => $cheminRelatif, ':id' => $membreId]);
                }
            }
        }
    }

    // Notifier les administrateurs provinciaux en cas de soumission
    if ($action === 'soumettre') {
        $stmt = $pdo->prepare(
            "SELECT u.id FROM utilisateurs u
             INNER JOIN utilisateur_roles ur ON ur.utilisateur_id = u.id
             INNER JOIN roles r ON r.id = ur.role_id
             WHERE r.code = 'admin_provincial' AND u.province_id = :province
               AND u.actif = 1 AND u.deleted_at IS NULL"
        );
        $stmt->execute([':province' => $provinceId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $adminId) {
            notifier((int) $adminId, 'Nouveau dossier à vérifier',
                'Le dossier ' . $numeroDossier . ' a été soumis pour validation.',
                'info', route('validation'));
        }
    }

    Audit::log('membres', $membreId > 0 && !empty($adhesion) ? 'modification' : 'creation', 'membre', $membreId,
        null, ['numero_dossier' => $numeroDossier, 'action' => $action]);

    $message = $action === 'soumettre'
        ? 'Dossier ' . $numeroDossier . ' enregistré et soumis pour validation.'
        : 'Dossier ' . $numeroDossier . ' enregistré comme brouillon.';
    if ($doublons) {
        $message .= ' Attention : ' . count($doublons) . ' doublon(s) potentiel(s) détecté(s).';
    }
    if ($photoErreur) {
        $message .= ' Photo non enregistrée : ' . $photoErreur;
    }

    Response::success($message, [
        'membre_id' => $membreId,
        'adhesion_id' => $adhesionId,
        'numero_dossier' => $numeroDossier,
        'doublons' => $doublons,
        'photo_erreur' => $photoErreur,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[API adhesions/enregistrer] ' . $e->getMessage());
    Response::serverError('Enregistrement du dossier impossible.');
}
