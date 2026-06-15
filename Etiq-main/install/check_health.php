#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Contrôle de santé (BDD, uploads, quota disque) — pour cron / surveillance.
 *
 *   php install/check_health.php
 *   php install/check_health.php --strict   # code 1 si alertes (quota, debug…)
 *   php install/check_health.php --json
 */

require_once __DIR__ . '/cli_bootstrap.php';

$argv = $argv ?? [];
$asJson = in_array('--json', $argv, true);
$strict = in_array('--strict', $argv, true);

require_once APP_ROOT . '/includes/site_health.php';

try {
    $health = adminSiteHealth();
} catch (Throwable $e) {
    fwrite(STDERR, 'Erreur : ' . $e->getMessage() . "\n");
    exit(1);
}

$report = formatSiteHealthCliReport($health, $strict);

if ($asJson) {
    echo json_encode($health, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
} else {
    foreach ($report['lines'] as $line) {
        echo $line . "\n";
    }
}

exit($report['exit_code']);
