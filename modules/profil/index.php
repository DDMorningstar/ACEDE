<?php
/**
 * ACEDE — Module Profil : informations du compte, changement de mot de passe,
 * historique des connexions
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

$titrePage = 'Mon profil';
$pageActive = '';
$u = Auth::utilisateur();

$pdo = Database::getInstance();

// Informations complètes du compte
$stmt = $pdo->prepare(
    'SELECT u.*, p.nom AS province_nom
     FROM utilisateurs u
     LEFT JOIN provinces p ON p.id = u.province_id
     WHERE u.id = :id'
);
$stmt->execute([':id' => Auth::id()]);
$compte = $stmt->fetch();

// Dix dernières sessions
$stmt = $pdo->prepare(
    'SELECT ip, appareil, navigateur, systeme, statut,
            DATE_FORMAT(connecte_le, "%d/%m/%Y %H:%i") AS connexion,
            DATE_FORMAT(deconnecte_le, "%d/%m/%Y %H:%i") AS deconnexion
     FROM sessions_utilisateurs
     WHERE utilisateur_id = :id
     ORDER BY connecte_le DESC
     LIMIT 10'
);
$stmt->execute([':id' => Auth::id()]);
$sessions = $stmt->fetchAll();

// Appareils connus
$stmt = $pdo->prepare(
    'SELECT appareil, navigateur, systeme, ip_premiere,
            DATE_FORMAT(premiere_connexion_le, "%d/%m/%Y") AS premiere,
            DATE_FORMAT(derniere_connexion_le, "%d/%m/%Y %H:%i") AS derniere
     FROM appareils_utilisateurs
     WHERE utilisateur_id = :id
     ORDER BY derniere_connexion_le DESC
     LIMIT 5'
);
$stmt->execute([':id' => Auth::id()]);
$appareils = $stmt->fetchAll();

require TEMPLATES_PATH . '/header.php';
?>

<div class="mb-4">
    <h1 class="titre-page">Mon profil</h1>
    <p class="sous-titre-page mb-0">Informations du compte et sécurité</p>
</div>

<div class="row g-3">
    <!-- Informations du compte -->
    <div class="col-12 col-lg-5">
        <div class="carte p-3 h-100">
            <h2 class="h6 fw-semibold mb-3"><i class="bi bi-person-badge me-2"></i>Informations du compte</h2>
            <?php
            $lignes = [
                ['Nom complet', $u['nom_complet']],
                ['Identifiant', $compte['username']],
                ['E-mail', $compte['email'] ?? '—'],
                ['Téléphone', $compte['telephone'] ?? '—'],
                ['Rôle', $u['role_libelle']],
                ['Portée', $u['portee_nationale'] ? 'Nationale (toutes les provinces)' : ('Provinciale — ' . ($compte['province_nom'] ?? '—'))],
                ['Dernière connexion', format_datetime_fr($compte['derniere_connexion_le'] ?? null)],
                ['Compte créé le', format_datetime_fr($compte['created_at'] ?? null)],
            ];
            foreach ($lignes as [$libelle, $valeur]): ?>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted small"><?= e($libelle) ?></span>
                    <span class="fw-semibold small text-end"><?= e($valeur) ?></span>
                </div>
            <?php endforeach; ?>

            <?php if ((int) $compte['doit_changer_mdp'] === 1): ?>
                <div class="alert alert-warning small mt-3 mb-0">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Vous devez changer votre mot de passe (imposé par un administrateur).
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Changement de mot de passe -->
    <div class="col-12 col-lg-7">
        <div class="carte p-3 h-100">
            <h2 class="h6 fw-semibold mb-3"><i class="bi bi-shield-lock me-2"></i>Changer mon mot de passe</h2>
            <form id="formMdp" autocomplete="off">
                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label">Mot de passe actuel <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" id="champActuel" required>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">Nouveau mot de passe <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" id="champNouveau" required
                               placeholder="8+ car., Maj/min/chiffre">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">Confirmation <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" id="champConfirmation" required>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-1"></i>Mettre à jour le mot de passe
                        </button>
                    </div>
                </div>
            </form>

            <h2 class="h6 fw-semibold mt-4 mb-3"><i class="bi bi-laptop me-2"></i>Appareils connus</h2>
            <?php if (empty($appareils)): ?>
                <p class="text-muted small mb-0">Aucun appareil enregistré.</p>
            <?php else: ?>
                <ul class="list-unstyled small mb-0">
                    <?php foreach ($appareils as $a): ?>
                        <li class="py-1 border-bottom">
                            <i class="bi <?= $a['appareil'] === 'Mobile' ? 'bi-phone' : 'bi-laptop' ?> me-1"></i>
                            <?= e($a['appareil']) ?> · <?= e($a['navigateur']) ?> · <?= e($a['systeme']) ?>
                            <span class="text-muted">— première connexion le <?= e($a['premiere']) ?>,
                            dernière le <?= e($a['derniere']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <!-- Historique des connexions -->
    <div class="col-12">
        <div class="carte p-3">
            <h2 class="h6 fw-semibold mb-3"><i class="bi bi-clock-history me-2"></i>Dernières connexions</h2>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Connexion</th>
                            <th>Déconnexion</th>
                            <th>Adresse IP</th>
                            <th>Appareil</th>
                            <th>Statut</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($sessions)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-3">Aucune session enregistrée</td></tr>
                        <?php else: ?>
                            <?php foreach ($sessions as $s): ?>
                                <tr>
                                    <td class="text-nowrap"><?= e($s['connexion']) ?></td>
                                    <td class="text-nowrap"><?= e($s['deconnexion'] ?? '—') ?></td>
                                    <td><?= e($s['ip'] ?? '—') ?></td>
                                    <td class="small"><?= e(implode(' · ', array_filter([$s['appareil'], $s['navigateur'], $s['systeme']]))) ?></td>
                                    <td>
                                        <?php
                                        $couleurs = ['active' => '#198754', 'deconnectee' => '#6c757d', 'expiree' => '#fd7e14'];
                                        ?>
                                        <span class="badge-statut" style="background: <?= e($couleurs[$s['statut']] ?? '#6c757d') ?>">
                                            <?= e(ucfirst($s['statut'])) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
ob_start();
?>
<script>
(function () {
    'use strict';

    document.getElementById('formMdp').addEventListener('submit', function (e) {
        e.preventDefault();
        App.ajax('api/profil/changer_mdp.php', {
            method: 'POST',
            data: {
                mot_de_passe_actuel: document.getElementById('champActuel').value,
                nouveau: document.getElementById('champNouveau').value,
                confirmation: document.getElementById('champConfirmation').value
            }
        }).then(function (rep) {
            if (!rep.success) {
                var details = rep.errors ? Object.values(rep.errors).join('\n') : '';
                Swal.fire({ icon: 'error', title: rep.message, text: details });
                return;
            }
            App.toast('success', rep.message);
            document.getElementById('formMdp').reset();
        });
    });
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
