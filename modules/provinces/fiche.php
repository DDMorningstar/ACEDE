<?php
/**
 * ACEDE — Fiche d'une province : situation générale et suivi
 * National : toute province (sélecteur de province).
 * Provincial : uniquement sa province, quel que soit l'identifiant demandé.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('rapports.voir');

if (Auth::entite() !== null) {
    rediriger(route('dashboard'));
}
$pdo = Database::getInstance();
$provinceSession = provinceAutorisee();
$idProvince = (int) ($_GET['id'] ?? 0); // ne pas nommer $id : la barre latérale l'écrase
if ($provinceSession !== null && $idProvince !== $provinceSession) {
    rediriger(route('provinces.fiche', ['id' => $provinceSession]));
}

$stmt = $pdo->prepare('SELECT id, nom FROM provinces WHERE id = :id AND deleted_at IS NULL');
$stmt->execute([':id' => $idProvince]);
$province = $stmt->fetch();
if (!$province) {
    http_response_code(404);
    exit('Province introuvable.');
}
$provinces = Auth::estNational()
    ? $pdo->query('SELECT id, nom FROM provinces WHERE deleted_at IS NULL ORDER BY nom')->fetchAll()
    : [];

$titrePage = 'Province · ' . $province['nom'];
$pageActive = 'provinces';
require TEMPLATES_PATH . '/header.php';

/** Bloc carte avec skeleton. */
function bloc_debut(string $id, string $titre, string $icone, string $classes = ''): void
{
    echo '<div class="carte p-3 h-100 ' . e($classes) . '" id="' . e($id) . '">'
        . '<h2 class="h6 fw-semibold mb-3"><i class="bi ' . e($icone) . ' me-2"></i>' . e($titre) . '</h2>'
        . '<div class="contenu-skeleton"><div class="skeleton skeleton-chart"></div></div>'
        . '<div class="contenu-reel d-none">';
}
function bloc_fin(): void
{
    echo '</div></div>';
}
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <?php if (Auth::estNational()): ?>
            <a class="small text-decoration-none" href="<?= e(route('provinces')) ?>"><i class="bi bi-arrow-left me-1"></i>Toutes les provinces</a>
        <?php endif; ?>
        <h1 class="titre-page mb-0">Province · <?= e($province['nom']) ?></h1>
        <p class="sous-titre-page mb-0" id="sousTitre">Situation générale des membres, des dossiers et des agents</p>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <?php if ($provinces): ?>
            <select class="form-select form-select-sm w-auto" id="choixProvince" aria-label="Changer de province">
                <?php foreach ($provinces as $p): ?>
                    <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === $idProvince ? 'selected' : '' ?>><?= e($p['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <a class="btn btn-outline-primary btn-sm" href="<?= e(route('membres', ['province_id' => $idProvince])) ?>"><i class="bi bi-people me-1"></i>Membres</a>
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="bi bi-printer me-1"></i>Imprimer</button>
        <button type="button" class="btn btn-primary btn-sm" id="btnActualiser"><i class="bi bi-arrow-clockwise me-1"></i>Actualiser</button>
    </div>
</div>

<!-- Indicateurs clés -->
<div class="row g-3 mb-3" id="blocKpi">
    <?php
    $kpis = [
        ['membres', 'Membres', 'bi-people-fill', '#e7f0fb', '#0d47a1'],
        ['actifs', 'Membres actifs', 'bi-person-check-fill', '#e6f7ee', '#198754'],
        ['nouveaux_30j', 'Nouveaux (30 jours)', 'bi-person-plus-fill', '#eef4ff', '#3d63dd'],
        ['dossiers_attente', 'Dossiers en attente', 'bi-hourglass-split', '#fdf1e7', '#fd7e14'],
        ['dossiers_retard', 'Dossiers en retard', 'bi-exclamation-triangle-fill', '#fdecec', '#c62828'],
        ['dossiers_saisie', 'En saisie / correction', 'bi-pencil-square', '#f4f4f4', '#495057'],
        ['cartes_delivrees', 'Cartes délivrées', 'bi-credit-card-2-front-fill', '#e6f9f7', '#0aa2a2'],
        ['actifs_sans_carte', 'Actifs sans carte', 'bi-credit-card', '#f0ecfd', '#6610f2'],
    ];
    foreach ($kpis as [$cle, $libelle, $icone, $fond, $couleur]): ?>
        <div class="col-6 col-md-4 col-xl-3">
            <div class="contenu-skeleton"><div class="skeleton skeleton-card"></div></div>
            <div class="carte carte-stat contenu-reel d-none">
                <div class="icone" style="background: <?= e($fond) ?>; color: <?= e($couleur) ?>;"><i class="bi <?= e($icone) ?>"></i></div>
                <div>
                    <div class="valeur" data-kpi="<?= e($cle) ?>">0</div>
                    <div class="libelle"><?= e($libelle) ?></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Bandeau de performance -->
<div class="carte p-3 mb-4" id="blocPerformance">
    <div class="contenu-skeleton"><div class="skeleton" style="height: 48px;"></div></div>
    <div class="contenu-reel d-none">
        <div class="row g-3 text-center" id="performance"></div>
    </div>
</div>

<!-- Graphiques -->
<div class="row g-3 mb-4">
    <div class="col-12 col-xl-8"><?php bloc_debut('blocEvolution', 'Adhésions sur 12 mois', 'bi-graph-up'); ?>
        <div style="height: 260px;"><canvas id="graphEvolution"></canvas></div>
    <?php bloc_fin(); ?></div>
    <div class="col-12 col-md-6 col-xl-4"><?php bloc_debut('blocSexe', 'Répartition par sexe', 'bi-gender-ambiguous'); ?>
        <div style="height: 260px;"><canvas id="graphSexe"></canvas></div>
    <?php bloc_fin(); ?></div>
    <div class="col-12 col-md-6 col-xl-4"><?php bloc_debut('blocPipeline', 'Circuit des dossiers', 'bi-diagram-2'); ?>
        <div id="pipeline"></div>
    <?php bloc_fin(); ?></div>
    <div class="col-12 col-md-6 col-xl-4"><?php bloc_debut('blocAges', 'Tranches d\'âge', 'bi-bar-chart'); ?>
        <div style="height: 240px;"><canvas id="graphAges"></canvas></div>
    <?php bloc_fin(); ?></div>
    <div class="col-12 col-md-6 col-xl-4"><?php bloc_debut('blocCategories', 'Catégories et statuts', 'bi-tags'); ?>
        <div id="categories"></div>
    <?php bloc_fin(); ?></div>
</div>

<!-- Alertes : dossiers en retard -->
<div class="mb-4"><?php bloc_debut('blocRetards', 'Dossiers en attente depuis trop longtemps', 'bi-alarm', 'border-start border-4 border-danger'); ?>
    <div id="retards"></div>
<?php bloc_fin(); ?></div>

<!-- Implantation et origines -->
<div class="row g-3 mb-4">
    <div class="col-12 col-lg-4"><?php bloc_debut('blocCommunes', 'Implantation (lieu de résidence)', 'bi-geo-alt'); ?>
        <div id="communes"></div>
    <?php bloc_fin(); ?></div>
    <div class="col-12 col-lg-4"><?php bloc_debut('blocOrigines', 'Origine des membres enregistrés ici', 'bi-signpost-split'); ?>
        <div id="origines"></div>
    <?php bloc_fin(); ?></div>
    <div class="col-12 col-lg-4"><?php bloc_debut('blocDiaspora', 'Originaires de la province enregistrés ailleurs', 'bi-arrow-left-right'); ?>
        <div id="diaspora"></div>
    <?php bloc_fin(); ?></div>
</div>

<!-- Organisation : agents et structures -->
<div class="row g-3 mb-4">
    <div class="col-12 col-xl-7"><?php bloc_debut('blocAgents', 'Agents de la province et activité', 'bi-person-badge'); ?>
        <div id="agents" class="table-responsive"></div>
    <?php bloc_fin(); ?></div>
    <div class="col-12 col-xl-5"><?php bloc_debut('blocStructures', 'Structures du parti', 'bi-diagram-3'); ?>
        <div id="structures" class="table-responsive"></div>
    <?php bloc_fin(); ?></div>
</div>

<!-- Dernières adhésions -->
<div class="mb-4"><?php bloc_debut('blocDernieres', 'Dernières adhésions', 'bi-clock-history'); ?>
    <div id="dernieres" class="table-responsive"></div>
<?php bloc_fin(); ?></div>

<?php ob_start(); ?>
<script>
(function () {
    'use strict';

    var provinceId = <?= (int) $idProvince ?>;
    var graphiques = {};
    var nf = new Intl.NumberFormat('fr-FR');
    var LIBELLES_STATUT_MEMBRE = { en_cours: 'En cours', actif: 'Actif', suspendu: 'Suspendu', radie: 'Radié', decede: 'Décédé', archive: 'Archivé' };
    var blocs = ['#blocKpi', '#blocPerformance', '#blocEvolution', '#blocSexe', '#blocPipeline', '#blocAges', '#blocCategories',
                 '#blocRetards', '#blocCommunes', '#blocOrigines', '#blocDiaspora', '#blocAgents', '#blocStructures', '#blocDernieres'];

    function n(v) { return v == null ? '—' : nf.format(v); }
    function vide(texte) { return '<p class="text-muted small mb-0 py-2"><i class="bi bi-inbox me-1"></i>' + App.esc(texte) + '</p>'; }
    function lienMembre(id) { return App.baseUrl + '/adhesions/formulaire/' + encodeURIComponent(id); }
    function badge(libelle, couleur) {
        return '<span class="badge" style="background:' + App.esc(couleur || '#6c757d') + '">' + App.esc(libelle) + '</span>';
    }

    function graphique(id, config) {
        if (graphiques[id]) { graphiques[id].destroy(); }
        graphiques[id] = new Chart(document.getElementById(id), config);
    }

    /** Liste à barres horizontales (lieu, nombre) en HTML. */
    function barres(lignes, cleLibelle, texteVide) {
        if (!lignes.length) { return vide(texteVide); }
        var max = Math.max.apply(null, lignes.map(function (l) { return +l.nb; }));
        return lignes.map(function (l) {
            var largeur = max ? Math.max(4, Math.round(100 * l.nb / max)) : 0;
            return '<div class="mb-2"><div class="d-flex justify-content-between small"><span>' + App.esc(l[cleLibelle])
                + '</span><strong>' + n(+l.nb) + '</strong></div>'
                + '<div class="progress" style="height:6px"><div class="progress-bar" style="width:' + largeur + '%;background:'
                + App.couleur('primaire') + '"></div></div></div>';
        }).join('');
    }

    function rendre(d) {
        var k = d.kpi;
        Object.keys(k).forEach(function (cle) {
            var el = document.querySelector('[data-kpi="' + cle + '"]');
            if (el) { el.textContent = n(k[cle]); }
        });
        document.getElementById('sousTitre').textContent = 'Situation générale au ' + d.genere_le
            + (d.rang ? ' · ' + d.rang.position + 'e province sur ' + d.rang.sur + ' (' + String(d.rang.part_nationale).replace('.', ',') + ' % des membres rattachés à une province)' : '');

        var perf = [
            ['Taux de validation', k.taux_validation == null ? '—' : k.taux_validation + ' %', 'Dossiers validés au national / dossiers traités'],
            ['Délai moyen de validation', k.delai_validation_jours == null ? '—' : String(k.delai_validation_jours).replace('.', ',') + ' j', 'De la soumission à la validation nationale'],
            ['Couverture en cartes', k.taux_carte == null ? '—' : k.taux_carte + ' %', 'Membres actifs ayant reçu leur carte'],
            ['Agents actifs (30 j)', n(k.agents_actifs_30j) + ' / ' + n(k.agents), 'Agents connectés au cours des 30 derniers jours'],
            ['Structures', n(k.structures), 'Structures du parti dans la province'],
            ['Dossiers rejetés', n(k.dossiers_rejetes), 'Depuis la création']
        ];
        document.getElementById('performance').innerHTML = perf.map(function (p) {
            return '<div class="col-6 col-md-4 col-xl-2"><div class="small text-muted">' + App.esc(p[0]) + '</div>'
                + '<div class="fs-5 fw-bold" title="' + App.esc(p[2]) + '">' + App.esc(p[1]) + '</div></div>';
        }).join('');

        graphique('graphEvolution', {
            type: 'line',
            data: { labels: d.evolution.labels, datasets: [{ data: d.evolution.valeurs, borderColor: App.couleur('primaire'),
                backgroundColor: App.couleurRgba(App.couleur('primaire'), 0.12), fill: true, tension: .35, pointRadius: 3 }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
        graphique('graphSexe', {
            type: 'doughnut',
            data: { labels: ['Hommes', 'Femmes'], datasets: [{ data: [d.profil.sexe.hommes, d.profil.sexe.femmes],
                backgroundColor: [App.couleur('primaire'), App.couleur('accent')], borderWidth: 2 }] },
            options: { responsive: true, maintainAspectRatio: false, cutout: '62%', plugins: { legend: { position: 'bottom' } } }
        });
        graphique('graphAges', {
            type: 'bar',
            data: { labels: d.profil.tranches.map(function (t) { return t.tranche; }),
                datasets: [{ data: d.profil.tranches.map(function (t) { return +t.nb; }), backgroundColor: App.couleur('secondaire'), borderRadius: 6 }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });

        var pipeline = d.pipeline.filter(function (s) { return +s.nb > 0; });
        document.getElementById('pipeline').innerHTML = pipeline.length ? pipeline.map(function (s) {
            return '<div class="d-flex justify-content-between align-items-center py-1 border-bottom">'
                + badge(s.libelle, s.couleur) + '<strong>' + n(+s.nb) + '</strong></div>';
        }).join('') : vide('Aucun dossier dans cette province.');

        var cat = d.profil.categories.length ? barres(d.profil.categories, 'libelle', '') : '';
        var statuts = d.profil.statuts.map(function (s) { return { libelle: LIBELLES_STATUT_MEMBRE[s.statut] || s.statut, nb: s.nb }; });
        document.getElementById('categories').innerHTML = (cat ? '<div class="small fw-semibold text-muted mb-2">Catégories</div>' + cat : '')
            + '<div class="small fw-semibold text-muted mb-2 mt-3">Statut des membres</div>' + barres(statuts, 'libelle', 'Aucun membre.');

        document.getElementById('retards').innerHTML = d.retards.length
            ? '<div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>N° dossier</th><th>Membre</th><th>Statut</th><th class="text-end">Attente</th><th></th></tr></thead><tbody>'
              + d.retards.map(function (r) {
                  return '<tr><td>' + App.esc(r.numero_dossier) + '</td><td>' + App.esc(r.membre) + '</td><td>' + badge(r.statut, r.couleur)
                      + '</td><td class="text-end"><span class="badge text-bg-danger">' + n(+r.jours) + ' j</span></td>'
                      + '<td class="text-end"><a class="btn btn-sm btn-outline-primary" href="' + App.baseUrl + '/validation" title="Traiter"><i class="bi bi-clipboard-check"></i></a></td></tr>';
              }).join('') + '</tbody></table></div>'
            : '<p class="text-success small mb-0 py-2"><i class="bi bi-check-circle me-1"></i>Aucun dossier en attente depuis plus de '
              + d.seuil_retard_jours + ' jours.</p>';

        document.getElementById('communes').innerHTML = barres(d.communes, 'lieu', 'Aucune adresse de résidence renseignée.');
        document.getElementById('origines').innerHTML = barres(d.origines, 'province', 'Aucune origine renseignée.');
        document.getElementById('diaspora').innerHTML = barres(d.diaspora, 'province', 'Aucun originaire de la province enregistré ailleurs.');

        document.getElementById('agents').innerHTML = d.agents.length
            ? '<table class="table table-sm align-middle mb-0"><thead><tr><th>Agent</th><th>Rôle</th><th class="text-end">Dossiers</th><th class="text-end">30 j</th><th>Dernière connexion</th></tr></thead><tbody>'
              + d.agents.map(function (a) {
                  var etat = (+a.est_bloque) ? ' <span class="badge text-bg-danger">Bloqué</span>' : (!(+a.actif) ? ' <span class="badge text-bg-secondary">Inactif</span>' : '');
                  return '<tr><td><div class="fw-semibold">' + App.esc(a.nom) + etat + '</div><div class="small text-muted">' + App.esc(a.username) + '</div></td>'
                      + '<td class="small">' + App.esc(a.roles || '—') + '</td><td class="text-end">' + n(+a.dossiers_saisis) + '</td>'
                      + '<td class="text-end">' + n(+a.dossiers_30j) + '</td><td class="small">' + App.esc(a.derniere_connexion || 'Jamais') + '</td></tr>';
              }).join('') + '</tbody></table>'
            : vide('Aucun agent rattaché à cette province. Créez un administrateur provincial et des opérateurs de saisie dans Utilisateurs.');

        document.getElementById('structures').innerHTML = d.structures.length
            ? '<table class="table table-sm align-middle mb-0"><thead><tr><th>Structure</th><th>Type</th><th class="text-end">Affectés</th></tr></thead><tbody>'
              + d.structures.map(function (s) {
                  return '<tr><td>' + App.esc(s.nom) + ((+s.est_active) ? '' : ' <span class="badge text-bg-secondary">Inactive</span>')
                      + '</td><td class="small">' + App.esc(s.type || '—') + '</td><td class="text-end">' + n(+s.affectes) + '</td></tr>';
              }).join('') + '</tbody></table>'
            : vide('Aucune structure du parti enregistrée pour cette province.');

        document.getElementById('dernieres').innerHTML = d.dernieres.length
            ? '<table class="table table-sm table-hover align-middle mb-0"><thead><tr><th>N° dossier</th><th>Membre</th><th>Statut</th><th>Date</th></tr></thead><tbody>'
              + d.dernieres.map(function (a) {
                  return '<tr><td>' + App.esc(a.numero_dossier) + '</td><td><a href="' + lienMembre(a.membre_id) + '">' + App.esc(a.membre)
                      + '</a></td><td>' + badge(a.statut, a.couleur) + '</td><td>' + App.esc(a.date) + '</td></tr>';
              }).join('') + '</tbody></table>'
            : vide('Aucune adhésion enregistrée dans cette province.');

        blocs.forEach(function (s) { App.cacherSkeleton(s); });
    }

    function charger() {
        blocs.forEach(function (s) { App.montrerSkeleton(s); });
        App.ajax('api/provinces/detail.php?id=' + provinceId).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            rendre(rep.data);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        charger();
        document.getElementById('btnActualiser').addEventListener('click', charger);
        var choix = document.getElementById('choixProvince');
        if (choix) {
            choix.addEventListener('change', function () {
                window.location.href = App.baseUrl + '/provinces/' + encodeURIComponent(choix.value);
            });
        }
    });
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
