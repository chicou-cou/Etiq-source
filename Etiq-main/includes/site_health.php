<?php
declare(strict_types=1);

require_once __DIR__ . '/admin_maintenance.php';
require_once __DIR__ . '/schema_util.php';

function healthQuotaWarningPercent(): int
{
    if (defined('HEALTH_QUOTA_WARNING_PERCENT')) {
        return max(1, min(99, (int)HEALTH_QUOTA_WARNING_PERCENT));
    }

    return 80;
}

/** @return array<string, mixed> */
function adminSiteHealth(): array
{
    $issues = [];
    $warnings = [];
    $threshold = healthQuotaWarningPercent();

    try {
        getPDO()->query('SELECT 1');
        getUsersPDO()->query('SELECT 1');
    } catch (Throwable $e) {
        $issues[] = [
            'code' => 'database',
            'message' => 'Bases de données inaccessibles : ' . $e->getMessage(),
        ];
    }

    if (!is_dir(UPLOAD_ROOT)) {
        $issues[] = [
            'code' => 'uploads_missing',
            'message' => 'Le dossier uploads/ est absent.',
        ];
    } elseif (!is_writable(UPLOAD_ROOT)) {
        $issues[] = [
            'code' => 'uploads_writable',
            'message' => 'Le dossier uploads/ n\'est pas inscriptible.',
        ];
    }

    $installHtaccess = APP_ROOT . '/install/.htaccess';
    if (!is_file($installHtaccess)) {
        $warnings[] = [
            'code' => 'install_exposed',
            'message' => 'install/.htaccess manquant — les migrations pourraient être accessibles via le web.',
        ];
    }

    $uploadsHtaccess = UPLOAD_ROOT . '/.htaccess';
    if (!is_file($uploadsHtaccess)) {
        $warnings[] = [
            'code' => 'uploads_exposed',
            'message' => 'uploads/.htaccess manquant — vérifiez la protection des fichiers.',
        ];
    }

    if (defined('ALLOW_PUBLIC_REGISTER') && ALLOW_PUBLIC_REGISTER) {
        $warnings[] = [
            'code' => 'public_register',
            'message' => 'Inscription publique activée (ALLOW_PUBLIC_REGISTER).',
        ];
    }

    if (function_exists('appDebug') && appDebug()) {
        $warnings[] = [
            'code' => 'app_debug',
            'message' => 'APP_DEBUG est activé — ne pas utiliser en production.',
        ];
    }

    try {
        if (dbTableColumnExists(getUsersPDO(), 'users', 'admin_password_plain')) {
            $warnings[] = [
                'code' => 'plain_passwords_column',
                'message' => 'Colonne admin_password_plain encore présente — exécutez php install/migrations/migrate_admin_password.php',
            ];
        }
    } catch (Throwable $e) {
        // ignore — BDD déjà signalée plus haut
    }

    if (defined('ALLOW_IP_GEOLOOKUP') && ALLOW_IP_GEOLOOKUP) {
        $warnings[] = [
            'code' => 'ip_geolookup',
            'message' => 'Géolocalisation IP tierce activée (ALLOW_IP_GEOLOOKUP) — envoi d\'adresses à ip-api.com.',
        ];
    }

    $storage = adminStorageSummary();
    $hosting = $storage['hosting'] ?? [];
    $usedPercent = null;
    $totalBytes = (int)($hosting['total_bytes'] ?? 0);
    $usedBytes = (int)($hosting['used_bytes'] ?? 0);

    if ($totalBytes > 0) {
        $usedPercent = round(100 * $usedBytes / $totalBytes, 1);
        if ($usedPercent >= $threshold) {
            $warnings[] = [
                'code' => 'disk_quota',
                'message' => sprintf(
                    'Espace compte à %.1f %% (seuil %d %%).',
                    $usedPercent,
                    $threshold
                ),
                'used_percent' => $usedPercent,
                'threshold_percent' => $threshold,
            ];
        }
    }

    $version = defined('API_VERSION') ? (string)API_VERSION : 'unknown';

    return [
        'ok' => $issues === [],
        'healthy' => $issues === [] && $warnings === [],
        'version' => $version,
        'ping' => $issues === [],
        'issues' => $issues,
        'warnings' => $warnings,
        'storage' => [
            'used_label' => $hosting['used_label'] ?? null,
            'total_label' => $hosting['total_label'] ?? null,
            'free_label' => $hosting['free_label'] ?? null,
            'used_percent' => $usedPercent,
            'quota_threshold_percent' => $threshold,
            'etiq_uploads_label' => $storage['total_label'] ?? null,
        ],
        'checked_at' => date('c'),
    ];
}

/** @return array{exit_code: int, lines: list<string>} */
function formatSiteHealthCliReport(array $health, bool $strictWarnings = false): array
{
    $lines = [];
    $lines[] = '=== Étiq — contrôle de santé ===';
    $lines[] = 'Version API : ' . ($health['version'] ?? '?');
    $lines[] = 'Date : ' . ($health['checked_at'] ?? date('c'));

    $storage = $health['storage'] ?? [];
    if (!empty($storage['used_label'])) {
        $quotaLine = $storage['used_label'];
        if (!empty($storage['total_label'])) {
            $quotaLine .= ' / ' . $storage['total_label'];
        }
        if ($storage['used_percent'] !== null) {
            $quotaLine .= ' (' . $storage['used_percent'] . ' %)';
        }
        $lines[] = 'Espace compte : ' . $quotaLine;
    }
    if (!empty($storage['etiq_uploads_label'])) {
        $lines[] = 'Fichiers Étiq (uploads) : ' . $storage['etiq_uploads_label'];
    }

    foreach ($health['issues'] ?? [] as $issue) {
        $lines[] = '[ERREUR] ' . ($issue['message'] ?? $issue['code'] ?? 'problème');
    }
    foreach ($health['warnings'] ?? [] as $warning) {
        $lines[] = '[ALERTE] ' . ($warning['message'] ?? $warning['code'] ?? 'avertissement');
    }

    if (($health['issues'] ?? []) === [] && ($health['warnings'] ?? []) === []) {
        $lines[] = 'État : OK';
    } elseif (($health['issues'] ?? []) === []) {
        $lines[] = 'État : OK avec alertes';
    } else {
        $lines[] = 'État : EN ERREUR';
    }

    $exitCode = 0;
    if (!empty($health['issues'])) {
        $exitCode = 2;
    } elseif ($strictWarnings && !empty($health['warnings'])) {
        $exitCode = 1;
    }

    return ['exit_code' => $exitCode, 'lines' => $lines];
}
