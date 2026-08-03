<?php
/**
 * ACEDE — Calibrage interactif de la carte (glisser + redimensionner)
 * Ouvrir : /design/calibrage.php
 *
 * Déplacez / redimensionnez photo, barcode et QR ; textes = début (baseline).
 * Puis « Générer / Copier » le bloc PHP pour helpers/carte_membre.php.
 */
require_once dirname(__DIR__) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once HELPERS_PATH . '/carte_membre.php';

if (!Auth::peut('cartes.imprimer') && !Auth::peut('parametres.modifier')) {
    http_response_code(403);
    exit('Accès réservé.');
}

$recto = is_file(ROOT_PATH . '/assets/img/cartes/recto.png')
    ? BASE_URL . '/assets/img/cartes/recto.png'
    : BASE_URL . '/design/1.png';
$verso = is_file(ROOT_PATH . '/assets/img/cartes/verso.png')
    ? BASE_URL . '/assets/img/cartes/verso.png'
    : BASE_URL . '/design/2.png';

$photoW = CARTE_PHOTO_LARGEUR;
$photoH = CARTE_PHOTO_HAUTEUR;
$photoR = CARTE_PHOTO_RAYON;

$defauts = [
    'recto' => [
        'photo' => ['x' => 103, 'y' => 283, 'w' => $photoW, 'h' => $photoH, 'r' => $photoR],
        'nom' => ['x' => 626, 'y' => 574, 'texte' => 'NOM PRENOM EXEMPLE'],
        'numero' => ['x' => 945, 'y' => 651, 'texte' => 'ACEDE-00001'],
        'fonction' => ['x' => 947, 'y' => 700, 'texte' => 'MEMBRE'],
        'province' => ['x' => 950, 'y' => 752, 'texte' => 'TSHOPO'],
        'adhesion' => ['x' => 946, 'y' => 807, 'texte' => '02/08/2026'],
        'barcode' => ['x' => 377, 'y' => 859, 'w' => 820, 'h' => 95],
    ],
    'verso' => [
        'qr' => ['x' => 646, 'y' => 180, 'w' => 277, 'h' => 270],
        'numero_verso' => ['x' => 623, 'y' => 958, 'texte' => 'N° ACEDE-00001'],
    ],
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Calibrage temps réel — ACEDE</title>
    <style>
        :root { --bleu: #0033a0; --or: #d4af37; --rouge: #ce1126; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; background: #dce3ef; color: #16233d; }
        header {
            background: #fff; border-bottom: 1px solid #c9d3e3; padding: 12px 18px;
            display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between;
        }
        header h1 { margin: 0; font-size: 1.05rem; }
        header p { margin: 0; color: #5b6b82; font-size: .85rem; }
        .toolbar { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .toolbar button, .toolbar a {
            border: 0; border-radius: 8px; padding: 8px 14px; font-weight: 700; cursor: pointer;
            background: var(--bleu); color: #fff; text-decoration: none; font-size: .88rem;
        }
        .toolbar button.sec, .toolbar a.sec { background: #6c757d; }
        .toolbar button.active { outline: 2px solid var(--or); outline-offset: 2px; }
        .layout { display: grid; grid-template-columns: 1fr 340px; gap: 14px; padding: 14px; max-width: 1700px; margin: 0 auto; }
        @media (max-width: 1100px) { .layout { grid-template-columns: 1fr; } }
        .zone-carte {
            background: #fff; border-radius: 12px; padding: 12px;
            box-shadow: 0 6px 20px rgba(0,0,0,.08); overflow: auto;
        }
        .scene {
            position: relative; width: min(100%, 1573px); margin: 0 auto;
            aspect-ratio: 1573 / 1000; background: #eee center/contain no-repeat;
            border-radius: 8px; box-shadow: inset 0 0 0 1px #c9d3e3; touch-action: none;
        }
        .objet {
            position: absolute; cursor: grab; user-select: none;
            border: 1px dashed rgba(206,17,38,.75);
            background: rgba(255,255,255,.15);
            color: #0b2a66; font-weight: 800; white-space: nowrap;
            display: flex; align-items: flex-end; padding: 0 2px;
            min-width: 8px; min-height: 8px;
            box-shadow: 0 0 0 1px rgba(255,255,255,.4);
        }
        .objet:active { cursor: grabbing; }
        .objet.actif { border-color: var(--bleu); border-style: solid; z-index: 5; background: rgba(0,51,160,.08); }
        .objet .tag {
            position: absolute; top: -18px; left: 0; font-size: 10px; font-weight: 700;
            background: var(--rouge); color: #fff; padding: 1px 5px; border-radius: 3px; pointer-events: none;
            z-index: 2;
        }
        .objet.actif .tag { background: var(--bleu); }
        .objet.photo {
            background: rgba(0,51,160,.18); align-items: center; justify-content: center;
            color: #5b6b82; font-size: 13px; overflow: hidden;
        }
        .objet.photo .lbl { pointer-events: none; opacity: .85; }
        .objet.barcode { background: repeating-linear-gradient(90deg,#111 0 2px,#fff 2px 4px); opacity: .85; }
        .objet.qr {
            background:
                linear-gradient(#fff,#fff) center/70% 70% no-repeat,
                repeating-conic-gradient(#0033a0 0% 25%, #fff 0% 50%) 0 0 / 12px 12px;
            opacity: .9;
        }
        .objet.texte { border-bottom: 2px solid var(--rouge); font-family: Arial, Helvetica, sans-serif; }
        .objet .poignee {
            position: absolute; right: -7px; bottom: -7px; width: 14px; height: 14px;
            background: var(--or); border: 2px solid #fff; border-radius: 3px;
            cursor: nwse-resize; z-index: 6; box-shadow: 0 1px 4px rgba(0,0,0,.35);
        }
        .panneau { background: #fff; border-radius: 12px; padding: 14px; box-shadow: 0 6px 20px rgba(0,0,0,.08); }
        .panneau h2 { margin: 0 0 8px; font-size: .95rem; }
        .hint { font-size: .8rem; color: #5b6b82; line-height: 1.4; margin-bottom: 12px; }
        .ligne {
            display: grid; grid-template-columns: 1fr 58px 58px 58px 58px; gap: 5px;
            margin-bottom: 8px; align-items: center;
        }
        .ligne.simple { grid-template-columns: 1fr 64px 64px; }
        .ligne label { font-size: .72rem; color: #5b6b82; font-weight: 600; grid-column: 1 / -1; margin-top: 4px; }
        .ligne input { width: 100%; padding: 6px; border: 1px solid #c9d3e3; border-radius: 6px; font-size: .82rem; }
        .ligne.actif label { color: var(--bleu); }
        .opts { display: flex; gap: 10px; align-items: center; margin: 8px 0 12px; font-size: .82rem; }
        .opts label { display: flex; gap: 6px; align-items: center; cursor: pointer; }
        pre {
            margin-top: 12px; background: #0f172a; color: #e2e8f0; padding: 10px;
            border-radius: 8px; font-size: 11px; overflow: auto; max-height: 280px;
        }
        .decalage {
            display: flex; gap: 8px; align-items: center; margin: 10px 0; font-size: .82rem;
        }
        .decalage input { width: 70px; padding: 6px; border: 1px solid #c9d3e3; border-radius: 6px; }
    </style>
</head>
<body>
<?php require TEMPLATES_PATH . '/loader.php'; ?>
<header>
    <div>
        <h1>Calibrage — déplacer &amp; redimensionner</h1>
        <p>Glisser = position. Poignée orange (coin bas-droit) = taille. Photo = recadrage cover.</p>
    </div>
    <div class="toolbar">
        <button type="button" class="active" data-face="recto">Recto</button>
        <button type="button" data-face="verso">Verso</button>
        <button type="button" id="btnCode">Générer PHP</button>
        <button type="button" class="sec" id="btnCopier">Copier</button>
        <a class="sec" href="<?= e(route('cartes')) ?>">Retour</a>
    </div>
</header>

<div class="layout">
    <div class="zone-carte">
        <div class="scene" id="scene"></div>
    </div>
    <div class="panneau">
        <h2>Coordonnées &amp; taille</h2>
        <p class="hint">Photo / barcode / QR : x, y, w, h. Textes : début x,y (baseline). Flèches = 1 px, Shift = 10. Alt+flèches = redimensionner.</p>
        <div class="opts">
            <label><input type="checkbox" id="lockRatio" checked> Ratio photo verrouillé</label>
        </div>
        <div class="decalage">
            <button type="button" class="sec" id="btnNudge" style="background:#6c757d;border:0;border-radius:8px;padding:8px 12px;color:#fff;font-weight:700;cursor:pointer;">Descendre les 4 valeurs</button>
            <input type="number" id="nudgeY" value="2" title="Pixels" style="width:60px;padding:6px;border:1px solid #c9d3e3;border-radius:6px;">
            <span>px</span>
        </div>
        <div id="liste"></div>
        <pre id="sortie">// Déplacez / redimensionnez puis « Générer PHP »</pre>
    </div>
</div>

<script>
(function () {
    var urls = { recto: <?= json_encode($recto) ?>, verso: <?= json_encode($verso) ?> };
    var etat = JSON.parse(<?= json_encode(json_encode($defauts)) ?>);
    var face = 'recto';
    var actif = 'photo';
    var NW = 1573, NH = 1000;
    var photoRatio = (etat.recto.photo.w / Math.max(1, etat.recto.photo.h));

    var scene = document.getElementById('scene');
    var liste = document.getElementById('liste');
    var sortie = document.getElementById('sortie');
    var drag = null;

    var meta = {
        recto: {
            photo: { type: 'photo', label: 'Photo', resizable: true },
            nom: { type: 'texte', classe: 'nom', label: 'Nom complet', taille: 28 },
            numero: { type: 'texte', classe: 'valeur', label: 'N° Membre', taille: 20 },
            fonction: { type: 'texte', classe: 'valeur', label: 'Fonction', taille: 20 },
            province: { type: 'texte', classe: 'valeur', label: 'Province', taille: 20 },
            adhesion: { type: 'texte', classe: 'valeur', label: 'Adhésion', taille: 20 },
            barcode: { type: 'barcode', label: 'Code-barres', resizable: true }
        },
        verso: {
            qr: { type: 'qr', label: 'QR', resizable: true },
            numero_verso: { type: 'texte', classe: 'valeur', label: 'N° verso', taille: 18 }
        }
    };

    function ids() { return Object.keys(meta[face]); }

    function scale() {
        var r = scene.getBoundingClientRect();
        return { sx: r.width / NW, sy: r.height / NH, left: r.left, top: r.top };
    }

    function labelObjet(id) {
        var m = meta[face][id];
        var p = etat[face][id];
        if (p.w && p.h) return m.label + ' ' + p.w + '×' + p.h;
        return m.label;
    }

    function renduScene() {
        scene.style.backgroundImage = 'url(' + urls[face] + ')';
        scene.innerHTML = '';
        ids().forEach(function (id) {
            var m = meta[face][id];
            var p = etat[face][id];
            var el = document.createElement('div');
            el.className = 'objet ' + m.type + (m.classe ? ' texte ' + m.classe : '') + (id === actif ? ' actif' : '');
            el.dataset.id = id;

            var tag = document.createElement('span');
            tag.className = 'tag';
            tag.textContent = labelObjet(id);
            el.appendChild(tag);

            if (m.type === 'texte') {
                el.appendChild(document.createTextNode(p.texte || id));
                el.style.fontSize = (m.taille || 18) + 'px';
                el.style.lineHeight = '1';
                el.style.height = (m.taille || 18) + 'px';
            } else if (m.type === 'photo') {
                var lbl = document.createElement('span');
                lbl.className = 'lbl';
                lbl.textContent = 'PHOTO';
                el.appendChild(lbl);
                el.style.borderRadius = Math.max(4, (p.r || 24)) + 'px';
            }

            if (m.resizable) {
                var h = document.createElement('div');
                h.className = 'poignee';
                h.dataset.resize = '1';
                h.title = 'Redimensionner';
                h.addEventListener('pointerdown', debutResize);
                el.appendChild(h);
            }

            positionner(el, id);
            el.addEventListener('pointerdown', debutDrag);
            el.addEventListener('click', function (e) {
                e.stopPropagation();
                actif = id;
                renduScene();
                renduListe();
            });
            scene.appendChild(el);
        });
    }

    function positionner(el, id) {
        var p = etat[face][id];
        var m = meta[face][id];
        var s = scale();
        var top = p.y;
        if (m.type === 'texte') top = p.y - (m.taille || 18);
        el.style.left = (p.x * s.sx) + 'px';
        el.style.top = (top * s.sy) + 'px';
        if (p.w && p.h) {
            el.style.width = (p.w * s.sx) + 'px';
            el.style.height = (p.h * s.sy) + 'px';
        }
        if (m.type === 'photo') {
            el.style.borderRadius = Math.max(4, (p.r || 24)) + 'px';
        }
        var tag = el.querySelector('.tag');
        if (tag) tag.textContent = labelObjet(id);
    }

    function renduListe() {
        liste.innerHTML = ids().map(function (id) {
            var p = etat[face][id];
            var m = meta[face][id];
            var resizable = !!m.resizable;
            var html = '<div class="ligne' + (resizable ? '' : ' simple') + (id === actif ? ' actif' : '') + '" data-id="' + id + '">'
                + '<label>' + labelObjet(id) + (resizable ? ' — x, y, w, h' : ' — début (x, y)') + '</label>'
                + '<input type="number" data-id="' + id + '" data-k="x" value="' + p.x + '" title="x">'
                + '<input type="number" data-id="' + id + '" data-k="y" value="' + p.y + '" title="y">';
            if (resizable) {
                html += '<input type="number" data-id="' + id + '" data-k="w" value="' + (p.w || 0) + '" title="largeur">'
                    + '<input type="number" data-id="' + id + '" data-k="h" value="' + (p.h || 0) + '" title="hauteur">';
            }
            if (id === 'photo') {
                html += '<label style="grid-column:1/-1;margin:0">Rayon coins (r)</label>'
                    + '<input type="number" data-id="photo" data-k="r" value="' + (p.r || 24) + '" title="rayon" style="grid-column:1/2">';
            }
            html += '</div>';
            return html;
        }).join('');

        liste.querySelectorAll('input').forEach(function (inp) {
            inp.addEventListener('change', function () {
                var id = inp.dataset.id;
                var k = inp.dataset.k;
                var val = parseInt(inp.value, 10) || 0;
                var p = etat[face][id];
                var lock = document.getElementById('lockRatio').checked;

                if (id === 'photo' && lock && (k === 'w' || k === 'h')) {
                    if (k === 'w') {
                        p.w = Math.max(40, val);
                        p.h = Math.max(40, Math.round(p.w / photoRatio));
                    } else {
                        p.h = Math.max(40, val);
                        p.w = Math.max(40, Math.round(p.h * photoRatio));
                    }
                } else {
                    if (k === 'w' || k === 'h') val = Math.max(20, val);
                    if (k === 'r') val = Math.max(0, val);
                    p[k] = val;
                    if (id === 'photo' && (k === 'w' || k === 'h') && !lock) {
                        photoRatio = p.w / Math.max(1, p.h);
                    }
                }
                actif = id;
                renduScene();
                renduListe();
            });
            inp.addEventListener('focus', function () {
                actif = inp.dataset.id;
                renduScene();
            });
        });
    }

    function debutDrag(e) {
        if (e.target.dataset && e.target.dataset.resize) return;
        var id = e.currentTarget.dataset.id;
        actif = id;
        var p = etat[face][id];
        var m = meta[face][id];
        drag = {
            mode: 'move',
            id: id,
            ox: e.clientX,
            oy: e.clientY,
            sx: p.x,
            sy: m.type === 'texte' ? p.y - (m.taille || 18) : p.y,
            isTexte: m.type === 'texte',
            taille: m.taille || 18
        };
        e.currentTarget.setPointerCapture(e.pointerId);
        e.preventDefault();
        renduScene();
        renduListe();
    }

    function debutResize(e) {
        e.stopPropagation();
        var el = e.currentTarget.parentElement;
        var id = el.dataset.id;
        actif = id;
        var p = etat[face][id];
        drag = {
            mode: 'resize',
            id: id,
            ox: e.clientX,
            oy: e.clientY,
            sw: p.w,
            sh: p.h
        };
        el.setPointerCapture(e.pointerId);
        e.preventDefault();
        renduScene();
        renduListe();
    }

    function appliquerResize(id, nw, nh) {
        var p = etat[face][id];
        var lock = document.getElementById('lockRatio').checked && id === 'photo';
        nw = Math.max(40, Math.min(NW - p.x, nw));
        nh = Math.max(40, Math.min(NH - p.y, nh));
        if (lock) {
            if (Math.abs(nw - p.w) >= Math.abs(nh - p.h)) {
                nh = Math.max(40, Math.round(nw / photoRatio));
            } else {
                nw = Math.max(40, Math.round(nh * photoRatio));
            }
            nw = Math.max(40, Math.min(NW - p.x, nw));
            nh = Math.max(40, Math.min(NH - p.y, nh));
        } else if (id === 'photo') {
            photoRatio = nw / Math.max(1, nh);
        }
        p.w = Math.round(nw);
        p.h = Math.round(nh);
        // Rayon proportionnel (base actuelle)
        if (id === 'photo' && p.r != null) {
            var base = Math.min(etat.recto.photo.w || 1, etat.recto.photo.h || 1);
            // garder r relatif ~ 9% du petit côté
            p.r = Math.max(8, Math.round(Math.min(p.w, p.h) * 0.09));
        }
    }

    function onPointerMove(e) {
        if (!drag) return;
        var s = scale();
        var dx = (e.clientX - drag.ox) / s.sx;
        var dy = (e.clientY - drag.oy) / s.sy;
        var p = etat[face][drag.id];

        if (drag.mode === 'resize') {
            appliquerResize(drag.id, drag.sw + dx, drag.sh + dy);
        } else {
            var nx = Math.round(drag.sx + dx);
            var nyTop = drag.sy + dy;
            var ny = drag.isTexte ? Math.round(nyTop + drag.taille) : Math.round(nyTop);
            p.x = Math.max(0, Math.min(NW, nx));
            p.y = Math.max(0, Math.min(NH, ny));
        }

        var el = scene.querySelector('.objet[data-id="' + drag.id + '"]');
        if (el) positionner(el, drag.id);
        liste.querySelectorAll('input[data-id="' + drag.id + '"]').forEach(function (inp) {
            if (etat[face][drag.id][inp.dataset.k] != null) {
                inp.value = etat[face][drag.id][inp.dataset.k];
            }
        });
    }

    function onPointerEnd() {
        if (!drag) return;
        drag = null;
        renduListe();
    }

    document.addEventListener('pointermove', onPointerMove);
    document.addEventListener('pointerup', onPointerEnd);
    document.addEventListener('pointercancel', onPointerEnd);

    document.addEventListener('keydown', function (e) {
        if (!actif || !etat[face][actif]) return;
        if (['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].indexOf(e.key) === -1) return;
        e.preventDefault();
        var step = e.shiftKey ? 10 : 1;
        var p = etat[face][actif];
        var m = meta[face][actif];

        if (e.altKey && m.resizable) {
            var nw = p.w, nh = p.h;
            if (e.key === 'ArrowRight') nw += step;
            if (e.key === 'ArrowLeft') nw -= step;
            if (e.key === 'ArrowDown') nh += step;
            if (e.key === 'ArrowUp') nh -= step;
            appliquerResize(actif, nw, nh);
        } else {
            if (e.key === 'ArrowLeft') p.x -= step;
            if (e.key === 'ArrowRight') p.x += step;
            if (e.key === 'ArrowUp') p.y -= step;
            if (e.key === 'ArrowDown') p.y += step;
            p.x = Math.max(0, Math.min(NW, p.x));
            p.y = Math.max(0, Math.min(NH, p.y));
        }
        renduScene();
        renduListe();
    });

    function generer() {
        var r = etat.recto, v = etat.verso;
        sortie.textContent =
'// --- Positions = DÉBUT (calibrage temps réel, 1573×1000) ---\n'
+ '// Aussi mettre à jour en tête de helpers/carte_membre.php :\n'
+ '// const CARTE_PHOTO_LARGEUR = ' + r.photo.w + ';\n'
+ '// const CARTE_PHOTO_HAUTEUR = ' + r.photo.h + ';\n'
+ '// const CARTE_PHOTO_RAYON = ' + (r.photo.r || 24) + ';\n'
+ '$photoX = ' + r.photo.x + ';\n'
+ '$photoY = ' + r.photo.y + ';\n'
+ '$photoW = ' + r.photo.w + ';\n'
+ '$photoH = ' + r.photo.h + ';\n'
+ '$photoR = ' + (r.photo.r || 24) + ';\n'
+ '$nomTaille = 28;\n'
+ '$nomX = ' + r.nom.x + ';\n'
+ '$nomY = ' + r.nom.y + ';\n'
+ '$tailleValeur = 25;\n'
+ '$decalageValeursY = 0;\n'
+ '$valeurs = [\n'
+ "    ['x' => " + r.numero.x + ", 'y' => " + r.numero.y + ", 'texte' => $" + "numeroCourt],\n"
+ "    ['x' => " + r.fonction.x + ", 'y' => " + r.fonction.y + ", 'texte' => $" + "fonction],\n"
+ "    ['x' => " + r.province.x + ", 'y' => " + r.province.y + ", 'texte' => $" + "province],\n"
+ "    ['x' => " + r.adhesion.x + ", 'y' => " + r.adhesion.y + ", 'texte' => $" + "dateAdhesion],\n"
+ '];\n'
+ '$barcodeX = ' + r.barcode.x + ';\n'
+ '$barcodeY = ' + r.barcode.y + ';\n'
+ '$barcodeW = ' + r.barcode.w + ';\n'
+ '$barcodeH = ' + r.barcode.h + ';\n'
+ '$qrX = ' + v.qr.x + ';\n'
+ '$qrY = ' + v.qr.y + ';\n'
+ '$qrW = ' + (v.qr.w || 277) + ';\n'
+ '$qrH = ' + (v.qr.h || 270) + ';\n'
+ '$numeroVersoX = ' + v.numero_verso.x + ';\n'
+ '$numeroVersoY = ' + v.numero_verso.y + ';\n';
    }

    document.getElementById('btnNudge').addEventListener('click', function () {
        var n = parseInt(document.getElementById('nudgeY').value, 10) || 0;
        ['numero', 'fonction', 'province', 'adhesion'].forEach(function (id) {
            etat.recto[id].y += n;
        });
        if (face === 'recto') { renduScene(); renduListe(); }
    });

    document.querySelectorAll('[data-face]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('[data-face]').forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            face = btn.dataset.face;
            actif = ids()[0];
            renduScene();
            renduListe();
        });
    });

    document.getElementById('btnCode').addEventListener('click', generer);
    document.getElementById('btnCopier').addEventListener('click', function () {
        generer();
        navigator.clipboard.writeText(sortie.textContent).then(function () { alert('Code copié.'); });
    });

    window.addEventListener('resize', function () { renduScene(); });

    renduScene();
    renduListe();
})();
</script>
</body>
</html>
