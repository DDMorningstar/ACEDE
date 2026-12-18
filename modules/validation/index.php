<?php
/**
 * ACEDE — Module Validation : traitement des dossiers d'adhésion
 * (vérification, retour pour correction, validation provinciale et nationale, rejet).
 * Dès la soumission, le niveau national voit le dossier (plus de transmission).
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('membres.valider');

$titrePage = 'Validation des dossiers';
$pageActive = 'validation';
$estNational = Auth::estNational();

require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="titre-page">Validation des dossiers</h1>
        <p class="sous-titre-page mb-0">
            <?= $estNational
                ? 'Les dossiers soumis sont visibles immédiatement — validez ou rejetez sans étape de transmission'
                : 'Vérification et validation provinciale des dossiers soumis' ?>
        </p>
    </div>
</div>

<!-- Onglets par étape du workflow -->
<ul class="nav nav-pills mb-3 flex-wrap gap-1" id="ongletsValidation">
    <li class="nav-item"><button class="nav-link active" data-groupe="a_traiter" type="button">À traiter</button></li>
    <li class="nav-item"><button class="nav-link" data-groupe="en_verification" type="button">En vérification</button></li>
    <li class="nav-item"><button class="nav-link" data-groupe="retournes" type="button">Retournés</button></li>
    <li class="nav-item"><button class="nav-link" data-groupe="rejetes" type="button">Rejetés</button></li>
    <li class="nav-item"><button class="nav-link" data-groupe="valides" type="button">Validés</button></li>
    <li class="nav-item"><button class="nav-link" data-groupe="tous" type="button">Tous</button></li>
</ul>

<div class="carte p-3 mb-3">
    <div class="row g-2">
        <div class="col-12 col-md-6">
            <input type="search" class="form-control form-control-sm" id="filtreRecherche"
                   placeholder="Rechercher un dossier ou un membre...">
        </div>
    </div>
</div>

<div class="carte p-3" id="blocListe">
    <div class="contenu-skeleton skeleton-table">
        <?php for ($i = 0; $i < 8; $i++): ?>
            <div class="skeleton-ligne">
                <span class="skeleton" style="flex: 0 0 120px;"></span>
                <span class="skeleton"></span>
                <span class="skeleton" style="flex: 0 0 110px;"></span>
                <span class="skeleton" style="flex: 0 0 150px;"></span>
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
<script src="<?= e(asset_url('assets/js/fiche-membre.js')) ?>"></script>
<script src="<?= e(asset_url('assets/js/affectations.js')) ?>"></script>
<script>
(function () {
    'use strict';

    var estNational = <?= $estNational ? 'true' : 'false' ?>;
    var peutRejeter = <?= Auth::peut('membres.rejeter') ? 'true' : 'false' ?>;
    var etat = { page: 1, groupe: 'a_traiter' };

    // Groupes d'onglets -> statuts (le filtrage par statut se fait requête par requête)
    var groupes = {
        a_traiter: estNational
            ? ['soumis', 'corrige', 'en_verification', 'valide_provincial', 'attente_validation_nationale']
            : ['soumis', 'corrige'],
        en_verification: ['en_verification'],
        retournes: ['retourne_correction'],
        rejetes: ['rejete'],
        valides: estNational ? ['valide_national'] : ['valide_provincial', 'valide_national'],
        tous: []
    };

    function chargerListe() {
        App.montrerSkeleton('#blocListe');
        var statutsGroupe = groupes[etat.groupe] || [];
        var q = document.getElementById('filtreRecherche').value.trim();

        // L'API filtre sur un seul statut : pour les groupes multi-statuts on
        // charge chaque statut séparément puis on fusionne (volumes modestes).
        var requetes;
        if (statutsGroupe.length === 0) {
            requetes = [App.ajax('api/adhesions/liste.php?page=' + etat.page + (q ? '&q=' + encodeURIComponent(q) : ''))];
        } else {
            requetes = statutsGroupe.map(function (code) {
                return App.ajax('api/adhesions/liste.php?par_page=100&statut=' + code + (q ? '&q=' + encodeURIComponent(q) : ''));
            });
        }

        Promise.all(requetes).then(function (reponses) {
            var lignes = [];
            var meta = { page: 1, pages: 1, total: 0 };
            reponses.forEach(function (rep) {
                if (rep.success) {
                    lignes = lignes.concat(rep.data);
                    meta.total += (rep.meta && rep.meta.total) || rep.data.length;
                }
            });
            if (statutsGroupe.length === 0 && reponses[0] && reponses[0].meta) {
                meta = reponses[0].meta;
            }
            afficher(lignes, meta);
        }).catch(function () { /* géré par App.ajax */ });
    }

    function boutonsAction(a) {
        var code = a.statut_code;
        var b = '<div class="btn-group btn-group-sm">'
            + '<button type="button" class="btn btn-outline-secondary js-fiche" data-membre="' + a.membre_id + '" title="Voir la fiche">'
            + '<i class="bi bi-eye"></i></button>';

        function bouton(action, classe, icone, titre) {
            return '<button type="button" class="btn ' + classe + ' js-traiter" data-id="' + a.id
                + '" data-action="' + action + '" data-numero="' + App.esc(a.numero_dossier) + '" title="' + titre + '">'
                + '<i class="bi ' + icone + '"></i></button>';
        }

        if (code === 'soumis' || code === 'corrige') {
            b += bouton('verifier', 'btn-outline-info', 'bi-search', 'Passer en vérification');
            if (!estNational) {
                b += bouton('valider_provincial', 'btn-outline-success', 'bi-check-lg', 'Valider (provincial)');
            }
            b += bouton('retourner', 'btn-outline-warning', 'bi-arrow-counterclockwise', 'Retourner pour correction');
            if (estNational) {
                b += bouton('valider_national', 'btn-success', 'bi-award', 'Valider (national)');
            }
        } else if (code === 'en_verification') {
            if (!estNational) {
                b += bouton('valider_provincial', 'btn-outline-success', 'bi-check-lg', 'Valider (provincial)');
            }
            b += bouton('retourner', 'btn-outline-warning', 'bi-arrow-counterclockwise', 'Retourner pour correction');
            if (estNational) {
                b += bouton('valider_national', 'btn-success', 'bi-award', 'Valider (national)');
            }
        } else if ((code === 'valide_provincial' || code === 'attente_validation_nationale') && estNational) {
            b += bouton('valider_national', 'btn-success', 'bi-award', 'Valider (national)');
        }
        if (peutRejeter && ['soumis', 'corrige', 'en_verification', 'retourne_correction',
                            'valide_provincial', 'attente_validation_nationale'].indexOf(code) !== -1) {
            b += bouton('rejeter', 'btn-outline-danger', 'bi-x-lg', 'Rejeter le dossier');
        }
        return b + '</div>';
    }

    function afficher(lignes, meta) {
        var corps = document.getElementById('corpsListe');
        if (!lignes.length) {
            corps.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">Aucun dossier dans cette catégorie</td></tr>';
        } else {
            corps.innerHTML = lignes.map(function (a) {
                var nomComplet = [a.nom, a.postnom, a.prenom].filter(Boolean).join(' ');
                return '<tr>'
                    + '<td class="fw-semibold">' + App.esc(a.numero_dossier)
                    + (a.source === 'en_ligne' ? ' <span class="badge text-bg-info" title="Demande déposée par le membre sur la page publique : vérifiez l\'identité"><i class="bi bi-globe"></i> En ligne</span>' : '') + '</td>'
                    + '<td>' + App.esc(nomComplet) + '</td>'
                    + '<td>' + App.esc(a.province || '—') + '</td>'
                    + '<td>' + App.badge(a.statut, a.statut_couleur)
                    + (a.motif_rejet ? '<div class="small text-danger">' + App.esc(a.motif_rejet) + '</div>' : '') + '</td>'
                    + '<td class="text-nowrap">' + App.esc(a.cree_le) + '</td>'
                    + '<td class="text-end">' + boutonsAction(a) + '</td>'
                    + '</tr>';
            }).join('');
        }
        App.pagination('#paginationListe', meta, function (p) { etat.page = p; chargerListe(); });
        App.cacherSkeleton('#blocListe');

        document.querySelectorAll('.js-fiche').forEach(function (btn) {
            btn.addEventListener('click', function () { App.ouvrirFicheMembre(btn.dataset.membre); });
        });
        document.querySelectorAll('.js-traiter').forEach(function (btn) {
            btn.addEventListener('click', function () { traiter(btn.dataset.id, btn.dataset.action, btn.dataset.numero); });
        });
    }

    function traiter(id, action, numero) {
        var configs = {
            verifier:           { titre: 'Passer le dossier ' + numero + ' en vérification ?', motif: false, danger: false },
            valider_provincial: { titre: 'Valider le dossier ' + numero + ' au niveau provincial ?', motif: false, danger: false },
            valider_national:   { titre: 'Valider définitivement le dossier ' + numero + ' ?', motif: false, danger: false,
                                  texte: 'Un numéro national sera attribué, le membre deviendra actif et sa carte sera disponible au téléchargement.' },
            retourner:          { titre: 'Retourner le dossier ' + numero + ' pour correction', motif: true, danger: false },
            rejeter:            { titre: 'Rejeter le dossier ' + numero, motif: true, danger: true }
        };
        var cfg = configs[action];

        var promesse;
        if (cfg.motif) {
            promesse = Swal.fire({
                icon: cfg.danger ? 'warning' : 'question',
                title: cfg.titre,
                input: 'textarea',
                inputLabel: 'Motif (obligatoire)',
                inputPlaceholder: 'Précisez la raison...',
                showCancelButton: true,
                confirmButtonText: 'Confirmer',
                cancelButtonText: 'Annuler',
                confirmButtonColor: cfg.danger ? App.couleur('accent') : App.couleur('primaire'),
                inputValidator: function (v) { if (!v || !v.trim()) { return 'Le motif est obligatoire.'; } }
            }).then(function (r) { return r.isConfirmed ? (r.value || '').trim() : null; });
        } else {
            promesse = App.confirmer(cfg.titre, cfg.texte || '', 'Oui, confirmer', cfg.danger)
                .then(function (ok) { return ok ? '' : null; });
        }

        promesse.then(function (motif) {
            if (motif === null) { return; }
            App.ajax('api/validation/traiter.php', {
                method: 'POST',
                data: { adhesion_id: parseInt(id, 10), action: action, motif: motif }
            }).then(function (rep) {
                if (rep.success) {
                    Swal.fire({ icon: 'success', title: rep.message, confirmButtonColor: App.couleur('primaire') });
                    chargerListe();
                } else {
                    App.toast('error', rep.message);
                }
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('#ongletsValidation .nav-link').forEach(function (onglet) {
            onglet.addEventListener('click', function () {
                document.querySelectorAll('#ongletsValidation .nav-link').forEach(function (o) { o.classList.remove('active'); });
                onglet.classList.add('active');
                etat.groupe = onglet.dataset.groupe;
                etat.page = 1;
                chargerListe();
            });
        });
        document.getElementById('filtreRecherche').addEventListener('input', App.debounce(function () {
            etat.page = 1;
            chargerListe();
        }));
        chargerListe();
    });
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
