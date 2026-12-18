<?php
/**
 * ACEDE — Module Adhésions : suivi des dossiers (brouillons, soumis, rejets...)
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('membres.creer');

$titrePage = 'Adhésions';
$pageActive = 'adhesions';

$statuts = Database::getInstance()
    ->query('SELECT code, libelle FROM statuts_adhesion ORDER BY ordre_affichage')
    ->fetchAll();

require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="titre-page">Dossiers d'adhésion</h1>
        <p class="sous-titre-page mb-0">Suivi des dossiers enregistrés et de leur progression</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-primary btn-sm" href="<?= e(route('adhesions.imprimable')) ?>">
            <i class="bi bi-printer me-1"></i>Formulaire imprimable (rural)
        </a>
        <a class="btn btn-primary btn-sm" href="<?= e(route('adhesions.formulaire')) ?>">
            <i class="bi bi-person-plus me-1"></i>Nouvelle adhésion
        </a>
    </div>
</div>

<!-- Filtres -->
<div class="carte p-3 mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-5">
            <label class="form-label small mb-1">Recherche</label>
            <input type="search" class="form-control form-control-sm" id="filtreRecherche"
                   placeholder="N° de dossier ou nom du membre...">
        </div>
        <div class="col-8 col-md-4">
            <label class="form-label small mb-1">Statut du dossier</label>
            <select class="form-select form-select-sm" id="filtreStatut">
                <option value="">Tous</option>
                <?php foreach ($statuts as $s): ?>
                    <option value="<?= e($s['code']) ?>"><?= e($s['libelle']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-4 col-md-3">
            <button type="button" class="btn btn-outline-secondary btn-sm w-100" id="btnReinitialiser">
                <i class="bi bi-x-circle me-1"></i>Réinitialiser
            </button>
        </div>
    </div>
</div>

<!-- Tableau -->
<div class="carte p-3" id="blocListe">
    <div class="contenu-skeleton skeleton-table">
        <?php for ($i = 0; $i < 8; $i++): ?>
            <div class="skeleton-ligne">
                <span class="skeleton" style="flex: 0 0 120px;"></span>
                <span class="skeleton"></span>
                <span class="skeleton" style="flex: 0 0 110px;"></span>
                <span class="skeleton" style="flex: 0 0 130px;"></span>
            </div>
        <?php endfor; ?>
    </div>

    <div class="contenu-reel d-none">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-2">
                <thead>
                    <tr>
                        <th>N° dossier</th>
                        <th>Membre</th>
                        <th>Province</th>
                        <th>Statut</th>
                        <th>Créé le</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody id="corpsListe"></tbody>
            </table>
        </div>
        <div id="paginationListe"></div>
    </div>
</div>

<?php
ob_start();
?>
<script>
(function () {
    'use strict';

    var etat = { page: 1 };
    var statutsSoumissibles = ['brouillon', 'incomplet', 'retourne_correction'];

    function chargerListe() {
        App.montrerSkeleton('#blocListe');
        var qs = new URLSearchParams({ page: etat.page });
        var q = document.getElementById('filtreRecherche').value.trim();
        var statut = document.getElementById('filtreStatut').value;
        if (q) { qs.append('q', q); }
        if (statut) { qs.append('statut', statut); }

        App.ajax('api/adhesions/liste.php?' + qs.toString()).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            var corps = document.getElementById('corpsListe');

            if (!rep.data.length) {
                corps.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">Aucun dossier trouvé</td></tr>';
            } else {
                corps.innerHTML = rep.data.map(function (a) {
                    var nomComplet = [a.nom, a.postnom, a.prenom].filter(Boolean).join(' ');
                    var actions = '<div class="btn-group btn-group-sm">';
                    if (statutsSoumissibles.indexOf(a.statut_code) !== -1) {
                        actions += '<a class="btn btn-outline-primary" title="Modifier la saisie" '
                            + 'href="' + App.baseUrl + '/adhesions/formulaire/' + a.membre_id + '">'
                            + '<i class="bi bi-pencil"></i></a>'
                            + '<button type="button" class="btn btn-outline-success js-soumettre" title="Soumettre pour vérification" '
                            + 'data-id="' + a.id + '" data-numero="' + App.esc(a.numero_dossier) + '">'
                            + '<i class="bi bi-send"></i></button>';
                    }
                    actions += '<button type="button" class="btn btn-outline-secondary js-voir" title="Voir la fiche" '
                        + 'data-nom="' + App.esc(nomComplet) + '"><i class="bi bi-eye"></i></button></div>';

                    var rejet = a.statut_code === 'rejete' && a.motif_rejet
                        ? '<div class="small text-danger">' + App.esc(a.motif_rejet) + '</div>' : '';

                    return '<tr>'
                        + '<td class="fw-semibold">' + App.esc(a.numero_dossier)
                        + (a.source === 'en_ligne' ? ' <span class="badge text-bg-info" title="Demande déposée par le membre sur la page publique"><i class="bi bi-globe"></i> En ligne</span>' : '') + '</td>'
                        + '<td>' + App.esc(nomComplet) + '</td>'
                        + '<td>' + App.esc(a.province || '—') + '</td>'
                        + '<td>' + App.badge(a.statut, a.statut_couleur) + rejet + '</td>'
                        + '<td class="text-nowrap">' + App.esc(a.cree_le) + '</td>'
                        + '<td class="text-end">' + actions + '</td>'
                        + '</tr>';
                }).join('');
            }

            App.pagination('#paginationListe', rep.meta, function (p) { etat.page = p; chargerListe(); });
            App.cacherSkeleton('#blocListe');

            document.querySelectorAll('.js-soumettre').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    App.confirmer('Soumettre le dossier ' + btn.dataset.numero + ' ?',
                        'Une fois soumis, le dossier ne sera plus modifiable jusqu\'à la décision de la province.',
                        'Oui, soumettre', false).then(function (ok) {
                        if (!ok) { return; }
                        App.ajax('api/adhesions/soumettre.php', {
                            method: 'POST', data: { adhesion_id: parseInt(btn.dataset.id, 10) }
                        }).then(function (rep) {
                            App.toast(rep.success ? 'success' : 'error', rep.message);
                            if (rep.success) { chargerListe(); }
                        });
                    });
                });
            });
            document.querySelectorAll('.js-voir').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    window.location.href = App.baseUrl + '/membres?q='
                        + encodeURIComponent(btn.dataset.nom || '');
                });
            });
        }).catch(function () { /* géré par App.ajax */ });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var relancer = function () { etat.page = 1; chargerListe(); };
        document.getElementById('filtreRecherche').addEventListener('input', App.debounce(relancer));
        document.getElementById('filtreStatut').addEventListener('change', relancer);
        document.getElementById('btnReinitialiser').addEventListener('click', function () {
            document.getElementById('filtreRecherche').value = '';
            document.getElementById('filtreStatut').value = '';
            relancer();
        });
        chargerListe();
    });
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
