<?php
/**
 * ACEDE — API : fiche complète d'un membre
 * GET /api/membres/detail.php?id=N
 *
 * Retourne l'identité, l'adresse, les contacts, la profession, les études,
 * le parrain, le dossier d'adhésion (avec historique) et la carte active.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('membres.voir');

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    Response::error('Identifiant du membre manquant.');
}

try {
    $pdo = Database::getInstance();

    $membre = charger_membre_autorise($pdo, $id);
    if (!$membre) {
        Response::notFound('Membre introuvable ou hors de votre portée.');
    }
    unset($membre['deleted_by'], $membre['deletion_reason']);
    $membre['categorie_libelle'] = libelle_categorie_membre($membre['categorie'] ?? null);

    // Libellés liés
    $stmt = $pdo->prepare('SELECT nom FROM provinces WHERE id = :id');
    $stmt->execute([':id' => $membre['province_id']]);
    $membre['province_nom'] = $stmt->fetchColumn() ?: null;

    // Adresse principale (avec libellés territoriaux)
    $stmt = $pdo->prepare(
        'SELECT ma.*, p.nom AS province_nom, v.nom AS ville_nom, c.nom AS commune_nom,
                q.nom AS quartier_nom, t.nom AS territoire_nom,
                sec.nom AS secteur_nom, chf.nom AS chefferie_nom,
                grp.nom AS groupement_nom, vil.nom AS village_nom
         FROM membre_adresses ma
         LEFT JOIN provinces p ON p.id = ma.province_id
         LEFT JOIN villes v ON v.id = ma.ville_id
         LEFT JOIN communes c ON c.id = ma.commune_id
         LEFT JOIN quartiers q ON q.id = ma.quartier_id
         LEFT JOIN territoires t ON t.id = ma.territoire_id
         LEFT JOIN secteurs sec ON sec.id = ma.secteur_id
         LEFT JOIN chefferies chf ON chf.id = ma.chefferie_id
         LEFT JOIN groupements grp ON grp.id = ma.groupement_id
         LEFT JOIN villages vil ON vil.id = ma.village_id
         WHERE ma.membre_id = :id AND ma.deleted_at IS NULL
         ORDER BY ma.est_principale DESC, ma.id ASC'
    );
    $stmt->execute([':id' => $id]);
    $adresses = $stmt->fetchAll();

    // Origine (province d'origine, distincte de la province d'enregistrement)
    $stmt = $pdo->prepare(
        'SELECT mo.province_id, mo.territoire_id, mo.secteur_id, mo.chefferie_id,
                mo.groupement_id, mo.village_id,
                p.nom AS province_nom, t.nom AS territoire_nom, sec.nom AS secteur_nom,
                chf.nom AS chefferie_nom, grp.nom AS groupement_nom, vil.nom AS village_nom
         FROM membre_origines mo
         LEFT JOIN provinces p ON p.id = mo.province_id
         LEFT JOIN territoires t ON t.id = mo.territoire_id
         LEFT JOIN secteurs sec ON sec.id = mo.secteur_id
         LEFT JOIN chefferies chf ON chf.id = mo.chefferie_id
         LEFT JOIN groupements grp ON grp.id = mo.groupement_id
         LEFT JOIN villages vil ON vil.id = mo.village_id
         WHERE mo.membre_id = :id
         ORDER BY mo.id DESC LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $origine = $stmt->fetch() ?: null;

    // Contacts
    $stmt = $pdo->prepare(
        'SELECT id, type, valeur, est_principal FROM membre_contacts
         WHERE membre_id = :id AND deleted_at IS NULL ORDER BY est_principal DESC, id ASC'
    );
    $stmt->execute([':id' => $id]);
    $contacts = $stmt->fetchAll();

    // Profession actuelle
    $stmt = $pdo->prepare(
        'SELECT profession, employeur, secteur_activite FROM membre_professions
         WHERE membre_id = :id ORDER BY est_actuelle DESC, id DESC LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $profession = $stmt->fetch() ?: null;

    // Études (plus haut niveau saisi en dernier)
    $stmt = $pdo->prepare(
        'SELECT niveau, etablissement, filiere, annee_obtention, diplome
         FROM membre_etudes WHERE membre_id = :id ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $etudes = $stmt->fetch() ?: null;

    // Parrain
    $stmt = $pdo->prepare(
        'SELECT mp.nom_parrain, mp.telephone_parrain, mp.lien, mp.parrain_membre_id,
                CONCAT_WS(" ", pm.nom, pm.postnom, pm.prenom) AS parrain_membre_nom
         FROM membre_parrains mp
         LEFT JOIN membres pm ON pm.id = mp.parrain_membre_id
         WHERE mp.membre_id = :id ORDER BY mp.id DESC LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $parrain = $stmt->fetch() ?: null;

    // Dossier d'adhésion le plus récent
    $stmt = $pdo->prepare(
        'SELECT a.id, a.numero_dossier, a.date_adhesion, a.motif_rejet, a.commentaire,
                s.code AS statut_code, s.libelle AS statut_libelle, s.couleur AS statut_couleur,
                DATE_FORMAT(a.created_at, "%d/%m/%Y %H:%i") AS cree_le
         FROM adhesions a
         INNER JOIN statuts_adhesion s ON s.id = a.statut_id
         WHERE a.membre_id = :id AND a.deleted_at IS NULL
         ORDER BY a.created_at DESC LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $adhesion = $stmt->fetch() ?: null;

    $historique = [];
    if ($adhesion) {
        $stmt = $pdo->prepare(
            'SELECT h.commentaire, DATE_FORMAT(h.modifie_le, "%d/%m/%Y %H:%i") AS date,
                    sa.libelle AS ancien, sn.libelle AS nouveau, sn.couleur,
                    u.username AS par
             FROM historique_statuts_adhesion h
             LEFT JOIN statuts_adhesion sa ON sa.id = h.ancien_statut_id
             INNER JOIN statuts_adhesion sn ON sn.id = h.nouveau_statut_id
             LEFT JOIN utilisateurs u ON u.id = h.modifie_par
             WHERE h.adhesion_id = :id ORDER BY h.modifie_le DESC, h.id DESC'
        );
        $stmt->execute([':id' => $adhesion['id']]);
        $historique = $stmt->fetchAll();
    }

    // Carte active éventuelle
    $stmt = $pdo->prepare(
        "SELECT id, numero_carte, statut, DATE_FORMAT(date_emission, '%d/%m/%Y') AS emission,
                DATE_FORMAT(date_expiration, '%d/%m/%Y') AS expiration
         FROM cartes_membres
         WHERE membre_id = :id AND deleted_at IS NULL AND statut IN ('generee','imprimee','delivree')
         ORDER BY created_at DESC LIMIT 1"
    );
    $stmt->execute([':id' => $id]);
    $carte = $stmt->fetch() ?: null;

    Response::success('Fiche chargée', [
        'membre'     => $membre,
        'peut_modifier' => Auth::peut('membres.modifier'),
        'categories' => categories_membre(),
        'adresses'   => $adresses,
        'origine'    => $origine,
        'contacts'   => $contacts,
        'profession' => $profession,
        'etudes'     => $etudes,
        'parrain'    => $parrain,
        'adhesion'   => $adhesion,
        'historique' => $historique,
        'carte'      => $carte,
    ]);
} catch (Throwable $e) {
    error_log('[API membres/detail] ' . $e->getMessage());
    Response::serverError('Impossible de charger la fiche du membre.');
}
