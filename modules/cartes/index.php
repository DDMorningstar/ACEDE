<?php
/**
 * ACEDE — Module Cartes de membre
 * Liste des membres validés + téléchargement ZIP recto/verso (sans génération manuelle).
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('cartes.generer');

$titrePage = 'Cartes de membre';
$pageActive = 'cartes';

require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="titre-page">Cartes de membre</h1>
        <p class="sous-titre-page mb-0">
            Membres validés nationalement — téléchargement direct du ZIP (recto + verso)
        </p>
    </div>
</div>

<div class="carte p-3 mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-6">
            <input type="search" class="form-control form-control-sm" id="filtreRecherche"
                   placeholder="Nom, numéro national, numéro de carte...">
        </div>
    </div>
</div>

<div class="carte p-3" id="blocListe">
    <div class="contenu-skeleton skeleton-table">
        <?php for ($i = 0; $i < 8; $i++): ?>
            <div class="skeleton-ligne">
                <span class="skeleton" style="flex: 0 0 40px;"></span>
                <span class="skeleton"></span>
                <span class="skeleton" style="flex: 0 0 120px;"></span>
                <span class="skeleton" style="flex: 0 0 140px;"></span>
            </div>
        <?php endfor; ?>
    </div>

    <div class="contenu-reel d-none">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-2">
                <thead>
                    <tr>
                        <th>N° membre</th>
                        <th>Membre</th>
                        <th>Province</th>
                        <th>Carte</th>
                        <th class="text-end">Téléchargement</th>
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
<script src="<?= e(asset_url('assets/js/fiche-membre.js')) ?>"></script>
<script src="<?= e(asset_url('assets/js/affectations.js')) ?>"></script>
<script>
(function () {
    'use strict';

    var etat = { page: 1 };
    var peutImprimer = <?= Auth::peut('cartes.imprimer') ? 'true' : 'false' ?>;

    function chargerListe() {
        App.montrerSkeleton('#blocListe');
        var qs = new URLSearchParams({ page: etat.page });
        var q = document.getElementById('filtreRecherche').value.trim();
        if (q) { qs.append('q', q); }

        App.ajax('api/cartes/liste.php?' + qs.toString()).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            var corps = document.getElementById('corpsListe');
            if (!rep.data.length) {
                corps.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">'
                    + 'Aucun membre validé pour le moment. '
                    + '<a href="' + App.baseUrl + '/validation">Ouvrir la validation</a>'
                    + '</td></tr>';
            } else {
                corps.innerHTML = rep.data.map(function (m) {
                    var photo = m.photo
                        ? '<img src="' + App.esc(App.baseUrl + '/api/membres/photo?id=' + encodeURIComponent(m.membre_id)) + '" alt=""'
                            + ' class="rounded border me-2" style="width:32px;height:38px;object-fit:cover;">'
                        : '<span class="d-inline-flex align-items-center justify-content-center rounded border text-muted me-2"'
                            + ' style="width:32px;height:38px;"><i class="bi bi-person"></i></span>';
                    var zipUrl = App.baseUrl + '/api/cartes/telecharger.php?id=' + (m.carte_id || 0)
                        + '&membre_id=' + m.membre_id + '&type=zip';
                    var actions = '<div class="btn-group btn-group-sm">'
                        + '<button type="button" class="btn btn-outline-secondary js-fiche" data-membre="'
                        + m.membre_id + '" title="Fiche"><i class="bi bi-eye"></i></button>';
                    if (peutImprimer && m.carte_id) {
                        actions += '<a class="btn btn-outline-primary" target="_blank" title="Aperçu"'
                            + ' href="' + App.baseUrl + '/cartes/imprimer/' + m.carte_id + '">'
                            + '<i class="bi bi-printer"></i></a>';
                    }
                    actions += '<a class="btn btn-success" href="' + zipUrl + '" title="Télécharger ZIP recto/verso (PNG)">'
                        + '<i class="bi bi-file-zip me-1"></i>PNG</a>'
                        + '<a class="btn btn-danger" href="' + zipUrl + '_pdf" title="Télécharger ZIP recto/verso (PDF)">'
                        + '<i class="bi bi-file-earmark-pdf me-1"></i>PDF</a></div>';

                    return '<tr>'
                        + '<td class="fw-semibold">' + App.esc(m.numero_court || m.numero_national) + '</td>'
                        + '<td><div class="d-flex align-items-center">' + photo
                        + '<span>' + App.esc([m.nom, m.postnom, m.prenom].filter(Boolean).join(' '))
                        + '</span></div></td>'
                        + '<td>' + App.esc(m.province || '—') + '</td>'
                        + '<td class="small">' + App.esc(m.numero_carte || '—')
                        + (m.emission ? '<div class="text-muted">' + App.esc(m.emission) + ' → ' + App.esc(m.expiration || '') + '</div>' : '')
                        + '</td>'
                        + '<td class="text-end">' + actions + '</td>'
                        + '</tr>';
                }).join('');
            }
            App.pagination('#paginationListe', rep.meta, function (p) { etat.page = p; chargerListe(); });
            App.cacherSkeleton('#blocListe');
            document.querySelectorAll('.js-fiche').forEach(function (btn) {
                btn.addEventListener('click', function () { App.ouvrirFicheMembre(btn.dataset.membre); });
            });
        }).catch(function () { /* géré par App.ajax */ });
    }

    document.getElementById('filtreRecherche').addEventListener('input', App.debounce(function () {
        etat.page = 1;
        chargerListe();
    }));
    document.addEventListener('DOMContentLoaded', chargerListe);
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
