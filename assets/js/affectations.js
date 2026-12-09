/**
 * ACEDE — Fonctions dans le parti (affectations membre ↔ structure ↔ fonction)
 *
 * App.Affectations.monter(conteneur, membreId, surChangement?)
 *   Affiche les fonctions d'un membre (en cours et historique) et, si
 *   l'utilisateur en a le droit, le formulaire « Affecter » et le bouton
 *   « Terminer ». Utilisé dans la fiche membre et la page Direction nationale.
 */
(function (window, document) {
    'use strict';

    var App = window.App;

    function aujourdhui() {
        var d = new Date();
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }

    function tableau(affectations) {
        if (!affectations.length) {
            return '<p class="text-muted small mb-2"><i class="bi bi-info-circle me-1"></i>Aucune fonction attribuée dans le parti.</p>';
        }
        return '<div class="table-responsive"><table class="table table-sm align-middle mb-2"><thead><tr>'
            + '<th>Fonction</th><th>Structure</th><th>Période</th><th></th></tr></thead><tbody>'
            + affectations.map(function (a) {
                var periode = 'depuis le ' + App.esc(a.debut);
                if (!a.en_cours) { periode = App.esc(a.debut) + ' → ' + App.esc(a.fin); }
                return '<tr class="' + (a.en_cours ? '' : 'text-muted') + '">'
                    + '<td class="fw-semibold">' + App.esc(a.fonction)
                    + (a.en_cours ? '' : ' <span class="badge text-bg-light border">Terminée</span>') + '</td>'
                    + '<td>' + App.esc(a.structure) + '</td><td class="small">' + periode + '</td>'
                    + '<td class="text-end">' + (a.en_cours && a.modifiable
                        ? '<button type="button" class="btn btn-sm btn-outline-danger js-terminer" data-id="' + (+a.id)
                          + '" data-libelle="' + App.esc(a.fonction + ' — ' + a.structure) + '" title="Mettre fin à cette fonction">'
                          + '<i class="bi bi-box-arrow-right"></i></button>'
                        : '') + '</td></tr>';
            }).join('') + '</tbody></table></div>';
    }

    function formulaire(options) {
        var nationales = options.structures.filter(function (s) { return s.nationale; });
        var provinciales = options.structures.filter(function (s) { return !s.nationale; });
        var opt = function (s) {
            return '<option value="' + (+s.id) + '" data-nationale="' + (s.nationale ? 1 : 0) + '">'
                + App.esc(s.nom) + (s.province ? ' (' + App.esc(s.province) + ')' : '') + '</option>';
        };
        return '<form class="border rounded p-2 bg-light d-none js-form-affectation">'
            + '<div class="row g-2 align-items-end">'
            + '<div class="col-12 col-md-5"><label class="form-label small mb-1">Structure</label>'
            + '<select class="form-select form-select-sm" name="structure_id" required><option value="">Choisir…</option>'
            + (nationales.length ? '<optgroup label="Direction nationale">' + nationales.map(opt).join('') + '</optgroup>' : '')
            + (provinciales.length ? '<optgroup label="Structures provinciales et locales">' + provinciales.map(opt).join('') + '</optgroup>' : '')
            + '</select></div>'
            + '<div class="col-12 col-md-4"><label class="form-label small mb-1">Fonction</label>'
            + '<select class="form-select form-select-sm" name="fonction_id" required disabled><option value="">Choisir d\'abord la structure</option></select></div>'
            + '<div class="col-7 col-md-2"><label class="form-label small mb-1">Depuis le</label>'
            + '<input type="date" class="form-control form-control-sm" name="date_debut" max="' + aujourdhui() + '" value="' + aujourdhui() + '" required></div>'
            + '<div class="col-5 col-md-1"><button type="submit" class="btn btn-sm btn-primary w-100" title="Enregistrer"><i class="bi bi-check-lg"></i></button></div>'
            + '</div></form>';
    }

    App.Affectations = {
        monter: function (conteneur, membreId, surChangement) {
            if (!conteneur) { return; }
            conteneur.innerHTML = '<div class="small text-muted py-2">Chargement des fonctions…</div>';

            App.ajax('api/affectations/liste.php?membre_id=' + encodeURIComponent(membreId), { silencieux: true }).then(function (rep) {
                if (!rep.success) {
                    conteneur.innerHTML = '<div class="small text-danger">' + App.esc(rep.message) + '</div>';
                    return;
                }
                var options = rep.data.options;
                var peutGerer = !!(options && options.structures.length);
                conteneur.innerHTML = '<div class="d-flex justify-content-between align-items-center border-bottom pb-1 mb-2">'
                    + '<h6 class="mb-0">Fonctions dans le parti</h6>'
                    + (peutGerer ? '<button type="button" class="btn btn-sm btn-outline-primary js-ouvrir-affectation"><i class="bi bi-plus-lg me-1"></i>Affecter</button>' : '')
                    + '</div>' + tableau(rep.data.affectations) + (peutGerer ? formulaire(options) : '');

                var recharger = function () {
                    App.Affectations.monter(conteneur, membreId, surChangement);
                    if (surChangement) { surChangement(); }
                };

                var form = conteneur.querySelector('.js-form-affectation');
                var btnOuvrir = conteneur.querySelector('.js-ouvrir-affectation');
                if (btnOuvrir) {
                    btnOuvrir.addEventListener('click', function () { form.classList.toggle('d-none'); });
                }
                if (form) {
                    var selStructure = form.elements.structure_id;
                    var selFonction = form.elements.fonction_id;
                    // Fonctions nationales pour une structure nationale, les autres sinon
                    selStructure.addEventListener('change', function () {
                        var choix = selStructure.options[selStructure.selectedIndex];
                        var nationale = choix && choix.dataset.nationale === '1';
                        var liste = options.fonctions.filter(function (f) { return (f.niveau === 'national') === nationale; });
                        selFonction.innerHTML = '<option value="">Choisir…</option>' + liste.map(function (f) {
                            return '<option value="' + (+f.id) + '">' + App.esc(f.nom) + '</option>';
                        }).join('');
                        selFonction.disabled = !selStructure.value;
                    });
                    form.addEventListener('submit', function (e) {
                        e.preventDefault();
                        App.ajax('api/affectations/enregistrer.php', { method: 'POST', data: {
                            membre_id: +membreId, structure_id: +selStructure.value,
                            fonction_id: +selFonction.value, date_debut: form.elements.date_debut.value
                        } }).then(function (r) {
                            var erreurs = r.errors ? Object.values(r.errors).join(' ') : '';
                            App.toast(r.success ? 'success' : 'error', r.success ? r.message : (erreurs || r.message));
                            if (r.success) { recharger(); }
                        });
                    });
                }

                // Fin de fonction : petit formulaire en ligne sous la fonction concernée
                // (pas de SweetAlert à champs : il ne reçoit pas le focus dans un modal Bootstrap)
                conteneur.querySelectorAll('.js-terminer').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var tr = btn.closest('tr');
                        var suivante = tr.nextElementSibling;
                        if (suivante && suivante.classList.contains('js-ligne-fin')) { suivante.remove(); return; }
                        var ligne = document.createElement('tr');
                        ligne.className = 'js-ligne-fin table-warning';
                        ligne.innerHTML = '<td colspan="4"><div class="d-flex flex-wrap gap-2 align-items-end">'
                            + '<div><label class="form-label small mb-1">Fin de fonction le</label>'
                            + '<input type="date" class="form-control form-control-sm" max="' + aujourdhui() + '" value="' + aujourdhui() + '"></div>'
                            + '<div class="flex-grow-1"><label class="form-label small mb-1">Motif (facultatif)</label>'
                            + '<input type="text" class="form-control form-control-sm" maxlength="255" placeholder="Fin de mandat, démission…"></div>'
                            + '<button type="button" class="btn btn-sm btn-danger js-confirmer-fin">Terminer</button>'
                            + '<button type="button" class="btn btn-sm btn-outline-secondary js-annuler-fin">Annuler</button>'
                            + '</div></td>';
                        tr.after(ligne);
                        var champs = ligne.querySelectorAll('input');
                        ligne.querySelector('.js-annuler-fin').addEventListener('click', function () { ligne.remove(); });
                        ligne.querySelector('.js-confirmer-fin').addEventListener('click', function () {
                            App.ajax('api/affectations/terminer.php', { method: 'POST', data: {
                                id: +btn.dataset.id, date_fin: champs[0].value, motif: champs[1].value
                            } }).then(function (r) {
                                App.toast(r.success ? 'success' : 'error', r.message);
                                if (r.success) { recharger(); }
                            });
                        });
                    });
                });
            });
        }
    };
})(window, document);
