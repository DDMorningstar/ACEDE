<?php
/**
 * ACEDE — Journal d'audit
 *
 * Trace toutes les actions importantes dans la table journaux_audit :
 * qui (utilisateur, rôle, province), quoi (module, action, objet),
 * les valeurs avant/après (JSON) et le contexte technique (IP, appareil).
 */
class Audit
{
    /**
     * Enregistre une entrée d'audit. Ne lève jamais d'exception vers
     * l'appelant : un échec d'audit ne doit pas bloquer l'action métier.
     *
     * @param string      $module     Module concerné (auth, membres, cartes...)
     * @param string      $action     Action réalisée (connexion, creation, validation...)
     * @param string|null $typeObjet  Type d'objet concerné (membre, adhesion...)
     * @param mixed       $objetId    Identifiant de l'objet
     * @param array|null  $ancienne   Ancienne valeur (sera encodée en JSON)
     * @param array|null  $nouvelle   Nouvelle valeur (sera encodée en JSON)
     * @param int|null    $utilisateurId Force un utilisateur (sinon: session)
     */
    public static function log(
        string $module,
        string $action,
        ?string $typeObjet = null,
        $objetId = null,
        ?array $ancienne = null,
        ?array $nouvelle = null,
        ?int $utilisateurId = null
    ): void {
        try {
            $u = $_SESSION['utilisateur'] ?? null;
            $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;
            $infos = detecter_appareil($ua ?? '');

            $stmt = Database::getInstance()->prepare(
                'INSERT INTO journaux_audit
                 (utilisateur_id, username, role_code, province_id, module, action,
                  type_objet, objet_id, ancienne_valeur, nouvelle_valeur,
                  ip, user_agent, appareil, navigateur)
                 VALUES (:uid, :username, :role, :province, :module, :action,
                         :type_objet, :objet_id, :ancienne, :nouvelle,
                         :ip, :ua, :appareil, :navigateur)'
            );
            $stmt->execute([
                ':uid'        => $utilisateurId ?? ($u['id'] ?? null),
                ':username'   => $u['username'] ?? null,
                ':role'       => $u['role_principal'] ?? null,
                ':province'   => $u['province_id'] ?? null,
                ':module'     => $module,
                ':action'     => $action,
                ':type_objet' => $typeObjet,
                ':objet_id'   => $objetId !== null ? (string) $objetId : null,
                ':ancienne'   => $ancienne !== null ? json_encode($ancienne, JSON_UNESCAPED_UNICODE) : null,
                ':nouvelle'   => $nouvelle !== null ? json_encode($nouvelle, JSON_UNESCAPED_UNICODE) : null,
                ':ip'         => client_ip(),
                ':ua'         => $ua !== null ? mb_substr($ua, 0, 500) : null,
                ':appareil'   => $infos['appareil'],
                ':navigateur' => $infos['navigateur'],
            ]);
        } catch (Throwable $e) {
            // Journaliser dans le fichier de logs sans interrompre l'exécution
            error_log('[AUDIT] Échec d\'écriture du journal : ' . $e->getMessage());
        }
    }
}
