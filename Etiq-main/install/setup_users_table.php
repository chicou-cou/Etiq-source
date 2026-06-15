<?php
declare(strict_types=1);

/**
 * Cree les tables login dans MySQL (truc_etique).
 * Ouvrir UNE FOIS : https://votre-domaine/install/setup_users_table.php
 * Puis SUPPRIMER ce fichier.
 */

$appRoot = dirname(__DIR__);
require_once $appRoot . '/config.php';

header('Content-Type: text/plain; charset=utf-8');

$sqlFile = __DIR__ . '/schemas/schema_users.sql';
if (!is_file($sqlFile)) {
    http_response_code(500);
    echo "Fichier schema_users.sql introuvable.\n";
    exit;
}

$raw = file_get_contents($sqlFile);
if ($raw === false) {
    http_response_code(500);
    echo "Impossible de lire schema_users.sql.\n";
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
        $pdo->exec($sql);
        if (preg_match('/CREATE TABLE(?: IF NOT EXISTS)?\s+`?(\w+)`?/i', $sql, $m)) {
            echo "OK : table " . $m[1] . "\n";
        } else {
            echo "OK : " . strtok($sql, "\n") . "\n";
        }
    }

    $tables = $pdo->query(
        "SHOW TABLES LIKE 'users'"
    )->fetchAll(PDO::FETCH_COLUMN);

    echo "\nTable users : " . (in_array('users', $tables, true) ? 'oui' : 'non') . "\n";
    echo "Table user_sessions : ";
    $sess = $pdo->query("SHOW TABLES LIKE 'user_sessions'")->fetchAll(PDO::FETCH_COLUMN);
    echo in_array('user_sessions', $sess, true) ? "oui\n" : "non\n";
    echo "\n*** Supprimez install/setup_users_table.php maintenant ***\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo "Erreur : " . $e->getMessage() . "\n";
    if (defined('APP_DEBUG') && APP_DEBUG) {
        echo "\n" . $e->getTraceAsString();
    }
}
