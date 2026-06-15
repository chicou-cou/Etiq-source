<?php
declare(strict_types=1);

/**
 * Migration chat par modèle — exécuter une fois.
 * URL : https://votre-domaine/install/migrations/migrate_template_chat.php
 */
$appRoot = dirname(__DIR__, 2);
require_once $appRoot . '/config.php';
require_once $appRoot . '/includes/schema_util.php';

header('Content-Type: text/plain; charset=utf-8');

try {
    runSqlMigrationFile($appRoot . '/install/schemas/schema_template_chat.sql');
    echo "OK — table template_chat_messages prete.\n";
} catch (Throwable $e) {
    echo 'Erreur : ' . $e->getMessage() . "\n";
    exit(1);
}
