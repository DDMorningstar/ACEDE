<?php
/**
 * ACEDE — Tableau de bord
 * Statistiques chargées en AJAX (/api/dashboard/stats.php) avec skeleton
 * loaders pendant le chargement. Le contenu est automatiquement adapté au
 * rôle (national / provincial / OPS) côté serveur.
 */
require_once __DIR__ . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

$titrePage = 'Tableau de bord';
$pageActive = 'dashboard';
$u = Auth::utilisateur();

// Cartes statistiques : [clé API, libellé, icône, couleur de fond, couleur icône]
// Les cartes liées à l'identité visuelle utilisent les couleurs des paramètres.
$c = couleurs_apparence();
$definitionCartes = [
    ['total_membres',     'Total membres',       'bi-people-fill',          $c['primaire_clair'], $c['principale']],
    ['membres_actifs',    'Membres actifs',      'bi-person-check-fill',    '#e6f7ee', '#198754'],
    ['adhesions_jour',    'Adhésions du jour',   'bi-person-plus-fill',     melanger_couleur($c['secondaire'], '#ffffff', 0.85), melanger_couleur($c['secondaire'], '#000000', 0.35)],
    ['adhesions_mois',    'Adhésions du mois',   'bi-calendar-plus-fill',   $c['primaire_clair'], $c['principale']],
    ['dossiers_attente',  'Dossiers en attente', 'bi-hourglass-split',      '#fdf1e7', '#fd7e14'],
    ['dossiers_rejetes',  'Dossiers rejetés',    'bi-x-circle-fill',        melanger_couleur($c['accent'], '#ffffff', 0.9), $c['accent']],
    ['cartes_a_imprimer', 'Cartes à imprimer',   'bi-printer-fill',         '#f0ecfd', '#6610f2'],
    ['cartes_delivrees',  'Cartes délivrées',    'bi-credit-card-2-front-fill', '#e6f9f7', '#0aa2a2'],
];

require TEMPLATES_PATH . '/header.php';
?>

<!-- En-tête de page -->
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="titre-page">Tableau de bord</h1>
        <p class="sous-titre-page mb-0">
            Bonjour <strong><?= e($u['nom_complet']) ?></strong> —
            <?php if ($u['portee_nationale']): ?>
                vue nationale (toutes les provinces)
            <?php elseif (Auth::entite() !== null): ?>
                <?= e(['ville' => 'Ville', 'territoire' => 'Territoire', 'commune' => 'Commune', 'secteur' => 'Secteur', 'chefferie' => 'Chefferie'][Auth::entite()['type']] ?? 'Entité') ?> :
                <?= e(Auth::entite()['nom']) ?> · Province : <?= e($u['province_nom'] ?? '—') ?>
                <?= Auth::aRole('ops_provincial') ? '· vos enregistrements' : '' ?>
            <?php elseif (Auth::aRole('ops_provincial')): ?>
                vos enregistrements · Province : <?= e($u['province_nom'] ?? '—') ?>
            <?php else: ?>
                Province : <?= e($u['province_nom'] ?? '—') ?>
            <?php endif; ?>
        </p>
    </div>
    <button type="button" class="btn btn-primary btn-sm" id="btnActualiser">
        <i class="bi bi-arrow-clockwise me-1"></i>Actualiser
    </button>
</div>

<!-- Cartes statistiques -->
<div class="row g-3 mb-4" id="blocCartesStats">
    <?php foreach ($definitionCartes as [$cle, $libelle, $icone, $fond, $couleur]): ?>
        <div class="col-6 col-md-4 col-xl-3">
            <!-- Skeleton pendant le chargement -->
            <div class="contenu-skeleton">
                <div class="skeleton skeleton-card"></div>
            </div>
            <!-- Contenu réel -->
            <div class="carte carte-stat contenu-reel d-none">
                <div class="icone" style="background: <?= e($fond) ?>; color: <?= e($couleur) ?>;">
                    <i class="bi <?= e($icone) ?>"></i>
                </div>
                <div>
                    <div class="valeur" data-stat="<?= e($cle) ?>">0</div>
                    <div class="libelle"><?= e($libelle) ?></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Graphiques -->
<div class="row g-3 mb-4">
    <div class="col-12 col-xl-6" id="blocGraphEvolution">
        <div class="carte p-3 h-100">
            <h2 class="h6 fw-semibold mb-3"><i class="bi bi-graph-up me-2"></i>Évolution mensuelle des adhésions</h2>
            <div class="contenu-skeleton"><div class="skeleton skeleton-chart"></div></div>
            <div class="contenu-reel d-none" style="height: 280px;">
                <canvas id="graphEvolution"></canvas>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-7 col-xl-3" id="blocGraphProvinces">
        <div class="carte p-3 h-100">
            <h2 class="h6 fw-semibold mb-3"><i class="bi bi-bar-chart me-2"></i>Membres par province (top 10)</h2>
            <div class="contenu-skeleton"><div class="skeleton skeleton-chart"></div></div>
            <div class="contenu-reel d-none" style="height: 280px;">
                <canvas id="graphProvinces"></canvas>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-5 col-xl-3" id="blocGraphSexe">
        <div class="carte p-3 h-100">
            <h2 class="h6 fw-semibold mb-3"><i class="bi bi-gender-ambiguous me-2"></i>Répartition par sexe</h2>
            <div class="contenu-skeleton"><div class="skeleton skeleton-chart"></div></div>
            <div class="contenu-reel d-none" style="height: 280px;">
                <canvas id="graphSexe"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Dernières adhésions -->
<div class="carte p-3" id="blocDernieresAdhesions">
    <h2 class="h6 fw-semibold mb-3"><i class="bi bi-clock-history me-2"></i>Dernières adhésions</h2>

    <!-- Skeleton table -->
    <div class="contenu-skeleton skeleton-table">
        <?php for ($i = 0; $i < 5; $i++): ?>
            <div class="skeleton-ligne">
                <span class="skeleton" style="flex: 0 0 110px;"></span>
                <span class="skeleton"></span>
                <span class="skeleton" style="flex: 0 0 90px;"></span>
                <span class="skeleton" style="flex: 0 0 120px;"></span>
                <span class="skeleton" style="flex: 0 0 130px;"></span>
            </div>
        <?php endfor; ?>
    </div>

    <div class="contenu-reel d-none table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>N° dossier</th>
                    <th>Membre</th>
                    <th>Sexe</th>
                    <th>Province</th>
                    <th>Statut</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody id="corpsDernieresAdhesions">
                <tr><td colspan="6" class="text-center text-muted py-4">Aucune adhésion enregistrée pour le moment</td></tr>
            </tbody>
        </table>
    </div>
</div>

<?php
// ---------------------------------------------------------------------------
// Script propre à la page : chargement AJAX des statistiques + graphiques
// ---------------------------------------------------------------------------
ob_start();
?>
<script>
(function () {
    'use strict';

    var graphiques = {}; // instances Chart.js (détruites avant re-création)

    /** Échappement HTML côté client (les données viennent de la BD). */
    function esc(texte) {
        var div = document.createElement('div');
        div.textContent = texte == null ? '' : String(texte);
        return div.innerHTML;
    }

    function creerGraphique(id, config) {
        if (graphiques[id]) { graphiques[id].destroy(); }
        graphiques[id] = new Chart(document.getElementById(id), config);
    }

    function chargerStatistiques() {
        // Afficher tous les skeletons pendant la requête
        ['#blocCartesStats', '#blocGraphEvolution', '#blocGraphProvinces', '#blocGraphSexe', '#blocDernieresAdhesions']
            .forEach(function (s) { App.montrerSkeleton(s); });

        App.ajax('api/dashboard/stats.php').then(function (rep) {
            if (!rep.success) {
                App.toast('error', rep.message || 'Erreur de chargement des statistiques');
                return;
            }
            var d = rep.data;

            // 1. Cartes statistiques
            Object.keys(d.cartes).forEach(function (cle) {
                var el = document.querySelector('[data-stat="' + cle + '"]');
                if (el) { el.textContent = new Intl.NumberFormat('fr-FR').format(d.cartes[cle]); }
            });
            App.cacherSkeleton('#blocCartesStats');

            // 2. Évolution mensuelle (ligne)
            creerGraphique('graphEvolution', {
                type: 'line',
                data: {
                    labels: d.evolution_mensuelle.labels,
                    datasets: [{
                        label: 'Adhésions',
                        data: d.evolution_mensuelle.valeurs,
                        borderColor: App.couleur('primaire'),
                        backgroundColor: App.couleurRgba(App.couleur('primaire'), 0.12),
                        fill: true,
                        tension: .35,
                        pointRadius: 3,
                        pointBackgroundColor: App.couleur('primaire')
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
                }
            });
            App.cacherSkeleton('#blocGraphEvolution');

            // 3. Membres par province (barres horizontales)
            creerGraphique('graphProvinces', {
                type: 'bar',
                data: {
                    labels: d.par_province.labels,
                    datasets: [{
                        label: 'Membres',
                        data: d.par_province.valeurs,
                        backgroundColor: App.couleur('secondaire'),
                        borderColor: App.couleur('secondaire'),
                        borderWidth: 1,
                        borderRadius: 6
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: { x: { beginAtZero: true, ticks: { precision: 0 } } }
                }
            });
            App.cacherSkeleton('#blocGraphProvinces');

            // 4. Répartition par sexe (doughnut)
            creerGraphique('graphSexe', {
                type: 'doughnut',
                data: {
                    labels: ['Hommes', 'Femmes'],
                    datasets: [{
                        data: [d.par_sexe.hommes, d.par_sexe.femmes],
                        backgroundColor: [App.couleur('primaire'), App.couleur('accent')],
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '62%',
                    plugins: { legend: { position: 'bottom' } }
                }
            });
            App.cacherSkeleton('#blocGraphSexe');

            // 5. Tableau des dernières adhésions
            var corps = document.getElementById('corpsDernieresAdhesions');
            if (d.dernieres_adhesions.length === 0) {
                corps.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">'
                    + 'Aucune adhésion enregistrée pour le moment</td></tr>';
            } else {
                corps.innerHTML = d.dernieres_adhesions.map(function (a) {
                    var nomComplet = [a.nom, a.postnom, a.prenom].filter(Boolean).join(' ');
                    return '<tr>'
                        + '<td class="fw-semibold">' + esc(a.numero_dossier) + '</td>'
                        + '<td>' + esc(nomComplet) + '</td>'
                        + '<td>' + (a.sexe === 'M' ? 'Homme' : 'Femme') + '</td>'
                        + '<td>' + esc(a.province) + '</td>'
                        + '<td><span class="badge-statut" style="background:' + esc(a.statut_couleur || '#6c757d') + '">'
                        + esc(a.statut) + '</span></td>'
                        + '<td class="text-nowrap">' + esc(a.date_creation) + '</td>'
                        + '</tr>';
                }).join('');
            }
            App.cacherSkeleton('#blocDernieresAdhesions');

        }).catch(function () {
            // La gestion 401 (session expirée) est faite par App.ajax
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        chargerStatistiques();
        document.getElementById('btnActualiser').addEventListener('click', chargerStatistiques);
    });
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();

require TEMPLATES_PATH . '/footer.php';
