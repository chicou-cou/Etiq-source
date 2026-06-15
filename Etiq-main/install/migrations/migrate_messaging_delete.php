<?php
declare(strict_types=1);

/**
 * Migration suppression logique messages — exécuter une fois.
 * URL : https://votre-domaine/install/migrations/migrate_messaging_delete.php
 */
$appRoot = dirname(__DIR__, 2);
require_once $appRoot . '/config.php';
require_once $appRoot . '/includes/schema_util.php';

header('Content-Type: text/plain; charset=utf-8');

try {
    runSqlMigrationFile($appRoot . '/install/schemas/schema_messaging_delete.sql');
    echo "OK — colonnes suppression messages pretes.\n";
} catch (Throwable $e) {
    echo 'Erreur : ' . $e->getMessage() . "\n";
    exit(1);
}
