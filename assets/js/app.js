/**
 * ACEDE — Utilitaires JavaScript globaux
 * - Loader global (boot, barre haute, voile AJAX, transitions de page)
 * - Wrapper AJAX (fetch) avec jeton CSRF et gestion de session expirée
 * - Gestion du thème clair/sombre (persisté en localStorage)
 * - Sidebar rétractable (desktop) et offcanvas (mobile)
 * - Indicateur en ligne / hors ligne
 * - Skeleton loaders (afficher / masquer)
 * - Enregistrement du service worker (PWA)
 */
(function (window, document) {
    'use strict';

    var App = {};

    // -----------------------------------------------------------------------
    // Configuration lue depuis les balises <meta> du layout
    // -----------------------------------------------------------------------
    App.baseUrl = (document.querySelector('meta[name="base-url"]') || {}).content || '';
    App.csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    // -----------------------------------------------------------------------
    // Loader global
    // -----------------------------------------------------------------------
    var _ajaxActifs = 0;
    var _bootMasque = false;
    var _veilTimer = null;

    function elLoader(id) {
        return document.getElementById(id);
    }

    function majTopLoader(actif) {
        var bar = elLoader('acedeTopLoader');
        if (!bar) { return; }
        bar.classList.toggle('is-on', !!actif);
        bar.setAttribute('aria-hidden', actif ? 'false' : 'true');
    }

    /** Démarre l'indicateur de chargement (barre haute ; voile si bloquant). */
    App.montrerChargement = function (options) {
        options = options || {};
        _ajaxActifs += 1;
        majTopLoader(true);
        document.documentElement.classList.add('acede-loading');

        if (options.voile) {
            var veil = elLoader('acedeAjaxVeil');
            var txt = elLoader('acedeAjaxVeilText');
            if (txt && options.message) { txt.textContent = options.message; }
            if (veil) {
                clearTimeout(_veilTimer);
                _veilTimer = setTimeout(function () {
                    if (_ajaxActifs > 0) { veil.classList.add('is-on'); }
                }, options.delaiVoile != null ? options.delaiVoile : 280);
            }
        }
    };

    /** Arrête l'indicateur de chargement (compte les requêtes concurrentes). */
    App.cacherChargement = function () {
        _ajaxActifs = Math.max(0, _ajaxActifs - 1);
        if (_ajaxActifs > 0) { return; }
        majTopLoader(false);
        document.documentElement.classList.remove('acede-loading');
        clearTimeout(_veilTimer);
        var veil = elLoader('acedeAjaxVeil');
        if (veil) { veil.classList.remove('is-on'); }
    };

    /** Masque le splash de démarrage. */
    App.masquerBoot = function () {
        if (_bootMasque) { return; }
        _bootMasque = true;
        var boot = elLoader('acedeBoot');
        document.documentElement.classList.remove('acede-booting');
        if (!boot) { return; }
        boot.classList.add('is-done');
        boot.setAttribute('aria-busy', 'false');
        setTimeout(function () {
            if (boot.parentNode) { boot.parentNode.removeChild(boot); }
        }, 480);
    };

    /** Transition visuelle avant navigation interne. */
    App.preparerNavigation = function () {
        document.documentElement.classList.add('acede-page-leaving');
        App.montrerChargement({ voile: false });
    };

    /**
     * Couleur d'apparence (paramètres système).
     * @param {'primaire'|'secondaire'|'accent'} nom
     */
    App.couleur = function (nom) {
        var meta = document.querySelector('meta[name="acede-couleur-' + nom + '"]');
        if (meta && meta.content) { return meta.content; }
        var cle = { primaire: 'primaire', secondaire: 'secondaire', accent: 'accent' }[nom] || 'primaire';
        var css = getComputedStyle(document.documentElement).getPropertyValue('--acede-' + cle).trim();
        return css || { primaire: '#0033a0', secondaire: '#ffd100', accent: '#ce1126' }[nom] || '#0033a0';
    };

    /** Convertit #RRGGBB (+ opacité optionnelle) en rgba(...). */
    App.couleurRgba = function (hex, opacite) {
        hex = (hex || '').replace('#', '');
        if (hex.length !== 6) { return 'rgba(0,51,160,' + (opacite == null ? 1 : opacite) + ')'; }
        var r = parseInt(hex.slice(0, 2), 16);
        var g = parseInt(hex.slice(2, 4), 16);
        var b = parseInt(hex.slice(4, 6), 16);
        return 'rgba(' + r + ',' + g + ',' + b + ',' + (opacite == null ? 1 : opacite) + ')';
    };

    // -----------------------------------------------------------------------
    // AJAX : wrapper fetch avec en-tête CSRF et gestion des erreurs communes
    // -----------------------------------------------------------------------

    /**
     * Appel AJAX JSON vers l'API.
     * @param {string} url      URL relative (ex: 'api/dashboard/stats.php')
     * @param {object} options  { method, data }
     * @returns {Promise<object>} La réponse JSON {success, message, data, ...}
     */
    App.ajax = function (url, options) {
        options = options || {};
        var silencieux = !!options.silencieux;
        if (!silencieux) {
            App.montrerChargement({
                voile: !!options.voile,
                message: options.messageChargement || 'Chargement…',
                delaiVoile: options.delaiVoile
            });
        }

        var config = {
            method: options.method || 'GET',
            headers: {
                'X-CSRF-Token': App.csrf,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            credentials: 'same-origin'
        };
        if (options.data instanceof FormData) {
            // Envoi multipart (uploads) : le navigateur fixe lui-même le Content-Type
            config.body = options.data;
        } else if (options.data) {
            config.headers['Content-Type'] = 'application/json; charset=utf-8';
            config.body = JSON.stringify(options.data);
        }

        // URLs professionnelles : api/foo/bar.php → api/foo/bar
        url = String(url || '').replace(/\.php(?=\?|$)/, '');
        var urlComplete = /^https?:\/\//.test(url) ? url : App.baseUrl + '/' + url.replace(/^\//, '');

        return fetch(urlComplete, config).then(function (reponse) {
            return reponse.json().catch(function () {
                // Réponse non-JSON : erreur serveur inattendue
                return { success: false, message: 'Réponse invalide du serveur.' };
            }).then(function (json) {
                // Session expirée : informer puis rediriger vers la connexion
                if (reponse.status === 401) {
                    App.sessionExpiree();
                    return Promise.reject(json);
                }
                return json;
            });
        }).finally(function () {
            if (!silencieux) { App.cacherChargement(); }
        });
    };

    /** Affiche l'alerte de session expirée puis redirige vers la connexion. */
    App.sessionExpiree = function () {
        if (App._alerteSessionAffichee) { return; }
        App._alerteSessionAffichee = true;
        Swal.fire({
            icon: 'warning',
            title: 'Session expirée',
            text: 'Votre session a expiré. Veuillez vous reconnecter.',
            confirmButtonText: 'Se reconnecter',
            confirmButtonColor: App.couleur('primaire'),
            allowOutsideClick: false
        }).then(function () {
            window.location.href = App.baseUrl + '/connexion';
        });
    };

    /** Notification toast (coin supérieur droit). */
    App.toast = function (icone, titre) {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: icone,
            title: titre,
            showConfirmButton: false,
            timer: 3500,
            timerProgressBar: true
        });
    };

    /** Échappement HTML pour toute donnée insérée via innerHTML. */
    App.esc = function (texte) {
        var div = document.createElement('div');
        div.textContent = texte == null ? '' : String(texte);
        return div.innerHTML;
    };

    /** Anti-rebond pour les champs de recherche. */
    App.debounce = function (fn, delai) {
        var minuteur = null;
        return function () {
            var args = arguments, ctx = this;
            clearTimeout(minuteur);
            minuteur = setTimeout(function () { fn.apply(ctx, args); }, delai || 350);
        };
    };

    /**
     * Boîte de confirmation SweetAlert2.
     * @returns {Promise<boolean>} true si l'utilisateur confirme
     */
    App.confirmer = function (titre, texte, boutonConfirme, danger) {
        return Swal.fire({
            icon: danger ? 'warning' : 'question',
            title: titre,
            text: texte || '',
            showCancelButton: true,
            confirmButtonText: boutonConfirme || 'Confirmer',
            cancelButtonText: 'Annuler',
            confirmButtonColor: danger ? App.couleur('accent') : App.couleur('primaire')
        }).then(function (r) { return r.isConfirmed; });
    };

    /** Badge de statut coloré (HTML sûr). */
    App.badge = function (libelle, couleur) {
        return '<span class="badge-statut" style="background:' + App.esc(couleur || '#6c757d') + '">'
            + App.esc(libelle) + '</span>';
    };

    /**
     * Rend une barre de pagination Bootstrap dans le conteneur donné.
     * @param {Element|string} conteneur  Élément ou sélecteur
     * @param {object} meta               {page, pages, total}
     * @param {function} surPage          Callback(nouvellePage)
     */
    App.pagination = function (conteneur, meta, surPage) {
        var el = typeof conteneur === 'string' ? document.querySelector(conteneur) : conteneur;
        if (!el) { return; }
        var pages = Math.max(1, meta.pages || 1), page = meta.page || 1;
        if (pages <= 1) { el.innerHTML = ''; return; }

        var html = '<nav class="d-flex align-items-center justify-content-between flex-wrap gap-2">'
            + '<span class="small text-muted">' + new Intl.NumberFormat('fr-FR').format(meta.total || 0)
            + ' enregistrement(s) — page ' + page + ' / ' + pages + '</span>'
            + '<ul class="pagination pagination-sm mb-0">';
        function item(p, libelle, actif, desactive) {
            return '<li class="page-item' + (actif ? ' active' : '') + (desactive ? ' disabled' : '') + '">'
                + '<a class="page-link" href="#" data-page="' + p + '">' + libelle + '</a></li>';
        }
        html += item(page - 1, '&laquo;', false, page <= 1);
        var debut = Math.max(1, page - 2), fin = Math.min(pages, debut + 4);
        debut = Math.max(1, fin - 4);
        for (var p = debut; p <= fin; p++) { html += item(p, p, p === page, false); }
        html += item(page + 1, '&raquo;', false, page >= pages);
        html += '</ul></nav>';
        el.innerHTML = html;

        el.querySelectorAll('a.page-link').forEach(function (lien) {
            lien.addEventListener('click', function (e) {
                e.preventDefault();
                var p = parseInt(lien.getAttribute('data-page'), 10);
                if (p >= 1 && p <= pages && p !== page) { surPage(p); }
            });
        });
    };

    // -----------------------------------------------------------------------
    // Thème clair / sombre (persisté en localStorage, variables CSS)
    // -----------------------------------------------------------------------
    App.appliquerTheme = function (theme) {
        document.documentElement.setAttribute('data-theme', theme);
        localStorage.setItem('acede_theme', theme);
        var icone = document.getElementById('iconeTheme');
        if (icone) {
            icone.className = theme === 'dark' ? 'bi bi-sun' : 'bi bi-moon-stars';
        }
    };

    App.basculerTheme = function () {
        var actuel = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
        App.appliquerTheme(actuel === 'dark' ? 'light' : 'dark');
    };

    // Appliquer le thème mémorisé dès le chargement (évite le flash)
    App.appliquerTheme(localStorage.getItem('acede_theme') || 'light');

    // -----------------------------------------------------------------------
    // Skeleton loaders
    // -----------------------------------------------------------------------

    /** Affiche les skeletons et masque le contenu réel d'un bloc. */
    App.montrerSkeleton = function (selecteur) {
        document.querySelectorAll(selecteur).forEach(function (bloc) {
            bloc.querySelectorAll('.contenu-reel').forEach(function (el) { el.classList.add('d-none'); });
            bloc.querySelectorAll('.contenu-skeleton').forEach(function (el) { el.classList.remove('d-none'); });
        });
    };

    /** Masque les skeletons et révèle le contenu réel d'un bloc. */
    App.cacherSkeleton = function (selecteur) {
        document.querySelectorAll(selecteur).forEach(function (bloc) {
            bloc.querySelectorAll('.contenu-skeleton').forEach(function (el) { el.classList.add('d-none'); });
            bloc.querySelectorAll('.contenu-reel').forEach(function (el) { el.classList.remove('d-none'); });
        });
    };

    // -----------------------------------------------------------------------
    // Boot loader : masquer après rendu (durée mini pour fluidité)
    // -----------------------------------------------------------------------
    (function initBoot() {
        var debut = Date.now();
        var minMs = 420;
        function tenterMasquer() {
            var reste = Math.max(0, minMs - (Date.now() - debut));
            setTimeout(App.masquerBoot, reste);
        }
        if (document.readyState === 'complete') {
            tenterMasquer();
        } else {
            window.addEventListener('load', tenterMasquer);
            // Sécurité : ne jamais bloquer plus de 4s
            setTimeout(App.masquerBoot, 4000);
        }
        window.addEventListener('pageshow', function (e) {
            if (e.persisted) {
                document.documentElement.classList.remove('acede-page-leaving', 'acede-loading');
                App.masquerBoot();
                _ajaxActifs = 0;
                majTopLoader(false);
            }
        });
    })();

    // -----------------------------------------------------------------------
    // Initialisation après chargement du DOM
    // -----------------------------------------------------------------------
    document.addEventListener('DOMContentLoaded', function () {

        // --- Navigation interne : barre de progression ---
        document.body.addEventListener('click', function (e) {
            var lien = e.target.closest('a[href]');
            if (!lien) { return; }
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
            if (lien.target && lien.target !== '' && lien.target !== '_self') { return; }
            if (lien.hasAttribute('download') || lien.classList.contains('js-phase-future')) { return; }
            var href = lien.getAttribute('href') || '';
            if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0) { return; }

            var abs;
            try { abs = new URL(href, window.location.href); } catch (err) { return; }
            if (abs.origin !== window.location.origin) { return; }
            if (App.baseUrl && abs.href.indexOf(App.baseUrl) !== 0) { return; }
            if (abs.pathname === window.location.pathname && abs.search === window.location.search) { return; }

            App.preparerNavigation();
        }, true);

        // --- Sidebar : réduction (desktop) / offcanvas (mobile) ---
        var btnSidebar = document.getElementById('btnToggleSidebar');
        if (btnSidebar) {
            btnSidebar.addEventListener('click', function () {
                if (window.innerWidth < 992) {
                    document.body.classList.toggle('sidebar-mobile-ouverte');
                } else {
                    document.body.classList.toggle('sidebar-reduite');
                    localStorage.setItem('acede_sidebar_reduite', document.body.classList.contains('sidebar-reduite') ? '1' : '0');
                }
            });
        }
        // Restaurer l'état réduit mémorisé (desktop uniquement)
        if (window.innerWidth >= 992 && localStorage.getItem('acede_sidebar_reduite') === '1') {
            document.body.classList.add('sidebar-reduite');
        }
        // Fermer la sidebar mobile en cliquant sur le voile
        var voile = document.getElementById('sidebarVoile');
        if (voile) {
            voile.addEventListener('click', function () {
                document.body.classList.remove('sidebar-mobile-ouverte');
            });
        }

        // --- Bascule du thème ---
        var btnTheme = document.getElementById('btnToggleTheme');
        if (btnTheme) {
            btnTheme.addEventListener('click', App.basculerTheme);
            // Synchroniser l'icône avec le thème restauré
            App.appliquerTheme(document.documentElement.getAttribute('data-theme') || 'light');
        }

        // --- Indicateur en ligne / hors ligne ---
        var indicateur = document.getElementById('indicateurConnexion');
        function majConnexion() {
            if (!indicateur) { return; }
            var texte = indicateur.querySelector('.texte');
            if (navigator.onLine) {
                indicateur.classList.remove('hors-ligne');
                if (texte) { texte.textContent = 'En ligne'; }
            } else {
                indicateur.classList.add('hors-ligne');
                if (texte) { texte.textContent = 'Hors ligne'; }
                App.toast('warning', 'Connexion Internet perdue');
            }
        }
        window.addEventListener('online', function () {
            majConnexion();
            App.toast('success', 'Connexion Internet rétablie');
        });
        window.addEventListener('offline', majConnexion);
        majConnexion();

        // --- Déconnexion avec confirmation SweetAlert2 ---
        var btnDeconnexion = document.getElementById('btnDeconnexion');
        if (btnDeconnexion) {
            btnDeconnexion.addEventListener('click', function (e) {
                e.preventDefault();
                Swal.fire({
                    icon: 'question',
                    title: 'Déconnexion',
                    text: 'Voulez-vous vraiment vous déconnecter ?',
                    showCancelButton: true,
                    confirmButtonText: 'Oui, me déconnecter',
                    cancelButtonText: 'Annuler',
                    confirmButtonColor: App.couleur('accent')
                }).then(function (resultat) {
                    if (resultat.isConfirmed) {
                        // Ne pas laisser la page du formulaire (avec la session) sur l'appareil
                        if (window.caches) { caches.delete('acede-pages'); }
                        App.ajax('api/auth/logout.php', { method: 'POST' }).then(function (rep) {
                            window.location.href = (rep.data && rep.data.redirect) || (App.baseUrl + '/connexion');
                        }).catch(function () {
                            window.location.href = App.baseUrl + '/connexion';
                        });
                    }
                });
            });
        }

        // --- Notifications (uniquement sur les pages authentifiées) ---
        var badgeNotif = document.getElementById('badgeNotifications');
        var listeNotif = document.getElementById('listeNotifications');
        if (badgeNotif && listeNotif) {
            var chargerNotifications = function () {
                App.ajax('api/notifications/liste.php').then(function (rep) {
                    if (!rep.success) { return; }
                    var nonLues = rep.data.non_lues || 0;
                    badgeNotif.textContent = nonLues > 9 ? '9+' : String(nonLues);
                    badgeNotif.classList.toggle('d-none', nonLues === 0);

                    if (!rep.data.notifications.length) {
                        listeNotif.innerHTML = '<i class="bi bi-bell-slash fs-4 d-block mb-2"></i>'
                            + 'Aucune notification pour le moment';
                        return;
                    }
                    listeNotif.className = 'p-0';
                    listeNotif.style.maxHeight = '320px';
                    listeNotif.style.overflowY = 'auto';
                    var icones = { info: 'bi-info-circle text-primary', succes: 'bi-check-circle text-success',
                                   avertissement: 'bi-exclamation-triangle text-warning', erreur: 'bi-x-circle text-danger' };
                    listeNotif.innerHTML = rep.data.notifications.map(function (n) {
                        var interieur = '<div class="d-flex gap-2 px-3 py-2 border-bottom small'
                            + (n.lue_le ? ' opacity-75' : ' fw-semibold') + '">'
                            + '<i class="bi ' + (icones[n.type] || icones.info) + '"></i>'
                            + '<span class="flex-grow-1 text-start">' + App.esc(n.titre)
                            + (n.message ? '<br><span class="fw-normal text-muted">' + App.esc(n.message) + '</span>' : '')
                            + '<br><span class="fw-normal text-muted">' + App.esc(n.date) + '</span></span></div>';
                        return n.lien
                            ? '<a class="text-decoration-none text-reset d-block" href="' + App.esc(n.lien) + '">' + interieur + '</a>'
                            : interieur;
                    }).join('');
                }).catch(function () { /* silencieux */ });
            };
            chargerNotifications();

            // Marquer comme lues à l'ouverture du menu
            var boutonCloche = badgeNotif.closest('.dropdown');
            if (boutonCloche) {
                boutonCloche.addEventListener('shown.bs.dropdown', function () {
                    if (badgeNotif.classList.contains('d-none')) { return; }
                    App.ajax('api/notifications/lire.php', { method: 'POST', data: {} }).then(function () {
                        badgeNotif.classList.add('d-none');
                    }).catch(function () { /* silencieux */ });
                });
            }
        }

        // --- Recherche globale : Entrée => liste des membres filtrée ---
        var rechercheGlobale = document.getElementById('rechercheGlobale');
        if (rechercheGlobale) {
            rechercheGlobale.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' && rechercheGlobale.value.trim() !== '') {
                    window.location.href = App.baseUrl + '/membres?q='
                        + encodeURIComponent(rechercheGlobale.value.trim());
                }
            });
        }

        // --- Liens des modules à venir (phases suivantes) ---
        document.querySelectorAll('.js-phase-future').forEach(function (lien) {
            lien.addEventListener('click', function (e) {
                e.preventDefault();
                Swal.fire({
                    icon: 'info',
                    title: 'Module en préparation',
                    text: 'Cette fonctionnalité sera disponible dans une prochaine phase du projet.',
                    confirmButtonColor: App.couleur('primaire')
                });
            });
        });
    });

    // -----------------------------------------------------------------------
    // PWA : enregistrement du service worker
    // -----------------------------------------------------------------------
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker
                .register(App.baseUrl + '/pwa/service-worker.js', { scope: App.baseUrl + '/' })
                .catch(function (erreur) {
                    console.warn('Service worker non enregistré :', erreur);
                });
        });
    }

    window.App = App;
})(window, document);
