<?php
/**
 * ACEDE — Module Rapports : statistiques détaillées et exports
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('rapports.voir');
if (Auth::entite() !== null) {
    rediriger(route('dashboard'));
}

$titrePage = 'Rapports';
$pageActive = 'rapports';

require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="titre-page">Rapports</h1>
        <p class="sous-titre-page mb-0">Statistiques détaillées des effectifs, adhésions et cartes</p>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <select class="form-select form-select-sm" id="selAnnee" style="width: auto;">
            <?php for ($a = (int) date('Y'); $a >= (int) date('Y') - 5; $a--): ?>
                <option value="<?= $a ?>"><?= $a ?></option>
            <?php endfor; ?>
        </select>
        <?php if (Auth::peut('rapports.exporter')): ?>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnExporter">
                <i class="bi bi-download me-1"></i>Exporter CSV
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Graphiques -->
<div class="row g-3 mb-3">
    <div class="col-12 col-xl-7" id="blocAdhesions">
        <div class="carte p-3 h-100">
            <h2 class="h6 fw-semibold mb-3"><i class="bi bi-graph-up me-2"></i>Adhésions de l'année (créées / validées)</h2>
            <div class="contenu-skeleton"><div class="skeleton skeleton-chart"></div></div>
            <div class="contenu-reel d-none" style="height: 300px;"><canvas id="graphAdhesions"></canvas></div>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-5" id="blocAge">
        <div class="carte p-3 h-100">
            <h2 class="h6 fw-semibold mb-3"><i class="bi bi-people me-2"></i>Répartition par tranche d'âge</h2>
            <div class="contenu-skeleton"><div class="skeleton skeleton-chart"></div></div>
            <div class="contenu-reel d-none" style="height: 300px;"><canvas id="graphAge"></canvas></div>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-5" id="blocDossiers">
        <div class="carte p-3 h-100">
            <h2 class="h6 fw-semibold mb-3"><i class="bi bi-folder me-2"></i>Dossiers par statut</h2>
            <div class="contenu-skeleton"><div class="skeleton skeleton-chart"></div></div>
            <div class="contenu-reel d-none" style="height: 300px;"><canvas id="graphDossiers"></canvas></div>
        </div>
    </div>
    <div class="col-12 col-xl-7" id="blocTableProvinces">
        <div class="carte p-3 h-100">
            <h2 class="h6 fw-semibold mb-3"><i class="bi bi-geo-alt me-2"></i>Effectifs par province</h2>
            <div class="contenu-skeleton skeleton-table">
                <?php for ($i = 0; $i < 6; $i++): ?>
                    <div class="skeleton-ligne">
                        <span class="skeleton"></span>
                        <span class="skeleton" style="flex: 0 0 70px;"></span>
                        <span class="skeleton" style="flex: 0 0 70px;"></span>
                        <span class="skeleton" style="flex: 0 0 70px;"></span>
                    </div>
                <?php endfor; ?>
            </div>
            <div class="contenu-reel d-none table-responsive" style="max-height: 320px; overflow-y: auto;">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Province</th>
                            <th class="text-end">Total</th>
                            <th class="text-end">Hommes</th>
                            <th class="text-end">Femmes</th>
                            <th class="text-end">Actifs</th>
                            <th class="text-end">En cours</th>
                        </tr>
                    </thead>
                    <tbody id="corpsProvinces"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Cartes de membre -->
<div class="carte p-3" id="blocCartes">
    <h2 class="h6 fw-semibold mb-3"><i class="bi bi-credit-card-2-front me-2"></i>Cartes de membre</h2>
    <div class="contenu-skeleton"><div class="skeleton" style="height: 60px;"></div></div>
    <div class="contenu-reel d-none row g-3 text-center" id="statsCartes"></div>
</div>

<?php
ob_start();
?>
<script>
(function () {
    'use strict';

    var graphiques = {};

    function creerGraphique(id, config) {
        if (graphiques[id]) { graphiques[id].destroy(); }
        graphiques[id] = new Chart(document.getElementById(id), config);
    }

    var libellesStatutCarte = {
        generee: 'Générées', imprimee: 'Imprimées', delivree: 'Délivrées',
        annulee: 'Annulées', remplacee: 'Remplacées', expiree: 'Expirées'
    };
    var moisFr = ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'];

    function charger() {
        ['#blocAdhesions', '#blocAge', '#blocDossiers', '#blocTableProvinces', '#blocCartes']
            .forEach(function (s) { App.montrerSkeleton(s); });

        var annee = document.getElementById('selAnnee').value;
        App.ajax('api/rapports/donnees.php?annee=' + annee).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            var d = rep.data;

            // Adhésions mensuelles
            creerGraphique('graphAdhesions', {
                type: 'bar',
                data: {
                    labels: moisFr,
                    datasets: [
                        { label: 'Dossiers créés', data: d.adhesions_mensuelles.creees,
                          backgroundColor: 'rgba(0,51,160,.75)', borderRadius: 5 },
                        { label: 'Validés (national)', data: d.adhesions_mensuelles.validees,
                          backgroundColor: 'rgba(25,135,84,.75)', borderRadius: 5 }
                    ]
                },
                options: { responsive: true, maintainAspectRatio: false,
                           scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
            });
            App.cacherSkeleton('#blocAdhesions');

            // Tranches d'âge
            creerGraphique('graphAge', {
                type: 'bar',
                data: {
                    labels: d.par_age.map(function (x) { return x.tranche; }),
                    datasets: [{ label: 'Membres', data: d.par_age.map(function (x) { return parseInt(x.total, 10); }),
                                 backgroundColor: '#ffd100', borderColor: '#e6bc00', borderWidth: 1, borderRadius: 5 }]
                },
                options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false,
                           plugins: { legend: { display: false } },
                           scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } }
            });
            App.cacherSkeleton('#blocAge');

            // Dossiers par statut
            creerGraphique('graphDossiers', {
                type: 'doughnut',
                data: {
                    labels: d.dossiers.map(function (x) { return x.libelle; }),
                    datasets: [{ data: d.dossiers.map(function (x) { return parseInt(x.total, 10); }),
                                 backgroundColor: d.dossiers.map(function (x) { return x.couleur || '#6c757d'; }),
                                 borderWidth: 2 }]
                },
                options: { responsive: true, maintainAspectRatio: false, cutout: '55%',
                           plugins: { legend: { position: 'right' } } }
            });
            App.cacherSkeleton('#blocDossiers');

            // Tableau des provinces
            var corps = document.getElementById('corpsProvinces');
            if (!d.par_province.length) {
                corps.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">Aucune donnée</td></tr>';
            } else {
                var fmt = function (n) { return new Intl.NumberFormat('fr-FR').format(parseInt(n || 0, 10)); };
                corps.innerHTML = d.par_province.map(function (p) {
                    return '<tr><td>' + App.esc(p.province) + '</td>'
                        + '<td class="text-end fw-semibold">' + fmt(p.total) + '</td>'
                        + '<td class="text-end">' + fmt(p.hommes) + '</td>'
                        + '<td class="text-end">' + fmt(p.femmes) + '</td>'
                        + '<td class="text-end">' + fmt(p.actifs) + '</td>'
                        + '<td class="text-end">' + fmt(p.en_cours) + '</td></tr>';
                }).join('');
            }
            App.cacherSkeleton('#blocTableProvinces');

            // Cartes
            var conteneurCartes = document.getElementById('statsCartes');
            var totauxCartes = {};
            d.cartes.forEach(function (c) { totauxCartes[c.statut] = parseInt(c.total, 10); });
            conteneurCartes.innerHTML = Object.keys(libellesStatutCarte).map(function (code) {
                return '<div class="col-6 col-md-2">'
                    + '<div class="fs-4 fw-bold">' + new Intl.NumberFormat('fr-FR').format(totauxCartes[code] || 0) + '</div>'
                    + '<div class="small text-muted">' + libellesStatutCarte[code] + '</div></div>';
            }).join('');
            App.cacherSkeleton('#blocCartes');
        }).catch(function () { /* géré par App.ajax */ });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.getElementById('selAnnee').addEventListener('change', charger);
        var btnExporter = document.getElementById('btnExporter');
        if (btnExporter) {
            btnExporter.addEventListener('click', function () {
                window.location.href = App.baseUrl + '/api/rapports/exporter.php';
            });
        }
        charger();
    });
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
