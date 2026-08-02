<?php
/**
 * ACEDE — Connexion PDO singleton (MySQL, utf8mb4)
 *
 * Utilisation : $pdo = Database::getInstance();
 * - ERRMODE_EXCEPTION : toute erreur SQL lève une exception
 * - Requêtes préparées réelles (émulation désactivée)
 * - Identifiants lus depuis le fichier .env via config.php
 */
class Database
{
    /** @var PDO|null Instance unique partagée */
    private static ?PDO $instance = null;

    /** Constructeur privé : la classe ne s'instancie pas directement */
    private function __construct()
    {
    }

    /**
     * Retourne l'instance PDO unique (créée à la première demande).
     */
    public static function getInstance(): PDO
    {
        if (self::$instance === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                DB_HOST,
                DB_PORT,
                DB_NAME
            );
            self::$instance = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false, // requêtes préparées réelles
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
            ]);
        }
        return self::$instance;
    }
}
