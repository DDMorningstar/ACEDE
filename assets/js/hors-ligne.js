/**
 * ACEDE — Saisie hors ligne
 *
 * - Référentiel territorial d'une province gardé sur l'appareil (IndexedDB),
 *   utilisé par les listes déroulantes quand le réseau manque.
 * - Adhésions saisies sans réseau mises en file d'attente sur l'appareil,
 *   puis envoyées automatiquement au retour de la connexion (ou à la demande).
 * - Une file n'est envoyée que par le compte qui l'a saisie.
 */
(function (window, document) {
    'use strict';

    var App = window.App;
    var NOM_BASE = 'acede-hors-ligne';
    var DUREE_VALIDITE = 7 * 24 * 3600 * 1000; // référentiel rafraîchi chaque semaine
    var utilisateurId = parseInt((document.querySelector('meta[name="utilisateur-id"]') || {}).content || '0', 10);
    var baseDisponible = 'indexedDB' in window;
    var promesseBase = null;
    var referentiel = null; // { province_id: paquet }

    function ouvrir() {
        if (!baseDisponible) { return Promise.reject(new Error('IndexedDB indisponible')); }
        if (promesseBase) { return promesseBase; }
        promesseBase = new Promise(function (ok, ko) {
            var req = indexedDB.open(NOM_BASE, 1);
            req.onupgradeneeded = function () {
                var db = req.result;
                if (!db.objectStoreNames.contains('referentiel')) { db.createObjectStore('referentiel', { keyPath: 'province_id' }); }
                if (!db.objectStoreNames.contains('file')) { db.createObjectStore('file', { keyPath: 'id', autoIncrement: true }); }
            };
            req.onsuccess = function () { ok(req.result); };
            req.onerror = function () { ko(req.error); };
        });
        return promesseBase;
    }
    function transaction(magasin, mode, action) {
        return ouvrir().then(function (db) {
            return new Promise(function (ok, ko) {
                var tx = db.transaction(magasin, mode);
                var resultat = action(tx.objectStore(magasin));
                tx.oncomplete = function () { ok(resultat && 'result' in resultat ? resultat.result : resultat); };
                tx.onerror = function () { ko(tx.error); };
                tx.onabort = function () { ko(tx.error); };
            });
        });
    }
    function toutLire(magasin) { return transaction(magasin, 'readonly', function (s) { return s.getAll(); }); }

    function horsLigne(rep) { return !navigator.onLine || (rep && rep.meta && rep.meta.code === 'HORS_LIGNE'); }

    // ------------------------------------------------------------------
    // Référentiel territorial
    // ------------------------------------------------------------------
    function chargerReferentielLocal() {
        if (referentiel) { return Promise.resolve(referentiel); }
        return toutLire('referentiel').then(function (paquets) {
            referentiel = {};
            (paquets || []).forEach(function (p) { referentiel[p.province_id] = p; });
            return referentiel;
        }).catch(function () { referentiel = {}; return referentiel; });
    }

    /** Télécharge (ou rafraîchit) le référentiel d'une province. */
    function preparerProvince(provinceId, forcer) {
        provinceId = parseInt(provinceId, 10);
        if (!provinceId || !navigator.onLine || !baseDisponible) { return Promise.resolve(false); }
        return chargerReferentielLocal().then(function (ref) {
            var existant = ref[provinceId];
            if (!forcer && existant && Date.now() - existant.enregistre_le < DUREE_VALIDITE) { return false; }
            return App.ajax('api/territoire/hors_ligne.php?province_id=' + provinceId, { silencieux: true }).then(function (rep) {
                if (!rep.success) { return false; }
                var paquet = rep.data;
                paquet.enregistre_le = Date.now();
                return transaction('referentiel', 'readwrite', function (s) { s.put(paquet); }).then(function () {
                    ref[provinceId] = paquet;
                    document.dispatchEvent(new CustomEvent('horsligne:referentiel'));
                    return true;
                });
            });
        }).catch(function () { return false; });
    }

    function provincesPreparees() {
        return chargerReferentielLocal().then(function (ref) {
            return Object.keys(ref).map(function (k) {
                return { province_id: ref[k].province_id, province: ref[k].province, enregistre_le: ref[k].enregistre_le };
            });
        });
    }

    /** Options d'un niveau depuis le référentiel local, au format de l'API. */
    function optionsLocales(niveau, parent, parentId) {
        return chargerReferentielLocal().then(function (ref) {
            var id = parseInt(parentId, 10);
            var paquets = Object.keys(ref).map(function (k) { return ref[k]; });
            var depuis = function (cle, filtre) {
                var tout = [];
                paquets.forEach(function (p) { (p[cle] || []).forEach(function (l) { if (filtre(l, p)) { tout.push(l); } }); });
                return tout;
            };
            var lignes = [];
            if (parent === 'province_id' && ['villes', 'communes', 'territoires'].indexOf(niveau) !== -1) {
                lignes = (ref[id] && ref[id][niveau]) || [];
            } else if (niveau === 'communes' && parent === 'ville_id') {
                lignes = depuis('communes', function (l) { return l[2] === id; });
            } else if (niveau === 'quartiers') {
                lignes = depuis('quartiers', function (l) { return l[2] === id; });
            } else if (niveau === 'secteurs' || niveau === 'chefferies') {
                lignes = depuis(niveau, function (l) { return l[2] === id; });
            } else if (niveau === 'groupements') {
                var col = parent === 'chefferie_id' ? 3 : 2;
                lignes = depuis('groupements', function (l) { return l[col] === id; });
            } else if (niveau === 'villages') {
                lignes = depuis('villages', function (l) { return l[2] === id; });
            }
            return { success: true, hors_ligne: true, data: lignes.map(function (l) { return { id: l[0], nom: l[1] }; }) };
        });
    }

    /** Options d'un niveau : serveur si possible, sinon référentiel local. */
    function options(niveau, parent, parentId) {
        var qs = 'niveau=' + encodeURIComponent(niveau) + (parent ? '&parent=' + encodeURIComponent(parent) + '&parent_id=' + encodeURIComponent(parentId) : '');
        if (!navigator.onLine) { return optionsLocales(niveau, parent, parentId); }
        return App.ajax('api/territoire/options.php?' + qs, { silencieux: true }).then(function (rep) {
            return horsLigne(rep) ? optionsLocales(niveau, parent, parentId) : rep;
        }, function () {
            return optionsLocales(niveau, parent, parentId);
        });
    }

    // ------------------------------------------------------------------
    // File d'attente des adhésions
    // ------------------------------------------------------------------
    function mettreEnFile(formData, resume) {
        var champs = [];
        formData.forEach(function (valeur, cle) {
            champs.push([cle, valeur, valeur instanceof File ? valeur.name : null]);
        });
        return transaction('file', 'readwrite', function (s) {
            return s.add({ utilisateur_id: utilisateurId, cree_le: Date.now(), resume: resume || '', champs: champs, erreur: null });
        }).then(function (id) { majIndicateur(); return id; });
    }

    function lister() {
        return toutLire('file').then(function (l) {
            return (l || []).filter(function (r) { return r.utilisateur_id === utilisateurId; });
        }).catch(function () { return []; });
    }

    function supprimer(id) {
        return transaction('file', 'readwrite', function (s) { s.delete(id); }).then(majIndicateur);
    }

    var synchroEnCours = false;
    /** Envoie les adhésions en attente ; renvoie { envoyees, erreurs }. */
    function synchroniser() {
        if (synchroEnCours || !navigator.onLine || !utilisateurId) { return Promise.resolve({ envoyees: 0, erreurs: 0 }); }
        synchroEnCours = true;
        var bilan = { envoyees: 0, erreurs: 0 };
        return lister().then(function (enAttente) {
            var chaine = Promise.resolve();
            enAttente.forEach(function (r) {
                chaine = chaine.then(function () {
                    var fd = new FormData();
                    r.champs.forEach(function (c) {
                        if (c[2] !== null && c[1] instanceof Blob) { fd.append(c[0], c[1], c[2]); } else { fd.append(c[0], c[1]); }
                    });
                    return App.ajax('api/adhesions/enregistrer.php', { method: 'POST', data: fd, silencieux: true }).then(function (rep) {
                        if (rep.success) {
                            bilan.envoyees++;
                            return supprimer(r.id);
                        }
                        if (horsLigne(rep)) { throw new Error('hors ligne'); }
                        bilan.erreurs++;
                        r.erreur = rep.message + (rep.errors ? ' : ' + Object.values(rep.errors).join(' ') : '');
                        return transaction('file', 'readwrite', function (s) { s.put(r); });
                    });
                });
            });
            return chaine;
        }).catch(function () { /* réseau perdu en cours de route : on reprendra */ }).then(function () {
            synchroEnCours = false;
            majIndicateur();
            if (bilan.envoyees || bilan.erreurs) {
                document.dispatchEvent(new CustomEvent('horsligne:synchro', { detail: bilan }));
                if (App.toast) {
                    App.toast(bilan.erreurs ? 'warning' : 'success', bilan.envoyees + ' adhésion(s) hors ligne envoyée(s)'
                        + (bilan.erreurs ? ', ' + bilan.erreurs + ' à corriger' : '') + '.');
                }
            }
            return bilan;
        });
    }

    // ------------------------------------------------------------------
    // Indicateur flottant : réseau + adhésions en attente
    // ------------------------------------------------------------------
    var indicateur = null;
    function majIndicateur() {
        if (!baseDisponible || !utilisateurId) { return Promise.resolve(); }
        return lister().then(function (enAttente) {
            var n = enAttente.length;
            if (!indicateur) {
                indicateur = document.createElement('button');
                indicateur.type = 'button';
                indicateur.className = 'btn btn-sm shadow';
                indicateur.style.cssText = 'position:fixed;left:16px;bottom:16px;z-index:1080;border-radius:20px;display:none';
                indicateur.addEventListener('click', afficherFile);
                document.body.appendChild(indicateur);
            }
            var horsReseau = !navigator.onLine;
            indicateur.style.display = (n || horsReseau) ? 'inline-block' : 'none';
            indicateur.className = 'btn btn-sm shadow ' + (horsReseau ? 'btn-warning' : 'btn-primary');
            indicateur.innerHTML = '<i class="bi ' + (horsReseau ? 'bi-wifi-off' : 'bi-cloud-upload') + ' me-1"></i>'
                + (horsReseau ? 'Hors ligne' : 'En ligne') + (n ? ' · ' + n + ' adhésion(s) en attente' : '');
        });
    }

    function echapper(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

    function afficherFile() {
        lister().then(function (enAttente) {
            var html = enAttente.length ? '<div class="text-start small">' + enAttente.map(function (r) {
                return '<div class="border-bottom py-2 d-flex justify-content-between gap-2"><div><strong>' + echapper(r.resume || 'Adhésion') + '</strong><br>'
                    + '<span class="text-muted">Saisie le ' + new Date(r.cree_le).toLocaleString('fr-FR') + '</span>'
                    + (r.erreur ? '<br><span class="text-danger">' + echapper(r.erreur) + '</span>' : '') + '</div>'
                    + '<button class="btn btn-outline-danger btn-sm align-self-start" data-supprimer="' + r.id + '" title="Supprimer"><i class="bi bi-trash"></i></button></div>';
            }).join('') + '</div>' : '<p class="small">Aucune adhésion en attente sur cet appareil.</p>';
            html += '<p class="small text-muted mt-2 mb-0">Les adhésions sont envoyées automatiquement dès que le réseau revient.</p>';
            window.Swal.fire({
                title: 'Saisie hors ligne', html: html, showCancelButton: true,
                confirmButtonText: navigator.onLine ? 'Envoyer maintenant' : 'Fermer', cancelButtonText: 'Fermer',
                showConfirmButton: enAttente.length > 0 && navigator.onLine,
                didOpen: function (el) {
                    el.querySelectorAll('[data-supprimer]').forEach(function (b) {
                        b.addEventListener('click', function () {
                            if (window.confirm('Supprimer définitivement cette adhésion non envoyée ?')) {
                                supprimer(parseInt(b.getAttribute('data-supprimer'), 10)).then(afficherFile);
                            }
                        });
                    });
                }
            }).then(function (r) { if (r.isConfirmed) { synchroniser(); } });
        });
    }

    window.addEventListener('online', function () { majIndicateur(); synchroniser(); });
    window.addEventListener('offline', majIndicateur);
    document.addEventListener('DOMContentLoaded', function () {
        majIndicateur();
        if (navigator.onLine) { setTimeout(synchroniser, 1500); }
    });

    window.HorsLigne = {
        options: options,
        preparerProvince: preparerProvince,
        provincesPreparees: provincesPreparees,
        mettreEnFile: mettreEnFile,
        lister: lister,
        synchroniser: synchroniser,
        horsLigne: horsLigne,
        disponible: baseDisponible
    };
})(window, document);
