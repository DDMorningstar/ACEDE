<?php
/**
 * ACEDE — Carte des routes « propres » (URLs professionnelles)
 *
 * Utilisé par route() / url(). Les règles Apache (.htaccess) doivent
 * rester synchronisées avec cette liste.
 *
 * Placeholders : {id}, {membre_id}
 */
return [
    'dashboard'           => '/tableau-de-bord',
    'login'               => '/connexion',
    'verifier'            => '/verifier',
    'suivi'               => '/suivi',
    'adherer'             => '/adherer',

    'membres'             => '/membres',
    'membres.imprimer'    => '/membres/imprimer/{id}',

    'adhesions'           => '/adhesions',
    'adhesions.formulaire'=> '/adhesions/formulaire',
    'adhesions.imprimable'=> '/adhesions/formulaire-imprimable',
    'adhesions.modifier'  => '/adhesions/formulaire/{membre_id}',

    'validation'          => '/validation',

    'cartes'              => '/cartes',
    'cartes.imprimer'     => '/cartes/imprimer/{id}',

    'structures'          => '/structures',
    'affectations'        => '/affectations',
    'territoire'          => '/territoire',
    'territoire.referentiel' => '/territoire/referentiel',
    'cotisations'         => '/cotisations',
    'cotisations.recu'    => '/cotisations/recu',
    'utilisateurs'        => '/utilisateurs',
    'rapports'            => '/rapports',
    'provinces'           => '/provinces',
    'provinces.fiche'     => '/provinces/{id}',
    'provinces.direction' => '/provinces/direction-nationale',
    'audit'               => '/audit',
    'parametres'          => '/parametres',
    'profil'              => '/profil',

    'design.calibrage'    => '/design/calibrage',
];
