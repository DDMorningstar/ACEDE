<?php
/**
 * ACEDE — Direction nationale et bureaux provinciaux
 * Composition des structures nationales (membres affectés et fonctions),
 * postes vacants, état des bureaux de chaque province, et affectation de
 * membres. Réservé aux comptes nationaux.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('rapports.voir');
if (!Auth::estNational()) {
    rediriger(route('provinces.fiche', ['id' => (int) (Auth::utilisateur()['province_id'] ?? 0)]));
}

$titrePage = 'Direction nationale';
$pageActive = 'provinces';
require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <a class="small text-decoration-none" href="<?= e(route('provinces')) ?>"><i class="bi bi-arrow-left me-1"></i>Toutes les provinces</a>
        <h1 class="titre-page mb-0">Direction nationale</h1>
        <p class="sous-titre-page mb-0">Membres des structures nationales et bureaux provinciaux · chaque membre garde sa province d'enregistrement</p>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-primary btn-sm" href="<?= e(route('affectations')) ?>"><i class="bi bi-diagram-3 me-1"></i>Organigramme des postes</a>
        <?php if (Auth::peut('membres.modifier')): ?>
            <button type="button" class="btn btn-primary btn-sm" id="btnAffecter"><i class="bi bi-person-plus me-1"></i>Affecter un membre</button>
        <?php endif; ?>
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="bi bi-printer me-1"></i>Imprimer</button>
    </div>
</div>

<!-- Affectation : recherche d'un membre puis gestion de ses fonctions -->
<div class="carte p-3 mb-4 d-none" id="blocAffecter">
    <h2 class="h6 fw-semibold mb-2"><i class="bi bi-person-plus me-2"></i>Affecter un membre à une structure</h2>
    <input type="search" class="form-control form-control-sm mb-2" id="rechercheMembre"
           placeholder="Nom, post-nom, prénom ou numéro du membre…" autocomplete="off">
    <div id="resultatsMembre" class="list-group mb-2"></div>
    <div id="panneauMembre"></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-xl-8">
        <div class="carte p-3 h-100" id="blocComposition">
            <h2 class="h6 fw-semibold mb-3"><i class="bi bi-people me-2"></i>Composition de la direction nationale</h2>
            <div class="contenu-skeleton"><div class="skeleton skeleton-chart"></div></div>
            <div class="contenu-reel d-none" id="composition"></div>
        </div>
    </div>
    <div class="col-12 col-xl-4">
        <div class="carte p-3 h-100" id="blocVacants">
            <h2 class="h6 fw-semibold mb-3"><i class="bi bi-person-dash me-2"></i>Postes nationaux vacants</h2>
            <div class="contenu-skeleton"><div class="skeleton skeleton-chart"></div></div>
            <div class="contenu-reel d-none" id="vacants"></div>
            <h2 class="h6 fw-semibold mb-2 mt-4"><i class="bi bi-diagram-3 me-2"></i>Structures nationales</h2>
            <div class="contenu-reel d-none" id="structuresNationales"></div>
        </div>
    </div>
</div>

<div class="carte p-3 mb-4" id="blocBureaux">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="h6 fw-semibold mb-0"><i class="bi bi-map me-2"></i>Bureaux provinciaux</h2>
        <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" id="filtreIncomplets">
            <label class="form-check-label small" for="filtreIncomplets">Seulement les bureaux incomplets</label>
        </div>
    </div>
    <div class="contenu-skeleton"><div class="skeleton skeleton-chart"></div></div>
    <div class="contenu-reel d-none table-responsive" id="bureaux"></div>
</div>

<div class="carte p-3" id="blocHistorique">
    <h2 class="h6 fw-semibold mb-3"><i class="bi bi-clock-history me-2"></i>Anciens membres de la direction nationale</h2>
    <div class="contenu-skeleton"><div class="skeleton skeleton-chart"></div></div>
    <div class="contenu-reel d-none" id="historique"></div>
</div>

<?php ob_start(); ?>
<script src="<?= e(asset_url('assets/js/fiche-membre.js')) ?>"></script>
<script src="<?= e(asset_url('assets/js/affectations.js')) ?>"></script>
<script>
(function () {
    'use strict';

    var donnees = null;
    var blocs = ['#blocComposition', '#blocVacants', '#blocBureaux', '#blocHistorique'];

    function vide(texte) { return '<p class="text-muted small mb-0"><i class="bi bi-inbox me-1"></i>' + App.esc(texte) + '</p>'; }
    function lienFiche(id, nom) {
        return '<a href="#" class="js-fiche" data-membre="' + (+id) + '">' + App.esc(nom) + '</a>';
    }

    function tableauMembres(lignes, avecFin) {
        return '<div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0"><thead><tr>'
            + '<th>Fonction</th><th>Membre</th><th>Structure</th><th>Province du membre</th><th>' + (avecFin ? 'Période' : 'Depuis') + '</th>'
            + '</tr></thead><tbody>' + lignes.map(function (a) {
                return '<tr><td class="fw-semibold">' + App.esc(a.fonction) + '</td><td>' + lienFiche(a.membre_id, a.membre)
                    + (a.numero_national ? '<div class="small text-muted">' + App.esc(a.numero_national) + '</div>' : '') + '</td>'
                    + '<td class="small">' + App.esc(a.structure) + '</td>'
                    + '<td>' + (a.province_membre ? App.esc(a.province_membre) : '<span class="badge text-bg-warning">Sans province</span>') + '</td>'
                    + '<td class="small">' + App.esc(avecFin ? a.debut + ' → ' + a.fin : a.debut) + '</td></tr>';
            }).join('') + '</tbody></table></div>';
    }

    function dessinerBureaux() {
        var incomplets = document.getElementById('filtreIncomplets').checked;
        var lignes = donnees.bureaux.filter(function (b) { return !incomplets || !b.complet; });
        document.getElementById('bureaux').innerHTML = '<table class="table table-sm align-middle mb-0"><thead><tr>'
            + '<th>Province</th><th class="text-end">Membres</th><th class="text-end">Structures</th>'
            + donnees.postes_cles_provinciaux.map(function (p) { return '<th>' + App.esc(p) + '</th>'; }).join('')
            + '<th></th></tr></thead><tbody>' + lignes.map(function (b) {
                return '<tr><td class="fw-semibold">' + App.esc(b.province) + '</td>'
                    + '<td class="text-end">' + b.membres + '</td><td class="text-end">'
                    + (b.structures ? b.structures : '<span class="text-danger">0</span>') + '</td>'
                    + b.postes.map(function (p) {
                        return '<td>' + (p.titulaire ? lienFiche(p.titulaire.membre_id, p.titulaire.membre)
                            : '<span class="badge text-bg-light border text-danger">Vacant</span>') + '</td>';
                    }).join('')
                    + '<td class="text-end"><a class="btn btn-sm btn-outline-primary" href="' + App.baseUrl + '/provinces/' + b.id
                    + '" title="Fiche de la province"><i class="bi bi-arrow-right"></i></a></td></tr>';
            }).join('') + '</tbody></table>';
    }

    function charger() {
        blocs.forEach(function (s) { App.montrerSkeleton(s); });
        App.ajax('api/provinces/direction.php').then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            donnees = rep.data;
            document.getElementById('composition').innerHTML = donnees.composition.length
                ? tableauMembres(donnees.composition, false)
                : vide('Aucun membre affecté aux structures nationales. Utilisez « Affecter un membre ».');
            document.getElementById('vacants').innerHTML = donnees.vacants.length
                ? donnees.vacants.map(function (f) {
                    return '<div class="d-flex justify-content-between border-bottom py-1"><span>' + App.esc(f.nom)
                        + '</span><span class="badge text-bg-light border text-danger">Vacant</span></div>';
                }).join('')
                : '<p class="text-success small mb-0"><i class="bi bi-check-circle me-1"></i>Tous les postes nationaux sont pourvus.</p>';
            document.getElementById('structuresNationales').innerHTML = donnees.structures.length
                ? donnees.structures.map(function (s) {
                    return '<div class="d-flex justify-content-between border-bottom py-1"><span>' + App.esc(s.nom)
                        + ' <span class="small text-muted">' + App.esc(s.type || '') + '</span></span><strong>' + s.membres + '</strong></div>';
                }).join('')
                : vide('Aucune structure nationale. Créez-la dans « Structures du parti » sans province.');
            dessinerBureaux();
            document.getElementById('historique').innerHTML = donnees.historique.length
                ? tableauMembres(donnees.historique, true) : vide('Aucune fonction nationale terminée.');
            blocs.forEach(function (s) { App.cacherSkeleton(s); });
        });
    }

    // Recherche d'un membre à affecter
    function chercher() {
        var q = document.getElementById('rechercheMembre').value.trim();
        var resultats = document.getElementById('resultatsMembre');
        if (q.length < 2) { resultats.innerHTML = ''; return; }
        App.ajax('api/membres/liste.php?par_page=8&q=' + encodeURIComponent(q), { silencieux: true }).then(function (rep) {
            if (!rep.success) { return; }
            resultats.innerHTML = rep.data.length ? rep.data.map(function (m) {
                var nom = [m.nom, m.postnom, m.prenom].filter(Boolean).join(' ');
                return '<button type="button" class="list-group-item list-group-item-action py-1 js-choisir" data-id="' + (+m.id)
                    + '" data-nom="' + App.esc(nom) + '"><strong>' + App.esc(nom) + '</strong> <span class="small text-muted">'
                    + App.esc(m.numero_national || '') + ' · ' + App.esc(m.province || 'sans province') + '</span></button>';
            }).join('') : '<div class="list-group-item small text-muted">Aucun membre trouvé</div>';
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        charger();
        document.getElementById('filtreIncomplets').addEventListener('change', function () { if (donnees) { dessinerBureaux(); } });
        document.addEventListener('click', function (e) {
            var lien = e.target.closest('.js-fiche');
            if (lien) { e.preventDefault(); App.ouvrirFicheMembre(lien.dataset.membre); }
        });
        var btn = document.getElementById('btnAffecter');
        if (btn) {
            btn.addEventListener('click', function () {
                document.getElementById('blocAffecter').classList.remove('d-none');
                document.getElementById('rechercheMembre').focus();
            });
            document.getElementById('rechercheMembre').addEventListener('input', App.debounce(chercher));
            document.getElementById('resultatsMembre').addEventListener('click', function (e) {
                var choix = e.target.closest('.js-choisir');
                if (!choix) { return; }
                document.getElementById('resultatsMembre').innerHTML = '';
                document.getElementById('rechercheMembre').value = choix.dataset.nom;
                var panneau = document.getElementById('panneauMembre');
                App.Affectations.monter(panneau, choix.dataset.id, charger);
            });
        }
    });
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
