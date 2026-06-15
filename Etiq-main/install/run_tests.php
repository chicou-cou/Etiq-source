#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Lance la suite de tests admin en CLI (SSH / cron Alwaysdata).
 *
 *   php install/run_tests.php
 *   php install/run_tests.php --json
 */

require_once __DIR__ . '/cli_bootstrap.php';

$asJson = in_array('--json', $argv ?? [], true);

try {
    bootstrapCliAdminSession();
    require_once APP_ROOT . '/includes/admin_tests.php';
    $result = adminRunSiteTestsCore();
} catch (Throwable $e) {
    fwrite(STDERR, 'Erreur : ' . $e->getMessage() . "\n");
    exit(1);
}

if ($asJson) {
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
} else {
    foreach (formatSiteTestsCliReport($result) as $line) {
        echo $line . "\n";
    }
}

exit(!empty($result['ok']) ? 0 : 1);
