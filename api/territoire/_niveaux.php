<?php
/**
 * ACEDE — Définition des niveaux du découpage territorial
 * (partagé par les endpoints du module territoire)
 *
 * Chaque niveau décrit : sa table, ses parents possibles (colonne => niveau
 * parent) et ses colonnes éditables. Toutes les tables possèdent deleted_at.
 */
return [
    'provinces' => [
        'table'    => 'provinces',
        'libelle'  => 'Province',
        'parents'  => [],
        'colonnes' => ['code', 'nom', 'chef_lieu'],
    ],
    'villes' => [
        'table'    => 'villes',
        'libelle'  => 'Ville',
        'parents'  => ['province_id' => 'provinces'],
        'colonnes' => ['nom'],
    ],
    'territoires' => [
        'table'    => 'territoires',
        'libelle'  => 'Territoire',
        'parents'  => ['province_id' => 'provinces'],
        'colonnes' => ['nom'],
    ],
    'communes' => [
        'table'    => 'communes',
        'libelle'  => 'Commune',
        // Modèle CENI 2023 : rattachement principal à la province,
        // la ville reste un rattachement optionnel (communes urbaines).
        'parents'  => ['province_id' => 'provinces', 'ville_id' => 'villes'],
        'colonnes' => ['nom'],
    ],
    'quartiers' => [
        'table'    => 'quartiers',
        'libelle'  => 'Quartier',
        'parents'  => ['commune_id' => 'communes'],
        'colonnes' => ['nom'],
    ],
    'secteurs' => [
        'table'    => 'secteurs',
        'libelle'  => 'Secteur',
        'parents'  => ['territoire_id' => 'territoires'],
        'colonnes' => ['nom'],
    ],
    'chefferies' => [
        'table'    => 'chefferies',
        'libelle'  => 'Chefferie',
        'parents'  => ['territoire_id' => 'territoires'],
        'colonnes' => ['nom'],
    ],
    'groupements' => [
        'table'    => 'groupements',
        'libelle'  => 'Groupement',
        'parents'  => ['secteur_id' => 'secteurs', 'chefferie_id' => 'chefferies'],
        'colonnes' => ['nom'],
    ],
    'villages' => [
        'table'    => 'villages',
        'libelle'  => 'Village',
        'parents'  => ['groupement_id' => 'groupements'],
        'colonnes' => ['nom'],
    ],
    'avenues' => [
        'table'    => 'avenues',
        'libelle'  => 'Avenue',
        'parents'  => ['quartier_id' => 'quartiers', 'village_id' => 'villages'],
        'colonnes' => ['nom'],
    ],
];
