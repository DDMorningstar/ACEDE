<?php
/**
 * ACEDE — Téléchargement carte (recto / verso / zip)
 * GET /api/cartes/telecharger.php?id=N&type=zip|zip_pdf|recto|verso
 * GET /api/cartes/telecharger.php?membre_id=N&type=zip
 *
 * Assure la fiche carte si besoin, génère les PNG, envoie le fichier.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';
require_once HELPERS_PATH . '/carte_membre.php';

requirePermission('cartes.imprimer');

$carteId = (int) ($_GET['id'] ?? 0);
$membreIdParam = (int) ($_GET['membre_id'] ?? 0);
$type = strtolower((string) ($_GET['type'] ?? 'zip'));
// apercu=1 : affichage dans une balise <img> (fichier déjà généré, sans
// nouvelle génération ni entrée de journal à chaque affichage)
$apercu = !empty($_GET['apercu']) && in_array($type, ['recto', 'verso'], true);
if (!in_array($type, ['zip', 'zip_pdf', 'recto', 'verso'], true) || ($carteId <= 0 && $membreIdParam <= 0)) {
    Response::error('Paramètres invalides.', 400);
}

try {
    $pdo = Database::getInstance();

    if ($carteId <= 0 && $membreIdParam > 0) {
        // Portée vérifiée AVANT de créer une carte pour ce membre
        if (!charger_membre_autorise($pdo, $membreIdParam)) {
            Response::forbidden('Membre hors de votre portée.');
        }
        $carte = assurer_carte_membre($pdo, $membreIdParam);
        $carteId = (int) $carte['id'];
    }

    $stmt = $pdo->prepare(
        'SELECT c.*, m.id AS mid, m.nom, m.postnom, m.prenom, m.numero_national, m.photo, m.province_id,
                p.nom AS province_nom
         FROM cartes_membres c
         INNER JOIN membres m ON m.id = c.membre_id
         LEFT JOIN provinces p ON p.id = m.province_id
         WHERE c.id = :id AND c.deleted_at IS NULL'
    );
    $stmt->execute([':id' => $carteId]);
    $carte = $stmt->fetch();
    if (!$carte) {
        // Dernier recours : créer depuis membre_id
        if ($membreIdParam > 0) {
            $carteRow = assurer_carte_membre($pdo, $membreIdParam);
            $stmt->execute([':id' => (int) $carteRow['id']]);
            $carte = $stmt->fetch();
        }
    }
    if (!$carte) {
        Response::notFound('Carte introuvable.');
    }
    $provinceSession = Auth::provinceAutorisee();
    if ($provinceSession !== null && (int) $carte['province_id'] !== $provinceSession) {
        Response::forbidden();
    }
    if (Auth::entite() !== null && !charger_membre_autorise($pdo, (int) $carte['mid'])) {
        Response::forbidden();
    }

    if ($apercu) {
        $existants = glob(UPLOADS_PATH . '/cartes/' . (int) $carte['id'] . '/*_' . $type . '.png') ?: [];
        if ($existants) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: image/png');
            header('Content-Length: ' . filesize($existants[0]));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, max-age=0, must-revalidate');
            readfile($existants[0]);
            exit;
        }
    }

    $stmt = $pdo->prepare(
        'SELECT f.nom FROM affectations_politiques ap
         INNER JOIN fonctions_politiques f ON f.id = ap.fonction_id
         WHERE ap.membre_id = :mid AND ap.deleted_at IS NULL
           AND (ap.date_fin IS NULL OR ap.date_fin >= CURDATE())
         ORDER BY f.rang ASC, ap.id DESC LIMIT 1'
    );
    $stmt->execute([':mid' => $carte['mid']]);
    $fonction = (string) ($stmt->fetchColumn() ?: 'MEMBRE');

    $stmt = $pdo->prepare(
        'SELECT DATE_FORMAT(COALESCE(a.date_adhesion, DATE(a.valide_national_le)), "%d/%m/%Y")
         FROM adhesions a WHERE a.membre_id = :mid AND a.deleted_at IS NULL
         ORDER BY a.id DESC LIMIT 1'
    );
    $stmt->execute([':mid' => $carte['mid']]);
    $dateAdhesion = (string) ($stmt->fetchColumn() ?: format_date_fr($carte['date_emission']));

    $sigle = (string) param_systeme('sigle_parti', 'ACEDE');
    $fichiers = generer_fichiers_carte_membre([
        'carte_id' => (int) $carte['id'],
        'membre_id' => (int) $carte['mid'],
        'numero_court' => numero_membre_court($carte['numero_national'] ?? null, $sigle),
        'nom_complet' => mb_strtoupper(trim($carte['nom'] . ' ' . ($carte['postnom'] ?? '') . ' ' . ($carte['prenom'] ?? '')), 'UTF-8'),
        'fonction' => mb_strtoupper($fonction, 'UTF-8'),
        'categorie' => carte_categorie_membre($pdo, (int) $carte['mid']),
        'province' => mb_strtoupper((string) ($carte['province_nom'] ?? '—'), 'UTF-8'),
        'date_adhesion' => $dateAdhesion,
        'photo' => $carte['photo'] ?? null,
        'url_verification' => route('verifier', ['jeton' => $carte['jeton_qr']]),
    ]);

    $relatif = $fichiers[$type];
    $absolu = ROOT_PATH . '/' . $relatif;
    if (!is_file($absolu)) {
        Response::serverError('Fichier introuvable après génération.');
    }

    $mime = in_array($type, ['zip', 'zip_pdf'], true) ? 'application/zip' : 'image/png';
    $nomTelechargement = basename($absolu);

    if (!$apercu) {
        Audit::log('cartes', 'telechargement_' . $type, 'carte', (int) $carte['id'], null, [
            'fichier' => $nomTelechargement,
        ]);
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($absolu));
    header('Content-Disposition: ' . ($apercu ? 'inline' : 'attachment') . '; filename="' . $nomTelechargement . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=0, must-revalidate');
    readfile($absolu);
    exit;
} catch (Throwable $e) {
    error_log('[API cartes/telecharger] ' . $e->getMessage());
    Response::serverError('Téléchargement impossible.');
}
