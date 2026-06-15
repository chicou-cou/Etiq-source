<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/paths.php';
require_once __DIR__ . '/includes/http.php';
require_once __DIR__ . '/config/mysql.example.php';
require_once __DIR__ . '/config/mysql_users.example.php';

const APP_DEBUG = false;

/** Inscription publique via index.html. false = comptes créés par l'admin uniquement. */
if (!defined('ALLOW_PUBLIC_REGISTER')) {
    define('ALLOW_PUBLIC_REGISTER', false);
}

/** Tentatives login max par IP avant blocage temporaire. */
if (!defined('LOGIN_RATE_LIMIT_MAX')) {
    define('LOGIN_RATE_LIMIT_MAX', 5);
}

/** Fenêtre et durée de blocage (secondes) après dépassement. */
if (!defined('LOGIN_RATE_LIMIT_WINDOW_SEC')) {
    define('LOGIN_RATE_LIMIT_WINDOW_SEC', 900);
}

/** Longueur minimale des mots de passe (10 par défaut). */
if (!defined('PASSWORD_MIN_LENGTH')) {
    define('PASSWORD_MIN_LENGTH', 10);
}

/** Seuil d'alerte espace disque (pourcentage du quota compte). */
if (!defined('HEALTH_QUOTA_WARNING_PERCENT')) {
    define('HEALTH_QUOTA_WARNING_PERCENT', 80);
}

/**
 * Géolocalisation IP via ip-api.com (envoi d'adresses IP à un service tiers).
 * false par défaut — activer uniquement si vous acceptez ce transfert de données.
 */
if (!defined('ALLOW_IP_GEOLOOKUP')) {
    define('ALLOW_IP_GEOLOOKUP', false);
}

/**
 * Version des assets statiques (JS/CSS). Incrémenter à chaque déploiement
 * et reporter la même valeur dans index.html / admin.html (?v=…).
 */
if (!defined('ASSETS_VERSION')) {
    define('ASSETS_VERSION', '54');
}

/**
 * Quota disque du compte hébergeur en Mo (Alwaysdata : panneau > Espace disque).
 * Ex. 25600 pour 25 Go. 0 = détection serveur local ou quota shell si disponible.
 */
if (!defined('HOSTING_DISK_QUOTA_MB')) {
    define('HOSTING_DISK_QUOTA_MB', 0);
}

/** Racine du compte à mesurer (ex. répertoire $HOME). Vide = détection auto. */
if (!defined('HOSTING_ROOT')) {
    define('HOSTING_ROOT', '');
}

function getPDO(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_NAME,
        DB_CHARSET
    );

    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function getUsersPDO(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        USERS_DB_HOST,
        USERS_DB_NAME,
        USERS_DB_CHARSET
    );

    $pdo = new PDO($dsn, USERS_DB_USER, USERS_DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}
