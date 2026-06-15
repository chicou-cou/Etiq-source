<?php
declare(strict_types=1);

/**
 * Ajoute le suivi IP / appareils / localisation (base utilisateurs).
 * Ouvrir UNE FOIS : https://votre-domaine/install/migrations/migrate_user_tracking.php
 * Puis SUPPRIMER ce fichier.
 */

$appRoot = dirname(__DIR__, 2);
require_once $appRoot . '/config.php';

header('Content-Type: text/plain; charset=utf-8');

$sqlFile = $appRoot . '/install/schemas/schema_users_tracking.sql';
if (!is_file($sqlFile)) {
    http_response_code(500);
    echo "Fichier schema_users_tracking.sql introuvable.\n";
    exit;
}

$raw = file_get_contents($sqlFile);
if ($raw === false) {
    http_response_code(500);
    echo "Impossible de lire le fichier SQL.\n";
    exit;
}

$statements = array_filter(
    array_map('trim', preg_split('/;\s*\n/', $raw) ?: []),
    static fn (string $s): bool => $s !== '' && !preg_match('/^SET\s+NAMES/i', $s)
);

try {
    $pdo = getUsersPDO();
    echo "Connexion MySQL OK (" . USERS_DB_NAME . ")\n\n";

    foreach ($statements as $sql) {
        try {
            $pdo->exec($sql);
            echo "OK : " . strtok($sql, "\n") . "\n";
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'Duplicate column')) {
                echo "Deja fait (colonne existante) : " . strtok($sql, "\n") . "\n";
            } else {
                throw $e;
            }
        }
    }

    $cacheDir = $appRoot . '/cache';
    if (!is_dir($cacheDir)) {
        mkdir($cacheDir, 0755, true);
        echo "\nDossier cache/ cree.\n";
    }

    echo "\n*** Supprimez install/migrations/migrate_user_tracking.php maintenant ***\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo "Erreur : " . $e->getMessage() . "\n";
}
