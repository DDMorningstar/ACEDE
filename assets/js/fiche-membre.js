/**
 * ACEDE — Fiche membre partagée (modal)
 * Fournit App.ouvrirFicheMembre(id) : charge api/membres/detail.php et
 * affiche la fiche (champs actifs du formulaire d'adhésion) dans un modal.
 * Utilisé par les modules Membres, Validation et Cartes.
 */
(function (window, document) {
    'use strict';

    var App = window.App;

    var LIBELLES_STATUT = {
        en_cours: ['En cours', '#6c757d'], actif: ['Actif', '#198754'],
        suspendu: ['Suspendu', '#fd7e14'], radie: ['Radié', '#842029'],
        decede: ['Décédé', '#343a40'], archive: ['Archivé', '#495057']
    };
    App.libellesStatutMembre = LIBELLES_STATUT;

    var LIBELLES_ETAT_CIVIL = {
        celibataire: 'Célibataire', marie: 'Marié(e)',
        veuf: 'Veuf(ve)', divorce: 'Divorcé(e)'
    };

    var LIBELLES_NIVEAU = {
        certificat_etudes_primaires: 'Certificat d\'études primaire',
        d4: 'D4',
        diplome_etat: 'Diplôme d\'État',
        graduat: 'Graduat', licence: 'Licence', master: 'Master',
        doctorat: 'Doctorat', autre: 'Autre',
        primaire: 'Primaire', secondaire: 'Secondaire'
    };

    function assurerModal() {
        var existant = document.getElementById('modalFicheMembre');
        if (existant) { return existant; }
        var div = document.createElement('div');
        div.innerHTML =
            '<div class="modal fade" id="modalFicheMembre" tabindex="-1" aria-hidden="true">'
            + '<div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">'
            + '<div class="modal-header"><h5 class="modal-title"><i class="bi bi-person-vcard me-2"></i>Fiche du membre</h5>'
            + '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>'
            + '<div class="modal-body" id="contenuFicheMembre"></div>'
            + '<div class="modal-footer flex-wrap gap-2">'
            + '<a class="btn btn-primary" id="btnImprimerFicheMembre" target="_blank" rel="noopener">'
            + '<i class="bi bi-printer me-1"></i>Imprimer la fiche officielle</a>'
            + '<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Fermer</button>'
            + '</div>'
            + '</div></div></div>';
        document.body.appendChild(div.firstChild);
        return document.getElementById('modalFicheMembre');
    }

    function ligne(libelle, valeur) {
        return '<div class="col-6 col-md-4 mb-2"><div class="small text-muted">' + App.esc(libelle) + '</div>'
            + '<div class="fw-semibold">' + (valeur ? App.esc(valeur) : '—') + '</div></div>';
    }

    function formaterDate(valeur) {
        if (!valeur) { return ''; }
        var m = String(valeur).match(/^(\d{4})-(\d{2})-(\d{2})/);
        return m ? (m[3] + '/' + m[2] + '/' + m[1]) : valeur;
    }

    function rendre(d) {
        var m = d.membre;
        var s = LIBELLES_STATUT[m.statut] || [m.statut, '#6c757d'];

        var photoHtml = m.photo
            ? '<img src="' + App.esc(App.baseUrl + '/api/membres/photo?id=' + encodeURIComponent(m.id)) + '" alt="Photo"'
                + ' class="rounded border" style="width:88px;height:104px;object-fit:cover;">'
            : '<div class="rounded border d-flex align-items-center justify-content-center text-muted"'
                + ' style="width:88px;height:104px;background:var(--surface-fond,#f4f6fb);">'
                + '<i class="bi bi-person" style="font-size:2rem;"></i></div>';

        if (m.photo && d.peut_modifier) {
            photoHtml = '<div class="text-center">' + photoHtml
                + '<button type="button" class="btn btn-link btn-sm text-danger p-0 mt-1 d-block mx-auto js-supprimer-photo"'
                + ' data-membre="' + (+m.id) + '"><i class="bi bi-trash me-1"></i>Supprimer la photo</button></div>';
        }

        var html = '<div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">'
            + '<div class="d-flex gap-3 align-items-start">' + photoHtml
            + '<div><div class="h5 mb-0">' + App.esc([m.nom, m.postnom, m.prenom].filter(Boolean).join(' ')) + '</div>'
            + '<div class="text-muted small">' + App.esc(m.numero_national || m.numero_provincial || 'Sans numéro') + '</div></div></div>'
            + App.badge(s[0], s[1]) + '</div>';

        html += '<h6 class="border-bottom pb-1 mt-3">Identité</h6><div class="row">'
            + ligne('Sexe', m.sexe === 'M' ? 'Masculin' : 'Féminin')
            + ligne('Date de naissance', formaterDate(m.date_naissance))
            + ligne('Lieu de naissance', m.lieu_naissance)
            + ligne('État civil', LIBELLES_ETAT_CIVIL[m.etat_civil] || m.etat_civil)
            + ligne('Nationalité', m.nationalite)
            + ligne('Province', m.province_nom)
            + (d.peut_modifier && d.categories
                ? '<div class="col-12 col-md-8 mb-2"><div class="small text-muted">Catégorie</div>'
                  + '<div class="d-flex gap-2 align-items-center"><select class="form-select form-select-sm w-auto js-categorie-fiche" data-membre="' + (+m.id) + '">'
                  + Object.keys(d.categories).map(function (c) {
                      return '<option value="' + App.esc(c) + '"' + (c === (m.categorie || 'effectif') ? ' selected' : '') + '>' + App.esc(d.categories[c]) + '</option>';
                  }).join('')
                  + '</select><span class="small text-success d-none js-categorie-ok"><i class="bi bi-check-circle"></i> Enregistrée</span></div></div>'
                : ligne('Catégorie', m.categorie_libelle))
            + '</div>';

        if (d.adresses && d.adresses.length) {
            html += '<h6 class="border-bottom pb-1 mt-3">Adresse</h6>';
            d.adresses.forEach(function (a) {
                var parties = [a.avenue_texte ? ('Av. ' + a.avenue_texte + (a.numero ? ' n°' + a.numero : '')) : null,
                               a.quartier_nom ? 'Q. ' + a.quartier_nom : null,
                               a.commune_nom ? 'C. ' + a.commune_nom : null,
                               a.ville_nom,
                               a.village_nom ? 'Vil. ' + a.village_nom : null,
                               a.groupement_nom ? 'Grpt ' + a.groupement_nom : null,
                               a.secteur_nom ? 'Sect. ' + a.secteur_nom : null,
                               a.chefferie_nom ? 'Chef. ' + a.chefferie_nom : null,
                               a.territoire_nom ? 'Terr. ' + a.territoire_nom : null,
                               a.province_nom].filter(Boolean);
                html += '<div class="mb-1">' + App.esc(parties.join(', ') || '—')
                    + (a.reference ? ' <span class="text-muted small">(' + App.esc(a.reference) + ')</span>' : '') + '</div>';
            });
        }

        if (d.origine) {
            var o = d.origine;
            var origine = [o.village_nom ? 'Vil. ' + o.village_nom : null,
                           o.groupement_nom ? 'Grpt ' + o.groupement_nom : null,
                           o.secteur_nom ? 'Sect. ' + o.secteur_nom : null,
                           o.chefferie_nom ? 'Chef. ' + o.chefferie_nom : null,
                           o.territoire_nom ? 'Terr. ' + o.territoire_nom : null,
                           o.province_nom].filter(Boolean);
            html += '<h6 class="border-bottom pb-1 mt-3">Origine</h6>'
                + '<div class="mb-1">' + App.esc(origine.join(', ') || '—') + '</div>';
        }

        if (d.contacts && d.contacts.length) {
            html += '<h6 class="border-bottom pb-1 mt-3">Contacts</h6><div class="row">';
            d.contacts.forEach(function (c) {
                html += ligne(c.type.charAt(0).toUpperCase() + c.type.slice(1), c.valeur);
            });
            html += '</div>';
        }

        if (d.profession || d.etudes) {
            html += '<h6 class="border-bottom pb-1 mt-3">Profession et études</h6><div class="row">';
            if (d.profession) {
                html += ligne('Profession', d.profession.profession)
                    + ligne('Secteur d\'activité', d.profession.secteur_activite);
            }
            if (d.etudes) {
                html += ligne('Niveau d\'études', LIBELLES_NIVEAU[d.etudes.niveau] || d.etudes.niveau)
                    + ligne('Filière', d.etudes.filiere);
            }
            html += '</div>';
        }

        if (d.adhesion) {
            html += '<h6 class="border-bottom pb-1 mt-3">Dossier d\'adhésion</h6><div class="row">'
                + ligne('N° dossier', d.adhesion.numero_dossier)
                + '<div class="col-6 col-md-4 mb-2"><div class="small text-muted">Statut du dossier</div>'
                + App.badge(d.adhesion.statut_libelle, d.adhesion.statut_couleur) + '</div>'
                + ligne('Créé le', d.adhesion.cree_le) + '</div>';
            if (d.adhesion.motif_rejet) {
                html += '<div class="alert alert-danger py-2 small">Motif de rejet : ' + App.esc(d.adhesion.motif_rejet) + '</div>';
            }
            if (d.historique && d.historique.length) {
                html += '<div class="small mt-2"><strong>Historique :</strong><ul class="mb-0">';
                d.historique.forEach(function (h) {
                    html += '<li>' + App.esc(h.date) + ' — ' + App.esc(h.nouveau)
                        + (h.par ? ' <span class="text-muted">(par ' + App.esc(h.par) + ')</span>' : '')
                        + (h.commentaire ? ' : <em>' + App.esc(h.commentaire) + '</em>' : '') + '</li>';
                });
                html += '</ul></div>';
            }
        }

        // Fonctions dans le parti (chargées à part par affectations.js)
        html += '<div class="mt-3" id="ficheAffectations"></div>';

        if (d.carte) {
            html += '<h6 class="border-bottom pb-1 mt-3">Carte de membre</h6><div class="row">'
                + ligne('N° carte', d.carte.numero_carte)
                + ligne('Statut', d.carte.statut)
                + ligne('Validité', d.carte.emission + ' → ' + d.carte.expiration) + '</div>';
        }

        return html;
    }

    /**
     * Ouvre la fiche d'un membre dans un modal.
     * @param {number|string} id Identifiant du membre
     */
    App.ouvrirFicheMembre = function (id) {
        var modalEl = assurerModal();
        var conteneur = document.getElementById('contenuFicheMembre');
        var btnPrint = document.getElementById('btnImprimerFicheMembre');
        conteneur.innerHTML = '<div class="text-center py-5">'
            + '<div class="acede-ajax-veil__spinner mx-auto mb-3"></div>'
            + '<div class="small text-muted">Chargement de la fiche…</div></div>';
        if (btnPrint) {
            btnPrint.classList.add('disabled');
            btnPrint.setAttribute('aria-disabled', 'true');
            btnPrint.href = '#';
        }
        bootstrap.Modal.getOrCreateInstance(modalEl).show();

        App.ajax('api/membres/detail.php?id=' + id, { messageChargement: 'Ouverture de la fiche…' }).then(function (rep) {
            conteneur.innerHTML = rep.success
                ? rendre(rep.data)
                : '<div class="alert alert-danger">' + App.esc(rep.message) + '</div>';
            // Changement direct de la catégorie depuis la fiche
            var selCategorie = rep.success ? conteneur.querySelector('.js-categorie-fiche') : null;
            if (selCategorie) {
                selCategorie.addEventListener('change', function () {
                    App.ajax('api/membres/categorie.php', { method: 'POST', data: {
                        membre_ids: [+selCategorie.dataset.membre], categorie: selCategorie.value
                    } }).then(function (r) {
                        App.toast(r.success ? 'success' : 'error', r.message);
                        var ok = conteneur.querySelector('.js-categorie-ok');
                        if (ok) { ok.classList.toggle('d-none', !r.success); }
                        document.dispatchEvent(new CustomEvent('acede:membre-modifie', { detail: { id: +selCategorie.dataset.membre } }));
                    });
                });
            }
            // Suppression de la photo actuelle
            var btnPhoto = rep.success ? conteneur.querySelector('.js-supprimer-photo') : null;
            if (btnPhoto) {
                btnPhoto.addEventListener('click', function () {
                    App.confirmer(
                        'Supprimer la photo ?',
                        'La photo actuelle de ce membre sera effacée. Pensez à régénérer sa carte ensuite.',
                        'Oui, supprimer',
                        true
                    ).then(function (ok) {
                        if (!ok) { return; }
                        App.ajax('api/membres/supprimer_photo.php', { method: 'POST', data: {
                            id: +btnPhoto.dataset.membre
                        } }).then(function (r) {
                            App.toast(r.success ? 'success' : 'error', r.message);
                            if (r.success) {
                                document.dispatchEvent(new CustomEvent('acede:membre-modifie', { detail: { id: +btnPhoto.dataset.membre } }));
                                App.ouvrirFicheMembre(btnPhoto.dataset.membre);
                            }
                        });
                    });
                });
            }
            if (rep.success && App.Affectations) {
                App.Affectations.monter(document.getElementById('ficheAffectations'), id);
            }
            if (btnPrint && rep.success) {
                btnPrint.href = App.baseUrl + '/membres/imprimer/' + encodeURIComponent(id);
                btnPrint.classList.remove('disabled');
                btnPrint.removeAttribute('aria-disabled');
            }
        }).catch(function () {
            conteneur.innerHTML = '<div class="alert alert-danger">Impossible de charger la fiche.</div>';
        });
    };
})(window, document);
