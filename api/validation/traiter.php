<?php
/**
 * ACEDE — API : traitement d'un dossier d'adhésion (workflow de validation)
 * POST /api/validation/traiter.php  { adhesion_id, action, motif? }
 *
 * Actions et transitions autorisées :
 *   verifier           soumis|corrige                    -> en_verification
 *   retourner          soumis|corrige|en_verification    -> retourne_correction (motif requis)
 *   valider_provincial soumis|corrige|en_verification    -> valide_provincial (+ n° provincial)
 *   valider_national   soumis|corrige|en_verification|valide_provincial|attente_...
 *                                                    -> valide_national (+ n° national, membre actif, carte)
 *   rejeter            tout statut non final             -> rejete (motif requis)
 *
 * Plus de transmission « au national » : dès la soumission, le niveau national
 * voit le dossier et peut valider ou rejeter directement.
 * Les actions nationales exigent la portée nationale.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';
require_once HELPERS_PATH . '/carte_membre.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();

$donnees = lire_json_requete();
$adhesionId = (int) ($donnees['adhesion_id'] ?? 0);
$action = (string) ($donnees['action'] ?? '');
$motif = nettoyer((string) ($donnees['motif'] ?? ''));

$transitions = [
    'verifier'           => ['depuis' => ['soumis', 'corrige'], 'vers' => 'en_verification'],
    'retourner'          => ['depuis' => ['soumis', 'corrige', 'en_verification'], 'vers' => 'retourne_correction'],
    'valider_provincial' => ['depuis' => ['soumis', 'corrige', 'en_verification'], 'vers' => 'valide_provincial'],
    'valider_national'   => ['depuis' => ['soumis', 'corrige', 'en_verification', 'valide_provincial',
                                          'attente_validation_nationale'], 'vers' => 'valide_national'],
    'rejeter'            => ['depuis' => ['soumis', 'corrige', 'en_verification', 'retourne_correction',
                                          'valide_provincial', 'attente_validation_nationale'], 'vers' => 'rejete'],
];

if ($adhesionId <= 0 || !isset($transitions[$action])) {
    Response::error('Requête invalide.');
}
requirePermission($action === 'rejeter' ? 'membres.rejeter' : 'membres.valider');

if (in_array($action, ['retourner', 'rejeter'], true) && $motif === '') {
    Response::validation(['motif' => 'Le motif est obligatoire pour cette action.']);
}
if ($action === 'valider_national' && !Auth::estNational()) {
    Response::forbidden('La validation nationale est réservée aux comptes à portée nationale.');
}

try {
    $pdo = Database::getInstance();

    $stmt = $pdo->prepare(
        'SELECT a.*, s.code AS statut_code, m.numero_provincial, m.numero_national,
                m.nom AS membre_nom, m.postnom AS membre_postnom, m.prenom AS membre_prenom
         FROM adhesions a
         INNER JOIN statuts_adhesion s ON s.id = a.statut_id
         INNER JOIN membres m ON m.id = a.membre_id
         WHERE a.id = :id AND a.deleted_at IS NULL'
    );
    $stmt->execute([':id' => $adhesionId]);
    $adhesion = $stmt->fetch();
    if (!$adhesion) {
        Response::notFound('Dossier introuvable.');
    }

    // Portée provinciale
    $provinceSession = provinceAutorisee();
    if ($provinceSession !== null && (int) $adhesion['province_id'] !== $provinceSession) {
        Response::forbidden();
    }

    $t = $transitions[$action];
    if (!in_array($adhesion['statut_code'], $t['depuis'], true)) {
        Response::error(
            'Action impossible : le dossier est au statut « ' . $adhesion['statut_code'] . ' ».'
        );
    }

    $statuts = $pdo->query('SELECT code, id FROM statuts_adhesion')->fetchAll(PDO::FETCH_KEY_PAIR);
    $membreId = (int) $adhesion['membre_id'];

    $pdo->beginTransaction();

    // Champs de traçabilité propres à chaque action
    $majSupplementaire = '';
    $paramsMaj = [
        ':statut' => $statuts[$t['vers']],
        ':id' => $adhesionId,
    ];
    switch ($action) {
        case 'verifier':
            $majSupplementaire = ', verifie_par = :uid, verifie_le = NOW()';
            $paramsMaj[':uid'] = Auth::id();
            break;
        case 'valider_provincial':
            $majSupplementaire = ', valide_provincial_par = :uid, valide_provincial_le = NOW()';
            $paramsMaj[':uid'] = Auth::id();
            break;
        case 'valider_national':
            $majSupplementaire = ', valide_national_par = :uid, valide_national_le = NOW(),
                                  date_adhesion = IFNULL(date_adhesion, CURDATE())';
            $paramsMaj[':uid'] = Auth::id();
            break;
        case 'rejeter':
            $majSupplementaire = ', rejete_par = :uid, rejete_le = NOW(), motif_rejet = :motif';
            $paramsMaj[':uid'] = Auth::id();
            $paramsMaj[':motif'] = $motif;
            break;
        case 'retourner':
            $majSupplementaire = ', commentaire = :motif';
            $paramsMaj[':motif'] = $motif;
            break;
    }

    $stmt = $pdo->prepare("UPDATE adhesions SET statut_id = :statut $majSupplementaire WHERE id = :id");
    $stmt->execute($paramsMaj);

    // Numérotation
    $numeroAttribue = null;
    if ($action === 'valider_provincial' && empty($adhesion['numero_provincial'])) {
        $stmt = $pdo->prepare('SELECT code FROM provinces WHERE id = :id');
        $stmt->execute([':id' => $adhesion['province_id']]);
        $codeProvince = (string) $stmt->fetchColumn() ?: 'PRV';
        $numeroAttribue = generer_numero($pdo, 'membres', 'numero_provincial', $codeProvince);
        $stmt = $pdo->prepare('UPDATE membres SET numero_provincial = :numero WHERE id = :id');
        $stmt->execute([':numero' => $numeroAttribue, ':id' => $membreId]);
    }
    if ($action === 'valider_national') {
        if (empty($adhesion['numero_national'])) {
            $format = (string) param_systeme('format_numero_membre', 'ACEDE-RDC-{ANNEE}-{SEQUENCE}');
            $prefixe = trim(str_replace(['{ANNEE}', '{SEQUENCE}'], '', $format), '-');
            $longueur = (int) param_systeme('longueur_sequence_numero', 8);
            $numeroAttribue = generer_numero($pdo, 'membres', 'numero_national', $prefixe, $longueur);
            $stmt = $pdo->prepare('UPDATE membres SET numero_national = :numero, statut = \'actif\' WHERE id = :id');
            $stmt->execute([':numero' => $numeroAttribue, ':id' => $membreId]);
        } else {
            $stmt = $pdo->prepare('UPDATE membres SET statut = \'actif\' WHERE id = :id');
            $stmt->execute([':id' => $membreId]);
        }
        // Carte disponible immédiatement (ZIP) — plus de génération manuelle
        assurer_carte_membre($pdo, $membreId);
    }

    // Historique
    $stmt = $pdo->prepare(
        'INSERT INTO historique_statuts_adhesion (adhesion_id, ancien_statut_id, nouveau_statut_id, commentaire, modifie_par)
         VALUES (:aid, :ancien, :nouveau, :commentaire, :uid)'
    );
    $stmt->execute([
        ':aid' => $adhesionId,
        ':ancien' => $adhesion['statut_id'],
        ':nouveau' => $statuts[$t['vers']],
        ':commentaire' => $motif ?: null,
        ':uid' => Auth::id(),
    ]);

    $pdo->commit();

    // Notification au créateur du dossier
    $messagesNotif = [
        'verifier'           => ['info', 'est en cours de vérification'],
        'retourner'          => ['avertissement', 'vous a été retourné pour correction'],
        'valider_provincial' => ['succes', 'a été validé au niveau provincial'],
        'valider_national'   => ['succes', 'a été validé définitivement au niveau national'],
        'rejeter'            => ['erreur', 'a été rejeté'],
    ];
    [$typeNotif, $texteNotif] = $messagesNotif[$action];
    notifier((int) $adhesion['created_by'],
        'Dossier ' . $adhesion['numero_dossier'],
        'Le dossier ' . $adhesion['numero_dossier'] . ' ' . $texteNotif . ($motif ? ' — ' . $motif : '') . '.',
        $typeNotif, BASE_URL . '/modules/adhesions/index.php');

    Audit::log('membres', 'validation_' . $action, 'adhesion', $adhesionId,
        ['statut' => $adhesion['statut_code']],
        ['statut' => $t['vers'], 'motif' => $motif ?: null, 'numero' => $numeroAttribue]);

    $message = 'Dossier ' . $adhesion['numero_dossier'] . ' traité avec succès.';
    if ($numeroAttribue) {
        $message .= ' Numéro attribué : ' . $numeroAttribue;
    }
    Response::success($message, ['numero' => $numeroAttribue]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[API validation/traiter] ' . $e->getMessage());
    Response::serverError('Traitement du dossier impossible.');
}
