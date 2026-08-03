<?php
/**
 * ACEDE — Loader global (boot + barre haute)
 * À inclure juste après <body> (layout admin et page connexion).
 */
$sigleBoot = (string) (param_systeme('sigle_parti', 'ACEDE') ?: 'ACEDE');
$logoBoot = param_systeme('logo_parti');
$logoBootUrl = ($logoBoot && is_file(ROOT_PATH . '/' . ltrim((string) $logoBoot, '/')))
    ? BASE_URL . '/' . ltrim((string) $logoBoot, '/') . '?v=' . filemtime(ROOT_PATH . '/' . ltrim((string) $logoBoot, '/'))
    : null;
$initialesBoot = mb_strtoupper(mb_substr($sigleBoot, 0, 2));
?>
<style>
/* Critique : visible avant le chargement complet de app.css */
.acede-boot{
  position:fixed;inset:0;z-index:20000;display:grid;place-items:center;
  background:radial-gradient(900px 500px at 20% 0%,rgba(0,51,160,.18),transparent 55%),
             radial-gradient(700px 420px at 100% 100%,rgba(206,17,38,.12),transparent 50%),
             #0b1b3a;color:#fff;transition:opacity .45s ease,visibility .45s ease;
}
.acede-boot.is-done{opacity:0;visibility:hidden;pointer-events:none}
.acede-boot__panel{text-align:center;padding:24px}
.acede-boot__orb{position:relative;width:88px;height:88px;margin:0 auto 18px}
.acede-boot__ring{position:absolute;inset:0;border-radius:50%;
  border:2px solid transparent;border-top-color:#ffd100;border-right-color:rgba(255,255,255,.25);
  animation:acede-spin .9s linear infinite}
.acede-boot__mark{position:absolute;inset:10px;border-radius:50%;background:#fff;display:grid;place-items:center;
  color:#0033a0;font:700 1.35rem/1 system-ui,sans-serif;overflow:hidden;box-shadow:0 8px 28px rgba(0,0,0,.25)}
.acede-boot__mark img{width:100%;height:100%;object-fit:contain;padding:6px}
.acede-boot__brand{font:700 .95rem/1.2 system-ui,sans-serif;letter-spacing:.28em;text-indent:.28em;margin-bottom:14px}
.acede-boot__bar{width:160px;height:3px;margin:0 auto 10px;border-radius:99px;background:rgba(255,255,255,.15);overflow:hidden}
.acede-boot__bar>span{display:block;height:100%;width:35%;border-radius:inherit;background:linear-gradient(90deg,#ffd100,#fff,#ce1126);
  animation:acede-slide 1.1s ease-in-out infinite}
.acede-boot__hint{font:500 .78rem/1.3 system-ui,sans-serif;opacity:.7}
@keyframes acede-spin{to{transform:rotate(360deg)}}
@keyframes acede-slide{0%{transform:translateX(-120%)}100%{transform:translateX(320%)}}
html.acede-booting,html.acede-booting body{overflow:hidden}
.acede-top-loader{position:fixed;top:0;left:0;right:0;height:3px;z-index:20010;pointer-events:none;opacity:0;transform:scaleX(0);transform-origin:left center;
  background:linear-gradient(90deg,#0033a0,#ffd100,#ce1126);box-shadow:0 0 12px rgba(0,51,160,.45);transition:opacity .15s ease}
.acede-top-loader.is-on{opacity:1;animation:acede-top-progress 1.15s ease-in-out infinite}
@keyframes acede-top-progress{0%{transform:scaleX(.08)}50%{transform:scaleX(.72)}100%{transform:scaleX(.96)}}
.acede-ajax-veil{position:fixed;inset:0;z-index:19990;display:grid;place-items:center;background:rgba(11,27,58,.28);opacity:0;visibility:hidden;pointer-events:none;transition:opacity .2s ease,visibility .2s ease}
.acede-ajax-veil.is-on{opacity:1;visibility:visible;pointer-events:auto}
.acede-ajax-veil__card{min-width:180px;padding:18px 22px;border-radius:14px;background:#fff;color:#1c2434;box-shadow:0 16px 40px rgba(15,23,42,.22);display:flex;flex-direction:column;align-items:center;gap:12px}
.acede-ajax-veil__spinner{width:34px;height:34px;border-radius:50%;border:2.5px solid rgba(0,51,160,.18);border-top-color:#0033a0;border-right-color:#ffd100;animation:acede-spin .75s linear infinite}
.acede-ajax-veil__text{font-size:.85rem;font-weight:600;color:#64748b}
html.acede-page-leaving .app-wrapper,html.acede-page-leaving .page-connexion{opacity:.55;transition:opacity .18s ease}
</style>
<div id="acedeBoot" class="acede-boot" role="status" aria-live="polite" aria-busy="true">
    <div class="acede-boot__panel">
        <div class="acede-boot__orb" aria-hidden="true">
            <div class="acede-boot__ring"></div>
            <div class="acede-boot__mark">
                <?php if ($logoBootUrl): ?>
                    <img src="<?= e($logoBootUrl) ?>" alt="">
                <?php else: ?>
                    <?= e($initialesBoot) ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="acede-boot__brand"><?= e($sigleBoot) ?></div>
        <div class="acede-boot__bar"><span></span></div>
        <div class="acede-boot__hint">Préparation de votre espace…</div>
    </div>
</div>
<div id="acedeTopLoader" class="acede-top-loader" aria-hidden="true"></div>
<div id="acedeAjaxVeil" class="acede-ajax-veil" aria-hidden="true">
    <div class="acede-ajax-veil__card">
        <div class="acede-ajax-veil__spinner" aria-hidden="true"></div>
        <div class="acede-ajax-veil__text" id="acedeAjaxVeilText">Chargement…</div>
    </div>
</div>
<script>
document.documentElement.classList.add('acede-booting');
(function () {
    var debut = Date.now(), fait = false;
    function masquer() {
        if (fait) { return; }
        fait = true;
        var boot = document.getElementById('acedeBoot');
        document.documentElement.classList.remove('acede-booting');
        if (!boot) { return; }
        boot.classList.add('is-done');
        boot.setAttribute('aria-busy', 'false');
        setTimeout(function () { if (boot.parentNode) { boot.parentNode.removeChild(boot); } }, 480);
    }
    function apresLoad() {
        setTimeout(masquer, Math.max(0, 420 - (Date.now() - debut)));
    }
    if (document.readyState === 'complete') { apresLoad(); }
    else { window.addEventListener('load', apresLoad); }
    setTimeout(masquer, 4000);
})();
</script>
