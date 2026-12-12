<?php
/**
 * ACEDE — Affectations politiques (membre ↔ structure ↔ fonction)
 *
 * Règles de portée :
 *  - structures nationales (province_id NULL) : gérées par le national seulement ;
 *  - structures provinciales : par le national ou par les comptes de la province ;
 *  - fonction « nationale » ⇔ structure nationale ; fonctions provinciales et
 *    locales ⇔ structure rattachée à une province.
 * Une fonction n'a qu'un seul titulaire actif par structure, sauf les
 * fonctions ouvertes à plusieurs titulaires (voir fonction_titulaire_unique).
 */

/**
 * Vrai si le poste n'admet qu'un titulaire à la fois (Président, Secrétaire…).
 * Plusieurs titulaires : « Membre … », Mobilisateur, Conseiller.
 */
function fonction_titulaire_unique(string $code, string $nom): bool
{
    return !preg_match('/^(membre|mobilisateur|conseiller)/i', $code)
        && !preg_match('/^(membre|mobilisateur|conseiller)/iu', $nom);
}

/** Niveau de fonction attendu pour une structure : national, provincial ou local. */
function niveau_fonction_structure(?int $provinceId, int $niveauHierarchique): string
{
    if ($provinceId === null) {
        return 'national';
    }
    return $niveauHierarchique <= 2 ? 'provincial' : 'local';
}

/** Structure du parti modifiable par l'utilisateur courant, ou null. */
function affectation_structure_autorisee(PDO $pdo, int $structureId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT s.id, s.nom, s.province_id, t.niveau_hierarchique
         FROM structures_parti s
         LEFT JOIN types_structures t ON t.id = s.type_structure_id
         WHERE s.id = :id AND s.deleted_at IS NULL'
    );
    $stmt->execute([':id' => $structureId]);
    $structure = $stmt->fetch();
    if (!$structure) {
        return null;
    }
    $provinceSession = provinceAutorisee();
    if ($provinceSession !== null && (int) $structure['province_id'] !== $provinceSession) {
        return null; // structure nationale ou d'une autre province
    }
    if (Auth::entite() !== null) {
        return null; // niveaux 3 et 4 : consultation seulement
    }
    return $structure;
}

/** Fonction politique compatible avec la structure, ou message d'erreur. */
function affectation_verifier_fonction(PDO $pdo, int $fonctionId, array $structure): array
{
    $stmt = $pdo->prepare('SELECT id, code, nom, niveau FROM fonctions_politiques WHERE id = :id');
    $stmt->execute([':id' => $fonctionId]);
    $fonction = $stmt->fetch();
    if (!$fonction) {
        return [null, 'Fonction inconnue.'];
    }
    $structureNationale = $structure['province_id'] === null;
    if ($structureNationale && $fonction['niveau'] !== 'national') {
        return [null, 'Une structure nationale n\'accepte que des fonctions nationales.'];
    }
    if (!$structureNationale && $fonction['niveau'] === 'national') {
        return [null, 'Une fonction nationale ne peut être exercée que dans une structure nationale.'];
    }
    return [$fonction, null];
}

/** Liste des affectations avec libellés (filtre SQL déjà préparé). */
function affectations_lister(PDO $pdo, string $where, array $params): array
{
    $stmt = $pdo->prepare(
        "SELECT ap.id, ap.membre_id, ap.structure_id, ap.fonction_id,
                DATE_FORMAT(ap.date_debut, '%d/%m/%Y') AS debut,
                DATE_FORMAT(ap.date_fin, '%d/%m/%Y') AS fin,
                (ap.date_fin IS NULL OR ap.date_fin >= CURDATE()) AS en_cours,
                f.nom AS fonction, f.code AS fonction_code, f.niveau, f.rang,
                s.nom AS structure, s.province_id AS structure_province_id,
                TRIM(CONCAT(m.nom, ' ', COALESCE(m.postnom, ''), ' ', COALESCE(m.prenom, ''))) AS membre,
                m.numero_national, m.photo IS NOT NULL AND m.photo <> '' AS a_photo,
                pm.nom AS province_membre
         FROM affectations_politiques ap
         INNER JOIN fonctions_politiques f ON f.id = ap.fonction_id
         INNER JOIN structures_parti s ON s.id = ap.structure_id
         INNER JOIN membres m ON m.id = ap.membre_id AND m.deleted_at IS NULL
         LEFT JOIN provinces pm ON pm.id = m.province_id
         WHERE ap.deleted_at IS NULL AND $where
         ORDER BY en_cours DESC, f.rang ASC, ap.date_debut DESC"
    );
    $stmt->execute($params);
    $lignes = $stmt->fetchAll();
    foreach ($lignes as &$l) {
        $l['en_cours'] = (bool) $l['en_cours'];
        $l['a_photo'] = (bool) $l['a_photo'];
        // Un compte provincial ne peut pas modifier une structure nationale
        $l['modifiable'] = Auth::peut('membres.modifier')
            && (Auth::estNational() || (int) $l['structure_province_id'] === provinceAutorisee());
    }
    unset($l);
    return $lignes;
}
