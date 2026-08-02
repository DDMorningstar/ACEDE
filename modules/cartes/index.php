<?php
/**
 * ACEDE — Module Cartes de membre : génération, impression, remise,
 * annulation et remplacement (duplicata)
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
        <p class="sous-titre-page mb-0">Génération, impression et remise des cartes officielles (format CR80)</p>
    </div>
</div>

<ul class="nav nav-pills mb-3" id="ongletsCartes">
    <li class="nav-item"><button class="nav-link active" data-mode="eligibles" type="button">
        <i class="bi bi-person-check me-1"></i>Membres éligibles</button></li>
    <li class="nav-item"><button class="nav-link" data-mode="cartes" type="button">
        <i class="bi bi-credit-card-2-front me-1"></i>Cartes émises</button></li>
</ul>

<div class="carte p-3 mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-5">
            <input type="search" class="form-control form-control-sm" id="filtreRecherche"
                   placeholder="Nom, numéro national, numéro de carte...">
        </div>
        <div class="col-8 col-md-3 d-none" id="blocFiltreStatut">
            <select class="form-select form-select-sm" id="filtreStatut">
                <option value="">Tous les statuts</option>
                <option value="generee">Générée</option>
                <option value="imprimee">Imprimée</option>
                <option value="delivree">Délivrée</option>
                <option value="annulee">Annulée</option>
                <option value="remplacee">Remplacée</option>
            </select>
        </div>
        <div class="col-12 col-md-4 text-md-end" id="blocBoutonGenerer">
            <button type="button" class="btn btn-primary btn-sm" id="btnGenerer" disabled>
                <i class="bi bi-credit-card-2-front me-1"></i>Générer les cartes sélectionnées
            </button>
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
                <thead id="enteteListe"></thead>
                <tbody id="corpsListe"></tbody>
            </table>
        </div>
        <div id="paginationListe"></div>
    </div>
</div>

<?php
ob_start();
?>
<script src="<?= e(BASE_URL) ?>/assets/js/fiche-membre.js"></script>
<script>
(function () {
    'use strict';

    var etat = { page: 1, mode: 'eligibles' };
    var peutImprimer  = <?= Auth::peut('cartes.imprimer') ? 'true' : 'false' ?>;
    var peutDelivrer  = <?= Auth::peut('cartes.delivrer') ? 'true' : 'false' ?>;
    var peutAnnuler   = <?= Auth::peut('cartes.annuler') ? 'true' : 'false' ?>;
    var peutRemplacer = <?= Auth::peut('cartes.remplacer') ? 'true' : 'false' ?>;

    var libellesStatutCarte = {
        generee: ['Générée', '#0d6efd'], imprimee: ['Imprimée', '#6610f2'],
        delivree: ['Délivrée', '#198754'], annulee: ['Annulée', '#ce1126'],
        remplacee: ['Remplacée', '#6c757d'], expiree: ['Expirée', '#fd7e14']
    };

    function chargerListe() {
        App.montrerSkeleton('#blocListe');
        var qs = new URLSearchParams({ mode: etat.mode, page: etat.page });
        var q = document.getElementById('filtreRecherche').value.trim();
        var statut = document.getElementById('filtreStatut').value;
        if (q) { qs.append('q', q); }
        if (etat.mode === 'cartes' && statut) { qs.append('statut', statut); }

        App.ajax('api/cartes/liste.php?' + qs.toString()).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            if (etat.mode === 'eligibles') { afficherEligibles(rep); } else { afficherCartes(rep); }
            App.pagination('#paginationListe', rep.meta, function (p) { etat.page = p; chargerListe(); });
            App.cacherSkeleton('#blocListe');
        }).catch(function () { /* géré par App.ajax */ });
    }

    // ------------------------------------------------------------------
    // Onglet « Membres éligibles »
    // ------------------------------------------------------------------
    function afficherEligibles(rep) {
        document.getElementById('enteteListe').innerHTML = '<tr>'
            + '<th style="width:40px;"><input type="checkbox" class="form-check-input" id="cocherTout"></th>'
            + '<th>N° national</th><th>Membre</th><th>Sexe</th><th>Province</th>'
            + '<th class="text-end">Actions</th></tr>';

        var corps = document.getElementById('corpsListe');
        if (!rep.data.length) {
            corps.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">'
                + 'Aucun membre éligible : tous les membres validés ont déjà une carte active</td></tr>';
        } else {
            corps.innerHTML = rep.data.map(function (m) {
                return '<tr>'
                    + '<td><input type="checkbox" class="form-check-input js-cocher" value="' + m.id + '"></td>'
                    + '<td class="fw-semibold">' + App.esc(m.numero_national) + '</td>'
                    + '<td>' + App.esc([m.nom, m.postnom, m.prenom].filter(Boolean).join(' ')) + '</td>'
                    + '<td>' + (m.sexe === 'M' ? 'H' : 'F') + '</td>'
                    + '<td>' + App.esc(m.province || '—') + '</td>'
                    + '<td class="text-end"><button type="button" class="btn btn-sm btn-outline-secondary js-fiche" '
                    + 'data-membre="' + m.id + '" title="Voir la fiche"><i class="bi bi-eye"></i></button></td>'
                    + '</tr>';
            }).join('');
        }

        var cocherTout = document.getElementById('cocherTout');
        if (cocherTout) {
            cocherTout.addEventListener('change', function () {
                document.querySelectorAll('.js-cocher').forEach(function (c) { c.checked = cocherTout.checked; });
                majBoutonGenerer();
            });
        }
        document.querySelectorAll('.js-cocher').forEach(function (c) {
            c.addEventListener('change', majBoutonGenerer);
        });
        document.querySelectorAll('.js-fiche').forEach(function (btn) {
            btn.addEventListener('click', function () { App.ouvrirFicheMembre(btn.dataset.membre); });
        });
        majBoutonGenerer();
    }

    function selectionnes() {
        return Array.prototype.slice.call(document.querySelectorAll('.js-cocher:checked'))
            .map(function (c) { return parseInt(c.value, 10); });
    }

    function majBoutonGenerer() {
        var nb = selectionnes().length;
        var btn = document.getElementById('btnGenerer');
        btn.disabled = nb === 0;
        btn.innerHTML = '<i class="bi bi-credit-card-2-front me-1"></i>Générer les cartes sélectionnées'
            + (nb ? ' (' + nb + ')' : '');
    }

    // ------------------------------------------------------------------
    // Onglet « Cartes émises »
    // ------------------------------------------------------------------
    function afficherCartes(rep) {
        document.getElementById('enteteListe').innerHTML = '<tr>'
            + '<th>N° carte</th><th>Membre</th><th>Province</th><th>Validité</th><th>Statut</th>'
            + '<th class="text-end">Actions</th></tr>';

        var corps = document.getElementById('corpsListe');
        if (!rep.data.length) {
            corps.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">Aucune carte émise</td></tr>';
        } else {
            corps.innerHTML = rep.data.map(function (c) {
                var statutEffectif = (parseInt(c.est_expiree, 10) === 1
                    && ['generee', 'imprimee', 'delivree'].indexOf(c.statut) !== -1) ? 'expiree' : c.statut;
                var s = libellesStatutCarte[statutEffectif] || [statutEffectif, '#6c757d'];
                var active = ['generee', 'imprimee', 'delivree'].indexOf(c.statut) !== -1;

                var b = '<div class="btn-group btn-group-sm">'
                    + '<button type="button" class="btn btn-outline-secondary js-fiche" data-membre="' + c.membre_id + '" title="Voir la fiche">'
                    + '<i class="bi bi-eye"></i></button>';
                if (peutImprimer && (c.statut === 'generee' || c.statut === 'imprimee')) {
                    b += '<a class="btn btn-outline-primary" target="_blank" title="Aperçu / imprimer" '
                        + 'href="' + App.baseUrl + '/modules/cartes/imprimer.php?id=' + c.id + '">'
                        + '<i class="bi bi-printer"></i></a>';
                }
                if (peutDelivrer && c.statut === 'imprimee') {
                    b += '<button type="button" class="btn btn-outline-success js-delivrer" data-id="' + c.id
                        + '" data-numero="' + App.esc(c.numero_carte) + '" title="Délivrer la carte"><i class="bi bi-hand-thumbs-up"></i></button>';
                }
                if (peutRemplacer && active) {
                    b += '<button type="button" class="btn btn-outline-warning js-remplacer" data-id="' + c.id
                        + '" data-numero="' + App.esc(c.numero_carte) + '" title="Remplacer (duplicata)"><i class="bi bi-arrow-repeat"></i></button>';
                }
                if (peutAnnuler && active) {
                    b += '<button type="button" class="btn btn-outline-danger js-annuler" data-id="' + c.id
                        + '" data-numero="' + App.esc(c.numero_carte) + '" title="Annuler la carte"><i class="bi bi-x-lg"></i></button>';
                }
                b += '</div>';

                return '<tr>'
                    + '<td class="fw-semibold">' + App.esc(c.numero_carte) + '</td>'
                    + '<td>' + App.esc([c.nom, c.postnom, c.prenom].filter(Boolean).join(' '))
                    + '<div class="small text-muted">' + App.esc(c.numero_national || '') + '</div></td>'
                    + '<td>' + App.esc(c.province || '—') + '</td>'
                    + '<td class="text-nowrap small">' + App.esc(c.emission) + ' → ' + App.esc(c.expiration) + '</td>'
                    + '<td>' + App.badge(s[0], s[1])
                    + (c.motif_annulation ? '<div class="small text-muted">' + App.esc(c.motif_annulation) + '</div>' : '') + '</td>'
                    + '<td class="text-end">' + b + '</td>'
                    + '</tr>';
            }).join('');
        }

        document.querySelectorAll('.js-fiche').forEach(function (btn) {
            btn.addEventListener('click', function () { App.ouvrirFicheMembre(btn.dataset.membre); });
        });
        document.querySelectorAll('.js-delivrer').forEach(function (btn) {
            btn.addEventListener('click', function () { delivrer(btn.dataset.id, btn.dataset.numero); });
        });
        document.querySelectorAll('.js-annuler').forEach(function (btn) {
            btn.addEventListener('click', function () { annulerOuRemplacer(btn.dataset.id, btn.dataset.numero, 'annuler'); });
        });
        document.querySelectorAll('.js-remplacer').forEach(function (btn) {
            btn.addEventListener('click', function () { annulerOuRemplacer(btn.dataset.id, btn.dataset.numero, 'remplacer'); });
        });
    }

    function delivrer(id, numero) {
        Swal.fire({
            icon: 'question',
            title: 'Délivrer la carte ' + numero,
            html: '<input type="text" id="champRecuPar" class="swal2-input" placeholder="Nom du réceptionnaire *">'
                + '<input type="text" id="champPiece" class="swal2-input" placeholder="Pièce présentée (facultatif)">',
            showCancelButton: true,
            confirmButtonText: 'Délivrer',
            cancelButtonText: 'Annuler',
            confirmButtonColor: App.couleur('primaire'),
            preConfirm: function () {
                var recu = document.getElementById('champRecuPar').value.trim();
                if (!recu) { Swal.showValidationMessage('Le nom du réceptionnaire est obligatoire.'); return false; }
                return { recu: recu, piece: document.getElementById('champPiece').value.trim() };
            }
        }).then(function (r) {
            if (!r.isConfirmed) { return; }
            App.ajax('api/cartes/action.php', {
                method: 'POST',
                data: { carte_id: parseInt(id, 10), action: 'delivrer',
                        recu_par_nom: r.value.recu, piece_presentee: r.value.piece }
            }).then(function (rep) {
                App.toast(rep.success ? 'success' : 'error', rep.message);
                if (rep.success) { chargerListe(); }
            });
        });
    }

    function annulerOuRemplacer(id, numero, action) {
        Swal.fire({
            icon: 'warning',
            title: (action === 'annuler' ? 'Annuler' : 'Remplacer') + ' la carte ' + numero + ' ?',
            input: 'text',
            inputLabel: 'Motif' + (action === 'annuler' ? ' (obligatoire)' : ' (perte, vol, détérioration...)'),
            showCancelButton: true,
            confirmButtonText: action === 'annuler' ? 'Annuler la carte' : 'Remplacer',
            cancelButtonText: 'Fermer',
            confirmButtonColor: action === 'annuler' ? App.couleur('accent') : App.couleur('primaire'),
            inputValidator: action === 'annuler'
                ? function (v) { if (!v || !v.trim()) { return 'Le motif est obligatoire.'; } }
                : undefined
        }).then(function (r) {
            if (!r.isConfirmed) { return; }
            App.ajax('api/cartes/action.php', {
                method: 'POST',
                data: { carte_id: parseInt(id, 10), action: action, motif: (r.value || '').trim() }
            }).then(function (rep) {
                App.toast(rep.success ? 'success' : 'error', rep.message);
                if (rep.success) { chargerListe(); }
            });
        });
    }

    // ------------------------------------------------------------------
    // Génération par lot
    // ------------------------------------------------------------------
    document.getElementById('btnGenerer').addEventListener('click', function () {
        var ids = selectionnes();
        if (!ids.length) { return; }
        App.confirmer('Générer ' + ids.length + ' carte(s) ?',
            'Un numéro de carte et un QR Code de vérification seront attribués à chaque membre.',
            'Oui, générer', false).then(function (ok) {
            if (!ok) { return; }
            App.ajax('api/cartes/generer.php', { method: 'POST', data: { membre_ids: ids } }).then(function (rep) {
                if (rep.success) {
                    Swal.fire({ icon: 'success', title: rep.message, confirmButtonColor: App.couleur('primaire') });
                    chargerListe();
                } else {
                    App.toast('error', rep.message);
                }
            });
        });
    });

    // ------------------------------------------------------------------
    // Onglets et filtres
    // ------------------------------------------------------------------
    document.querySelectorAll('#ongletsCartes .nav-link').forEach(function (onglet) {
        onglet.addEventListener('click', function () {
            document.querySelectorAll('#ongletsCartes .nav-link').forEach(function (o) { o.classList.remove('active'); });
            onglet.classList.add('active');
            etat.mode = onglet.dataset.mode;
            etat.page = 1;
            document.getElementById('blocFiltreStatut').classList.toggle('d-none', etat.mode !== 'cartes');
            document.getElementById('blocBoutonGenerer').classList.toggle('d-none', etat.mode !== 'eligibles');
            chargerListe();
        });
    });

    document.getElementById('filtreRecherche').addEventListener('input', App.debounce(function () {
        etat.page = 1;
        chargerListe();
    }));
    document.getElementById('filtreStatut').addEventListener('change', function () {
        etat.page = 1;
        chargerListe();
    });

    document.addEventListener('DOMContentLoaded', chargerListe);
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
