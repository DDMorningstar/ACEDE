<?php
/**
 * ACEDE — Cotisations : outils communs (portée, tarifs, montant dû).
 *
 * Le montant est fixé au national par catégorie de membre ; chaque entité
 * (province, ville/territoire, commune/secteur/chefferie) encaisse pour les
 * membres de sa portée ; le national voit et supervise tout.
 */

/** Modes de paiement acceptés. */
function cotisation_modes(): array
{
    return ['especes' => 'Espèces', 'mobile_money' => 'Mobile Money', 'virement' => 'Virement bancaire', 'autre' => 'Autre'];
}

/** Périodicités et nombre d'échéances par an. */
function cotisation_periodicites(): array
{
    return ['mensuelle' => 12, 'trimestrielle' => 4, 'annuelle' => 1];
}

/** Devises acceptées. */
function cotisation_devises(): array
{
    return ['CDF', 'USD'];
}

/**
 * Conditions SQL de portée sur la table membres (alias m), d'après la
 * session uniquement, plus le filtre de province facultatif du national.
 *
 * @return array{0: string[], 1: array}
 */
function cotisation_portee(): array
{
    $conditions = ['m.deleted_at IS NULL'];
    $params = [];
    $provinceSession = provinceAutorisee();
    if ($provinceSession !== null) {
        $conditions[] = 'm.province_id = :province_session';
        $params[':province_session'] = $provinceSession;
    } elseif (!empty($_GET['province_id'])) {
        $conditions[] = 'm.province_id = :province_filtre';
        $params[':province_filtre'] = (int) $_GET['province_id'];
    }
    [$filtreEntite, $paramsEntite] = filtre_entite_membres('m');
    if ($filtreEntite !== '') {
        $conditions[] = substr($filtreEntite, 5);
        $params += $paramsEntite;
    }
    if (Auth::aRole('ops_provincial')) {
        $conditions[] = 'm.created_by = :ops_id';
        $params[':ops_id'] = Auth::id();
    }
    return [$conditions, $params];
}

/** Expression SQL du montant annuel dû (alias t = cotisation_tarifs). */
function cotisation_sql_du(): string
{
    return "(COALESCE(t.montant, 0) * CASE t.periodicite WHEN 'mensuelle' THEN 12 WHEN 'trimestrielle' THEN 4 ELSE 1 END)";
}

/** Année de cotisation demandée (par défaut l'année en cours). */
function cotisation_annee($valeur = null): int
{
    $annee = (int) ($valeur ?? date('Y'));
    return ($annee >= 2000 && $annee <= 2100) ? $annee : (int) date('Y');
}

/** Membres concernés par la cotisation (exclut radiés, décédés, archivés). */
function cotisation_sql_membres_concernes(): string
{
    return "m.statut NOT IN ('radie', 'decede', 'archive')";
}
