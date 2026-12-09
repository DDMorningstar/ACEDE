<?php
/**
 * ACEDE — Vue nationale par province
 * Tableau de pilotage : situation de chaque province sur une seule page,
 * avec accès à la fiche détaillée. Comptes provinciaux : redirigés vers la
 * fiche de leur propre province.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('rapports.voir');
if (!Auth::estNational()) {
    rediriger(route('provinces.fiche', ['id' => (int) (Auth::utilisateur()['province_id'] ?? 0)]));
}

$titrePage = 'Provinces';
$pageActive = 'provinces';
require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="titre-page">Situation des provinces</h1>
        <p class="sous-titre-page mb-0">Suivi des membres, des dossiers et des cartes, province par province</p>
    </div>
    <div class="d-flex gap-2">
        <span class="text-muted small align-self-center" id="horodatage"></span>
        <a class="btn btn-outline-primary btn-sm" href="<?= e(route('provinces.direction')) ?>"><i class="bi bi-bank me-1"></i>Direction nationale</a>
        <button type="button" class="btn btn-primary btn-sm" id="btnActualiser">
            <i class="bi bi-arrow-clockwise me-1"></i>Actualiser
        </button>
    </div>
</div>

<!-- Totaux nationaux -->
<div class="row g-3 mb-4" id="blocTotaux">
    <?php
    $totaux = [
        ['membres', 'Membres', 'bi-people-fill', '#e7f0fb', '#0d47a1'],
        ['actifs', 'Membres actifs', 'bi-person-check-fill', '#e6f7ee', '#198754'],
        ['nouveaux_30j', 'Nouveaux (30 jours)', 'bi-person-plus-fill', '#eef4ff', '#3d63dd'],
        ['dossiers_attente', 'Dossiers en attente', 'bi-hourglass-split', '#fdf1e7', '#fd7e14'],
        ['dossiers_retard', 'En retard', 'bi-exclamation-triangle-fill', '#fdecec', '#c62828'],
        ['cartes_delivrees', 'Cartes délivrées', 'bi-credit-card-2-front-fill', '#e6f9f7', '#0aa2a2'],
        ['provinces_actives', 'Provinces avec membres', 'bi-map-fill', '#f0ecfd', '#6610f2'],
        ['agents', 'Agents provinciaux', 'bi-person-badge-fill', '#f4f4f4', '#495057'],
    ];
    foreach ($totaux as [$cle, $libelle, $icone, $fond, $couleur]): ?>
        <div class="col-6 col-md-4 col-xl-3">
            <div class="contenu-skeleton"><div class="skeleton skeleton-card"></div></div>
            <div class="carte carte-stat contenu-reel d-none">
                <div class="icone" style="background: <?= e($fond) ?>; color: <?= e($couleur) ?>;"><i class="bi <?= e($icone) ?>"></i></div>
                <div>
                    <div class="valeur" data-total="<?= e($cle) ?>">0</div>
                    <div class="libelle"><?= e($libelle) ?></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Membres non rattachés à une province -->
<div class="carte p-3 mb-4 border-start border-4 border-warning d-none" id="blocSansProvince">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <div>
            <h2 class="h6 fw-semibold mb-1"><i class="bi bi-exclamation-diamond me-2 text-warning"></i><span id="titreSansProvince"></span></h2>
            <p class="text-muted small mb-0">Ces membres n'apparaissent dans aucune province : les comptes provinciaux ne les voient pas et ils échappent aux analyses. Rattachez chacun à sa province d'enregistrement — un membre de la direction nationale garde sa fonction nationale.</p>
        </div>
        <button type="button" class="btn btn-sm btn-outline-warning" id="btnAfficherSansProvince"><i class="bi bi-list-check me-1"></i>Afficher et rattacher</button>
    </div>
    <div class="d-none" id="zoneSansProvince">
        <div class="d-flex flex-wrap align-items-center gap-2 my-3" id="barreRattachement">
            <span class="small"><strong id="nbSelection">0</strong> sélectionné(s)</span>
            <select class="form-select form-select-sm w-auto" id="provinceCible" aria-label="Province de rattachement"><option value="">Choisir la province…</option></select>
            <button type="button" class="btn btn-sm btn-warning" id="btnRattacher" disabled><i class="bi bi-box-arrow-in-right me-1"></i>Rattacher</button>
        </div>
        <div class="table-responsive" style="max-height: 420px;">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="sticky-top bg-white"><tr>
                    <th style="width:32px"><input class="form-check-input" type="checkbox" id="toutSelectionner" aria-label="Tout sélectionner"></th>
                    <th>N° national</th><th>Membre</th><th>Sexe</th><th>Téléphone</th><th>Statut</th>
                </tr></thead>
                <tbody id="corpsSansProvince"></tbody>
            </table>
        </div>
        <p class="text-muted small mt-2 mb-0" id="noteSansProvince"></p>
    </div>
</div>

<!-- Graphique de comparaison -->
<div class="carte p-3 mb-4" id="blocGraphique">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 class="h6 fw-semibold mb-0"><i class="bi bi-bar-chart-line me-2"></i>Comparaison des provinces</h2>
        <select class="form-select form-select-sm w-auto" id="choixIndicateur" aria-label="Indicateur comparé">
            <option value="membres">Membres</option>
            <option value="actifs">Membres actifs</option>
            <option value="nouveaux_30j">Nouveaux (30 jours)</option>
            <option value="dossiers_attente">Dossiers en attente</option>
            <option value="dossiers_retard">Dossiers en retard</option>
            <option value="cartes_delivrees">Cartes délivrées</option>
            <option value="actifs_sans_carte">Actifs sans carte</option>
        </select>
    </div>
    <div class="contenu-skeleton"><div class="skeleton skeleton-chart"></div></div>
    <div class="contenu-reel d-none" style="height: 300px;"><canvas id="graphComparaison"></canvas></div>
</div>

<!-- Tableau des provinces -->
<div class="carte p-3" id="blocTableau">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 class="h6 fw-semibold mb-0"><i class="bi bi-table me-2"></i>Tableau de bord par province</h2>
        <div class="d-flex flex-wrap gap-2">
            <input type="search" class="form-control form-control-sm" id="filtreNom" placeholder="Filtrer une province…" style="max-width: 200px;">
            <div class="form-check form-switch align-self-center mb-0">
                <input class="form-check-input" type="checkbox" id="filtreAvecMembres">
                <label class="form-check-label small" for="filtreAvecMembres">Seulement avec membres</label>
            </div>
        </div>
    </div>
    <div class="contenu-skeleton skeleton-table">
        <?php for ($i = 0; $i < 6; $i++): ?>
            <div class="skeleton-ligne"><span class="skeleton"></span><span class="skeleton" style="flex: 0 0 80px;"></span><span class="skeleton" style="flex: 0 0 80px;"></span><span class="skeleton" style="flex: 0 0 120px;"></span></div>
        <?php endfor; ?>
    </div>
    <div class="contenu-reel d-none table-responsive">
        <table class="table table-hover align-middle mb-0 tableau-provinces">
            <thead>
                <tr>
                    <th data-tri="nom" role="button">Province</th>
                    <th data-tri="membres" role="button" class="text-end">Membres</th>
                    <th data-tri="actifs" role="button" class="text-end">Actifs</th>
                    <th data-tri="nouveaux_30j" role="button" class="text-end">30 j</th>
                    <th data-tri="dossiers_attente" role="button" class="text-end">En attente</th>
                    <th data-tri="dossiers_retard" role="button" class="text-end">Retard</th>
                    <th data-tri="taux_validation" role="button" class="text-end">Validation</th>
                    <th data-tri="taux_carte" role="button" class="text-end">Cartes</th>
                    <th data-tri="structures" role="button" class="text-end">Structures</th>
                    <th data-tri="agents" role="button" class="text-end">Agents</th>
                    <th></th>
                </tr>
            </thead>
            <tbody id="corpsProvinces"></tbody>
            <tfoot id="piedProvinces" class="fw-semibold"></tfoot>
        </table>
    </div>
    <p class="text-muted small mt-2 mb-0">
        <i class="bi bi-info-circle me-1"></i>
        « Retard » : dossiers en attente depuis plus de <span id="seuilRetard">7</span> jours.
        « Validation » : part des dossiers validés au niveau national parmi les dossiers traités.
        « Cartes » : part des membres actifs ayant reçu leur carte.
    </p>
</div>

<?php ob_start(); ?>
<script>
(function () {
    'use strict';

    var donnees = null, graphique = null;
    var tri = { cle: 'membres', sens: -1 };
    var nf = new Intl.NumberFormat('fr-FR');

    function n(v) { return v == null ? '—' : nf.format(v); }
    function pct(v) { return v == null ? '<span class="text-muted">—</span>' : v + ' %'; }
    function lienFiche(id) { return App.baseUrl + '/provinces/' + encodeURIComponent(id); }

    function dessinerGraphique() {
        var cle = document.getElementById('choixIndicateur').value;
        var lignes = donnees.provinces.slice().sort(function (a, b) { return b[cle] - a[cle]; })
            .filter(function (p) { return p[cle] > 0; });
        if (graphique) { graphique.destroy(); }
        graphique = new Chart(document.getElementById('graphComparaison'), {
            type: 'bar',
            data: {
                labels: lignes.map(function (p) { return p.nom; }),
                datasets: [{
                    data: lignes.map(function (p) { return p[cle]; }),
                    backgroundColor: cle === 'dossiers_retard' ? '#c62828' : App.couleur('primaire'),
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
                onClick: function (evt, elements) {
                    if (elements.length) { window.location.href = lienFiche(lignes[elements[0].index].id); }
                }
            }
        });
    }

    function dessinerTableau() {
        var filtre = document.getElementById('filtreNom').value.trim().toLowerCase();
        var avecMembres = document.getElementById('filtreAvecMembres').checked;
        var lignes = donnees.provinces.filter(function (p) {
            return (!filtre || p.nom.toLowerCase().indexOf(filtre) !== -1) && (!avecMembres || p.membres > 0);
        }).sort(function (a, b) {
            var x = a[tri.cle], y = b[tri.cle];
            if (typeof x === 'string') { return tri.sens * x.localeCompare(y, 'fr'); }
            return tri.sens * ((x == null ? -1 : x) - (y == null ? -1 : y));
        });

        document.getElementById('corpsProvinces').innerHTML = lignes.length ? lignes.map(function (p) {
            var vide = p.membres === 0 && p.dossiers_total === 0;
            return '<tr class="' + (vide ? 'text-muted' : '') + '" data-id="' + p.id + '" role="button">'
                + '<td class="fw-semibold">' + App.esc(p.nom) + '</td>'
                + '<td class="text-end">' + n(p.membres) + '</td>'
                + '<td class="text-end">' + n(p.actifs) + '</td>'
                + '<td class="text-end">' + (p.nouveaux_30j ? '<span class="text-success">+' + n(p.nouveaux_30j) + '</span>' : '0') + '</td>'
                + '<td class="text-end">' + (p.dossiers_attente ? '<span class="badge text-bg-warning">' + n(p.dossiers_attente) + '</span>' : '0') + '</td>'
                + '<td class="text-end">' + (p.dossiers_retard ? '<span class="badge text-bg-danger">' + n(p.dossiers_retard) + '</span>' : '0') + '</td>'
                + '<td class="text-end">' + pct(p.taux_validation) + '</td>'
                + '<td class="text-end">' + pct(p.taux_carte) + '</td>'
                + '<td class="text-end">' + n(p.structures) + '</td>'
                + '<td class="text-end">' + n(p.agents) + '</td>'
                + '<td class="text-end"><a class="btn btn-sm btn-outline-primary" href="' + lienFiche(p.id) + '" title="Ouvrir la fiche"><i class="bi bi-arrow-right"></i></a></td>'
                + '</tr>';
        }).join('') : '<tr><td colspan="11" class="text-center text-muted py-4">Aucune province ne correspond</td></tr>';

        var t = donnees.totaux;
        document.getElementById('piedProvinces').innerHTML = '<tr class="table-light">'
            + '<td>Total national</td>'
            + '<td class="text-end">' + n(t.membres) + '</td><td class="text-end">' + n(t.actifs) + '</td>'
            + '<td class="text-end">' + n(t.nouveaux_30j) + '</td><td class="text-end">' + n(t.dossiers_attente) + '</td>'
            + '<td class="text-end">' + n(t.dossiers_retard) + '</td><td class="text-end">' + pct(t.taux_validation) + '</td>'
            + '<td class="text-end">' + pct(t.taux_carte) + '</td><td class="text-end">' + n(t.structures) + '</td>'
            + '<td class="text-end">' + n(t.agents) + '</td><td></td></tr>';

        document.querySelectorAll('.tableau-provinces th[data-tri]').forEach(function (th) {
            th.classList.toggle('text-primary', th.dataset.tri === tri.cle);
        });
    }

    function charger() {
        ['#blocTotaux', '#blocGraphique', '#blocTableau'].forEach(function (s) { App.montrerSkeleton(s); });
        App.ajax('api/provinces/synthese.php').then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            donnees = rep.data;
            Object.keys(donnees.totaux).forEach(function (cle) {
                var el = document.querySelector('[data-total="' + cle + '"]');
                if (el) { el.textContent = n(donnees.totaux[cle]); }
            });
            document.getElementById('seuilRetard').textContent = donnees.seuil_retard_jours;
            document.getElementById('horodatage').textContent = 'Données du ' + donnees.genere_le;
            App.cacherSkeleton('#blocTotaux');
            afficherBlocSansProvince();
            dessinerGraphique();
            App.cacherSkeleton('#blocGraphique');
            dessinerTableau();
            App.cacherSkeleton('#blocTableau');
        });
    }

    // ------------------------------------------------------------------
    // Membres non rattachés : sélection + rattachement à une province
    // ------------------------------------------------------------------
    function afficherBlocSansProvince() {
        var nb = donnees.totaux.sans_province || 0;
        var bloc = document.getElementById('blocSansProvince');
        bloc.classList.toggle('d-none', nb === 0);
        if (!nb) { return; }
        var dontDirection = donnees.totaux.sans_province_direction || 0;
        document.getElementById('titreSansProvince').textContent = n(nb) + ' membre(s) sans province'
            + (dontDirection ? ' — dont ' + n(dontDirection) + ' de la direction nationale' : '');
        document.getElementById('btnAfficherSansProvince').classList.toggle('d-none', !donnees.peut_rattacher);
        var sel = document.getElementById('provinceCible');
        sel.innerHTML = '<option value="">Choisir la province…</option>' + donnees.provinces_liste.map(function (p) {
            return '<option value="' + p.id + '">' + App.esc(p.nom) + '</option>';
        }).join('');
        if (!document.getElementById('zoneSansProvince').classList.contains('d-none')) { chargerSansProvince(); }
    }

    function selectionnes() {
        return Array.from(document.querySelectorAll('.choix-membre:checked')).map(function (c) { return +c.value; });
    }

    function majSelection() {
        var nb = selectionnes().length;
        document.getElementById('nbSelection').textContent = nb;
        document.getElementById('btnRattacher').disabled = !nb || !document.getElementById('provinceCible').value;
    }

    function chargerSansProvince() {
        App.ajax('api/membres/liste.php?province_id=aucune&par_page=100').then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            var libStatut = { en_cours: 'En cours', actif: 'Actif', suspendu: 'Suspendu', radie: 'Radié', decede: 'Décédé', archive: 'Archivé' };
            document.getElementById('corpsSansProvince').innerHTML = rep.data.map(function (m) {
                var nom = [m.nom, m.postnom, m.prenom].filter(Boolean).join(' ');
                return '<tr><td><input class="form-check-input choix-membre" type="checkbox" value="' + (+m.id) + '" aria-label="Sélectionner ' + App.esc(nom) + '"></td>'
                    + '<td>' + App.esc(m.numero_national || '—') + '</td><td class="fw-semibold">' + App.esc(nom) + '</td>'
                    + '<td>' + App.esc(m.sexe || '') + '</td><td>' + App.esc(m.telephone || '—') + '</td>'
                    + '<td>' + App.esc(libStatut[m.statut] || m.statut) + '</td></tr>';
            }).join('');
            var total = rep.meta && rep.meta.total ? rep.meta.total : rep.data.length;
            document.getElementById('noteSansProvince').textContent = total > rep.data.length
                ? 'Affichage des ' + rep.data.length + ' premiers sur ' + total + ' : la liste se recharge après chaque rattachement.' : '';
            document.getElementById('toutSelectionner').checked = false;
            majSelection();
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.getElementById('btnAfficherSansProvince').addEventListener('click', function () {
            document.getElementById('zoneSansProvince').classList.remove('d-none');
            this.classList.add('d-none');
            chargerSansProvince();
        });
        document.getElementById('corpsSansProvince').addEventListener('change', majSelection);
        document.getElementById('provinceCible').addEventListener('change', majSelection);
        document.getElementById('toutSelectionner').addEventListener('change', function () {
            var coche = this.checked;
            document.querySelectorAll('.choix-membre').forEach(function (c) { c.checked = coche; });
            majSelection();
        });
        document.getElementById('btnRattacher').addEventListener('click', function () {
            var ids = selectionnes();
            var sel = document.getElementById('provinceCible');
            var nomProvince = sel.options[sel.selectedIndex].text;
            Swal.fire({
                icon: 'question',
                title: 'Rattacher ' + ids.length + ' membre(s) à ' + nomProvince + ' ?',
                text: 'Ils seront visibles par les comptes de cette province, et leurs dossiers d\'adhésion suivront. Vous pourrez les rattacher ailleurs plus tard si besoin.',
                showCancelButton: true, confirmButtonText: 'Rattacher', cancelButtonText: 'Annuler',
                confirmButtonColor: App.couleur('primaire')
            }).then(function (r) {
                if (!r.isConfirmed) { return; }
                App.ajax('api/membres/rattacher_province.php', { method: 'POST', data: { membre_ids: ids, province_id: +sel.value } })
                    .then(function (rep) {
                        App.toast(rep.success ? 'success' : 'error', rep.message);
                        if (rep.success) { charger(); }
                    });
            });
        });
    });

    document.addEventListener('DOMContentLoaded', function () {
        charger();
        document.getElementById('btnActualiser').addEventListener('click', charger);
        document.getElementById('choixIndicateur').addEventListener('change', function () { if (donnees) { dessinerGraphique(); } });
        document.getElementById('filtreNom').addEventListener('input', function () { if (donnees) { dessinerTableau(); } });
        document.getElementById('filtreAvecMembres').addEventListener('change', function () { if (donnees) { dessinerTableau(); } });
        document.querySelectorAll('.tableau-provinces th[data-tri]').forEach(function (th) {
            th.addEventListener('click', function () {
                tri = { cle: th.dataset.tri, sens: tri.cle === th.dataset.tri ? -tri.sens : (th.dataset.tri === 'nom' ? 1 : -1) };
                if (donnees) { dessinerTableau(); }
            });
        });
        document.getElementById('corpsProvinces').addEventListener('click', function (e) {
            var tr = e.target.closest('tr[data-id]');
            if (tr && !e.target.closest('a')) { window.location.href = lienFiche(tr.dataset.id); }
        });
    });
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
