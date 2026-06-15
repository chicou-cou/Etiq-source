<?php
declare(strict_types=1);

/**
 * Migration messagerie 1:1 — exécuter une fois si modération admin utilisée.
 * URL : https://votre-domaine/install/migrations/migrate_messaging.php
 */
$appRoot = dirname(__DIR__, 2);
require_once $appRoot . '/config.php';
require_once $appRoot . '/includes/schema_util.php';

header('Content-Type: text/plain; charset=utf-8');

try {
    runSqlMigrationFile($appRoot . '/install/schemas/schema_messaging.sql');
    echo "OK — tables messagerie pretes.\n";
} catch (Throwable $e) {
    echo 'Erreur : ' . $e->getMessage() . "\n";
    exit(1);
}
