<?php
declare(strict_types=1);

/**
 * Bootstrap commun pour les scripts CLI (tests, santé).
 * Usage interne — ne pas exposer via le web.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Ce script doit être exécuté en ligne de commande (CLI).\n");
    exit(1);
}

define('CLI_MODE', true);

$appRoot = dirname(__DIR__);
if (!is_file($appRoot . '/config.php')) {
    fwrite(STDERR, "config.php introuvable. Copiez config.example.php en config.php.\n");
    exit(1);
}

require_once $appRoot . '/config.php';
require_once APP_ROOT . '/includes/security.php';

/** Garder synchronisé avec la constante API_VERSION dans api.php */
if (!defined('API_VERSION')) {
    define('API_VERSION', '2026-06-04-v4');
}

function bootstrapCliAdminSession(): void
{
    bootstrapUserSession();

    $stmt = getUsersPDO()->query(
        'SELECT id, username, display_name, is_admin
         FROM users
         WHERE is_admin = 1 AND is_active = 1
         ORDER BY id ASC
         LIMIT 1'
    );
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new RuntimeException('Aucun compte administrateur actif en base.');
    }

    $_SESSION[USER_SESSION_KEY] = (int)$row['id'];
    $_SESSION[USER_SESSION_NAME_KEY] = (string)$row['username'];
    $_SESSION[USER_SESSION_ADMIN_KEY] = true;
}

/** @return list<string> */
function formatSiteTestsCliReport(array $result): array
{
    $lines = [];
    $summary = $result['summary'] ?? [];
    $lines[] = '=== Étiq — tests du site ===';
    $lines[] = 'Version API : ' . ($result['version'] ?? '?');
    $lines[] = sprintf(
        'Résumé : %d pass, %d fail, %d skip (%d ms)',
        (int)($summary['passed'] ?? 0),
        (int)($summary['failed'] ?? 0),
        (int)($summary['skipped'] ?? 0),
        (int)($result['duration_ms'] ?? 0)
    );
    $lines[] = '';

    foreach ($result['tests'] ?? [] as $test) {
        $status = (string)($test['status'] ?? '?');
        $icon = $status === 'pass' ? '✓' : ($status === 'fail' ? '✗' : '○');
        $label = (string)($test['label'] ?? $test['id'] ?? '?');
        $message = (string)($test['message'] ?? '');
        $ms = (int)($test['ms'] ?? 0);
        $lines[] = sprintf('%s %s — %s (%d ms)', $icon, $label, $message, $ms);
    }

    $lines[] = '';
    $lines[] = !empty($result['ok']) ? 'Résultat global : OK' : 'Résultat global : ÉCHEC';

    return $lines;
}
