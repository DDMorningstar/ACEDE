/**
 * ACEDE — Service Worker (PWA)
 *
 * Stratégies :
 *  - Précache du "shell" (CSS, JS, icônes, page hors ligne)
 *  - API (/api/)        : network-first (réseau, sinon réponse hors ligne JSON)
 *  - Navigations (HTML) : network-first, repli sur la page hors ligne
 *  - Assets statiques   : cache-first avec mise à jour en arrière-plan
 *  - Bibliothèques CDN  : cache-first (Bootstrap, SweetAlert…) pour le hors ligne
 *  - Formulaire d'adhésion : dernière version gardée pour la saisie hors ligne
 */
'use strict';

var VERSION = 'acede-v3';
var CACHE_PAGES = 'acede-pages';
var CDN = ['cdn.jsdelivr.net', 'cdn.datatables.net'];
// Dossier d'installation déduit de l'adresse du service worker : '' à la racine
// (acede.cloud), '/ACEDE' en local WAMP. Rien à modifier selon l'hébergement.
var BASE = self.location.pathname.replace(/\/pwa\/service-worker\.js$/, '');

var PRECACHE = [
    BASE + '/pwa/offline.html',
    BASE + '/assets/css/app.css',
    BASE + '/assets/js/app.js',
    BASE + '/assets/img/icons/icon-96.png',
    BASE + '/assets/img/icons/icon-192.png',
    BASE + '/assets/img/icons/icon-512.png'
];

// Installation : précacher le shell de l'application
self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(VERSION).then(function (cache) {
            return cache.addAll(PRECACHE);
        }).then(function () {
            return self.skipWaiting();
        })
    );
});

// Activation : purger les anciens caches
self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (cles) {
            return Promise.all(cles.filter(function (cle) {
                return cle !== VERSION && cle !== CACHE_PAGES;
            }).map(function (cle) {
                return caches.delete(cle);
            }));
        }).then(function () {
            return self.clients.claim();
        })
    );
});

self.addEventListener('fetch', function (event) {
    var requete = event.request;
    var url = new URL(requete.url);

    if (requete.method !== 'GET') {
        return;
    }

    // 0. Bibliothèques CDN : cache-first (indispensables au formulaire hors ligne)
    if (url.origin !== self.location.origin) {
        if (CDN.indexOf(url.hostname) === -1) { return; }
        event.respondWith(
            caches.match(requete).then(function (enCache) {
                return enCache || fetch(requete).then(function (reponse) {
                    if (reponse && (reponse.status === 200 || reponse.type === 'opaque')) {
                        var copie = reponse.clone();
                        caches.open(VERSION).then(function (cache) { cache.put(requete, copie); });
                    }
                    return reponse;
                });
            })
        );
        return;
    }

    // 1. API : network-first, réponse JSON claire si hors ligne
    if (url.pathname.indexOf(BASE + '/api/') === 0) {
        event.respondWith(
            fetch(requete).catch(function () {
                return new Response(JSON.stringify({
                    success: false,
                    message: 'Vous êtes hors connexion. Cette action nécessite Internet.',
                    data: null,
                    errors: null,
                    meta: { code: 'HORS_LIGNE' }
                }), {
                    status: 503,
                    headers: { 'Content-Type': 'application/json; charset=utf-8' }
                });
            })
        );
        return;
    }

    // 2. Navigations (pages HTML) : network-first, repli page hors ligne.
    //    Le formulaire d'adhésion (nouveau dossier) est gardé pour le terrain.
    if (requete.mode === 'navigate') {
        var estFormulaire = url.pathname === BASE + '/adhesions/formulaire' && !url.searchParams.get('membre_id');
        event.respondWith(
            fetch(requete).then(function (reponse) {
                if (estFormulaire && reponse.status === 200 && !reponse.redirected) {
                    var copie = reponse.clone();
                    caches.open(CACHE_PAGES).then(function (cache) { cache.put(BASE + '/adhesions/formulaire', copie); });
                }
                return reponse;
            }).catch(function () {
                var repli = estFormulaire ? caches.match(BASE + '/adhesions/formulaire') : Promise.resolve(null);
                return repli.then(function (page) {
                    return page || caches.match(BASE + '/pwa/offline.html');
                });
            })
        );
        return;
    }

    // 3. Assets statiques : cache-first + mise à jour en arrière-plan
    event.respondWith(
        caches.match(requete).then(function (enCache) {
            var depuisReseau = fetch(requete).then(function (reponse) {
                if (reponse && reponse.status === 200) {
                    var copie = reponse.clone();
                    caches.open(VERSION).then(function (cache) {
                        cache.put(requete, copie);
                    });
                }
                return reponse;
            }).catch(function () {
                return enCache; // réseau indisponible : rester sur le cache
            });
            return enCache || depuisReseau;
        })
    );
});
