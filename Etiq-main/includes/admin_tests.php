<?php
declare(strict_types=1);

/**
 * Suite de tests admin (smoke tests) — inclus depuis api.php
 */

function adminRunSiteTests(): array
{
    requireAdminAuth();

    return adminRunSiteTestsCore();
}

function adminRunSiteTestsCore(): array
{
    require_once __DIR__ . '/admin_maintenance.php';
    require_once __DIR__ . '/site_health.php';

    $started = microtime(true);
    $tests = [];
    $cleanupProjectIds = [];

    $run = static function (string $id, string $label, callable $fn) use (&$tests): void {
        $t0 = microtime(true);
        try {
            $detail = $fn();
            $msg = is_string($detail) ? $detail : 'OK';
            $tests[] = [
                'id' => $id,
                'label' => $label,
                'status' => 'pass',
                'message' => $msg,
                'ms' => (int)round((microtime(true) - $t0) * 1000),
            ];
        } catch (Throwable $e) {
            $tests[] = [
                'id' => $id,
                'label' => $label,
                'status' => 'fail',
                'message' => $e->getMessage(),
                'ms' => (int)round((microtime(true) - $t0) * 1000),
            ];
        }
    };

    $skip = static function (string $id, string $label, string $reason) use (&$tests): void {
        $tests[] = [
            'id' => $id,
            'label' => $label,
            'status' => 'skip',
            'message' => $reason,
            'ms' => 0,
        ];
    };

    // --- Infrastructure ---

    $run('auth', 'Session administrateur', static function (): string {
        if (!isCurrentUserAdmin()) {
            throw new RuntimeException('Compte non administrateur.');
        }

        return 'Connecté en tant que ' . (string)($_SESSION[USER_SESSION_NAME_KEY] ?? '?');
    });

    $run('db_projects', 'Base données projets (truc_etique)', static function (): string {
        getPDO()->query('SELECT 1');

        return 'Requête SELECT 1 réussie';
    });

    $run('db_users', 'Base données utilisateurs (truc_top)', static function (): string {
        getUsersPDO()->query('SELECT 1');

        return 'Requête SELECT 1 réussie';
    });

    $run('tracking', 'Suivi connexions (IP / appareils)', static function (): string {
        return userTrackingAvailable()
            ? 'Tables et colonnes de suivi présentes'
            : 'Non migré — exécutez install/migrations/migrate_user_tracking.php (connexion OK sans suivi)';
    });

    $run('uploads', 'Dossier uploads inscriptible', static function (): string {
        if (!is_dir(UPLOAD_ROOT) && !mkdir(UPLOAD_ROOT, 0755, true) && !is_dir(UPLOAD_ROOT)) {
            throw new RuntimeException('Impossible de créer uploads/');
        }
        if (!is_writable(UPLOAD_ROOT)) {
            throw new RuntimeException('uploads/ non inscriptible');
        }

        return 'uploads/ accessible en écriture';
    });

    $run('security_htaccess', 'Protections .htaccess (install, uploads, includes)', static function (): string {
        $required = [
            'includes/.htaccess',
            'install/.htaccess',
            'install/schemas/.htaccess',
            'uploads/.htaccess',
        ];
        $missing = array_filter($required, static fn (string $rel): bool => !is_file(APP_ROOT . '/' . $rel));
        if ($missing !== []) {
            throw new RuntimeException('Manquant : ' . implode(', ', $missing));
        }

        return count($required) . ' fichier(s) de protection présents';
    });

    $run('security_register', 'Inscription publique désactivée par défaut', static function (): string {
        return publicRegistrationAllowed()
            ? 'ATTENTION — ALLOW_PUBLIC_REGISTER=true (ouvert)'
            : 'Fermée (ALLOW_PUBLIC_REGISTER=false)';
    });

    $run('security_csrf', 'Jeton CSRF session', static function (): string {
        $token = csrfToken();
        if (strlen($token) < 32) {
            throw new RuntimeException('Jeton CSRF absent ou trop court');
        }

        return 'CSRF actif (' . strlen($token) . ' car.)';
    });

    $run('security_file_urls', 'URLs fichiers via API authentifiée', static function (): string {
        $url = fileUrl('projects/1/templates/' . str_repeat('a', 32) . '.pdf', 1);
        if (!str_contains($url, 'action=project_file') || !str_contains($url, 'project_id=1')) {
            throw new RuntimeException('fileUrl() invalide : ' . $url);
        }

        return 'project_file OK';
    });

    $run('security_password_policy', 'Politique mot de passe renforcée', static function (): string {
        $min = defined('PASSWORD_MIN_LENGTH') ? (int)PASSWORD_MIN_LENGTH : 10;
        if ($min < 10) {
            throw new RuntimeException('PASSWORD_MIN_LENGTH doit être >= 10');
        }

        return 'Min. ' . $min . ' car., lettre + chiffre (nouveaux MDP uniquement)';
    });

    $run('security_no_plain_passwords', 'Pas de stockage MDP en clair', static function (): string {
        if (dbTableColumnExists(getUsersPDO(), 'users', 'admin_password_plain')) {
            throw new RuntimeException(
                'Colonne admin_password_plain présente — exécutez php install/migrations/migrate_admin_password.php'
            );
        }

        return 'Colonne admin_password_plain absente';
    });

    $run('security_ip_geoloc', 'Géoloc IP tierce désactivée par défaut', static function (): string {
        if (defined('ALLOW_IP_GEOLOOKUP') && ALLOW_IP_GEOLOOKUP) {
            return 'ALLOW_IP_GEOLOOKUP=true (ip-api.com)';
        }

        return 'ALLOW_IP_GEOLOOKUP désactivé (défaut)';
    });

    $run('security_audit_log', 'Journal audit admin', static function (): string {
        if (!adminAuditAvailable() && !tryInstallAdminAuditTable()) {
            return 'Table absente — sera créée au premier log admin';
        }

        return 'Table admin_audit_log OK';
    });

    $run('php_limits', 'Limites PHP upload', static function (): string {
        return sprintf(
            'upload_max=%s, post_max=%s, max_time=%ss',
            ini_get('upload_max_filesize') ?: '?',
            ini_get('post_max_size') ?: '?',
            ini_get('max_execution_time') ?: '?'
        );
    });

    $run('hosting_quota', 'Quota disque hébergement', static function (): string {
        $hosting = adminHostingDiskStats();

        return sprintf(
            'mode=%s · utilisé=%s · total=%s',
            (string)($hosting['mode'] ?? '?'),
            (string)($hosting['used_label'] ?? '?'),
            (string)($hosting['total_label'] ?? 'non configuré')
        );
    });

    $run('site_health', 'Contrôle de santé (BDD + uploads)', static function (): string {
        $health = adminSiteHealth();
        if (empty($health['ping'])) {
            $messages = array_map(
                static fn (array $i): string => (string)($i['message'] ?? $i['code'] ?? '?'),
                $health['issues'] ?? []
            );
            throw new RuntimeException(implode(' ; ', $messages) ?: 'Ping échoué');
        }
        $warnCount = count($health['warnings'] ?? []);

        return $warnCount > 0
            ? 'OK avec ' . $warnCount . ' alerte(s)'
            : 'OK — aucune alerte';
    });

    $run('upload_copy_debug', 'Fallback copy() upload réservé au debug', static function (): string {
        return appDebug()
            ? 'APP_DEBUG actif — copy() autorisé pour les tests'
            : 'copy() désactivé en production (APP_DEBUG=false)';
    });

    $run('cli_scripts', 'Scripts CLI maintenance', static function (): string {
        foreach (['install/run_tests.php', 'install/check_health.php', 'install/cli_bootstrap.php'] as $script) {
            if (!is_file(APP_ROOT . '/' . $script)) {
                throw new RuntimeException($script . ' introuvable');
            }
        }

        return 'run_tests.php et check_health.php présents';
    });

    // --- Fichiers statiques ---

    $run('frontend', 'Interface principale (index.html)', static function (): string {
        foreach (['index.html', 'assets/js/app.js', 'assets/css/styles.css'] as $file) {
            if (!is_file(APP_ROOT . '/' . $file)) {
                throw new RuntimeException($file . ' introuvable');
            }
        }

        return 'Fichiers statiques présents';
    });

    $run('admin_ui', 'Interface admin (admin.html)', static function (): string {
        foreach (['admin.html', 'assets/js/admin.js', 'assets/css/admin.css'] as $file) {
            if (!is_file(APP_ROOT . '/' . $file)) {
                throw new RuntimeException($file . ' introuvable');
            }
        }

        return 'Panneau admin présent';
    });

    $run('client_libs', 'Bibliothèques client (PDF / codes-barres)', static function (): string {
        $libs = [
            'lib/pdf.min.js',
            'lib/pdf-lib.min.js',
            'lib/JsBarcode.all.min.js',
        ];
        $missing = array_filter($libs, static fn (string $f): bool => !is_file(APP_ROOT . '/' . $f));

        if ($missing !== []) {
            throw new RuntimeException('Manquant : ' . implode(', ', $missing));
        }

        return count($libs) . ' bibliothèque(s) trouvée(s)';
    });

    // --- API lecture (admin) ---

    $run('list_projects', 'Liste des projets (API)', static function (): string {
        return count(listProjects()) . ' projet(s) visibles';
    });

    $run('admin_users', 'Liste utilisateurs (admin)', static function (): string {
        return count(listAdminUsers()) . ' compte(s)';
    });

    $run('admin_projects', 'Liste projets (admin)', static function (): string {
        return count(listAdminProjects()) . ' projet(s)';
    });

    $run('maintenance_overview', 'Maintenance — vue d’ensemble', static function (): string {
        $overview = adminMaintenanceOverview();
        $storage = $overview['storage'] ?? [];
        $inactive = $overview['inactive'] ?? [];

        return sprintf(
            '%d projet(s) · %s uploads · %d compte(s) inactif(s)',
            (int)($storage['project_count'] ?? 0),
            (string)($storage['total_label'] ?? '?'),
            (int)($inactive['total'] ?? 0)
        );
    });

    $run('maintenance_storage', 'Maintenance — stockage par projet', static function (): string {
        $summary = adminStorageSummary();
        $projects = adminStorageByProject();

        return sprintf(
            '%d projet(s) listé(s) · %d sans propriétaire · %d orphelin(s)',
            count($projects),
            (int)($summary['ownerless_project_count'] ?? 0),
            (int)($summary['orphan_count'] ?? 0)
        );
    });

    $run('maintenance_inactive', 'Maintenance — comptes inactifs', static function (): string {
        $list = adminListInactiveUsers(90, 'all');

        return count($list) . ' compte(s) sur 90 jours';
    });

    $run('maintenance_messages', 'Maintenance — résumé messagerie', static function (): string {
        $msg = adminMessagesSummary();
        $tpl = $msg['template_chat'] ?? [];
        $leg = $msg['legacy_chat'] ?? [];

        return sprintf(
            'chat modèles=%s (%d fils) · legacy=%s (%d conv.)',
            !empty($tpl['enabled']) ? 'actif' : 'off',
            (int)($tpl['thread_count'] ?? 0),
            !empty($leg['enabled']) ? 'actif' : 'off',
            (int)($leg['conversation_count'] ?? 0)
        );
    });

    // --- Fonctionnalités optionnelles (lecture seule) ---

    if (projectSharingAvailable()) {
        $run('project_sharing', 'Partage de projets', static function (): string {
            $groups = adminListProjectGroups();

            return sprintf(
                '%d groupe(s) · %d invitation(s) en attente',
                count($groups['groups'] ?? []),
                (int)($groups['invitations_summary']['pending'] ?? 0)
            );
        });
    } else {
        $skip('project_sharing', 'Partage de projets', 'Tables project_members / project_invitations absentes');
    }

    if (templateChatAvailable()) {
        $run('template_chat_tables', 'Discussion par modèle PDF', static function (): string {
            $threads = adminListTemplateChatThreads(20);

            return count($threads) . ' fil(s) de discussion';
        });
    } else {
        $skip('template_chat_tables', 'Discussion par modèle PDF', 'Table template_chat_messages absente — install/migrations/migrate_template_chat.php');
    }

    if (function_exists('messagingAvailable') && messagingAvailable()) {
        $run('messaging_legacy', 'Messagerie 1:1 (legacy)', static function (): string {
            $data = adminListConversations();

            return count($data['conversations'] ?? []) . ' conversation(s)';
        });
    } else {
        $skip('messaging_legacy', 'Messagerie 1:1 (legacy)', 'Tables de messagerie absentes (optionnel)');
    }

    $run('user_activity', 'API activité utilisateur', static function (): string {
        $data = getAdminUserActivity(getCurrentUserId());

        return ($data['tracking_enabled'] ?? false)
            ? 'Historique et sessions disponibles'
            : ($data['message'] ?? 'Suivi non actif');
    });

    // --- Parcours projet temporaire ---

    $testProjectName = '__test_admin_' . gmdate('Ymd_His') . '__';
    $testProjectId = null;
    $testDuplicateId = null;
    $testTemplateId = null;
    $testCsvId = null;
    $testFontId = null;
    $testChatMessageId = null;
    $testSecondMemberId = null;
    $ownerId = getCurrentUserId();

    $run('create_project', 'Création projet test', static function () use (
        &$testProjectId,
        &$cleanupProjectIds,
        $testProjectName,
        $ownerId
    ): string {
        $project = adminCreateProject($testProjectName, $ownerId);
        $testProjectId = (int)$project['id'];
        $cleanupProjectIds[] = $testProjectId;

        return 'Projet #' . $testProjectId;
    });

    $run('upload_csv', 'Import CSV test', static function () use (&$testProjectId, &$testCsvId): string {
        if (!$testProjectId) {
            throw new RuntimeException('Projet test manquant.');
        }
        $csv = adminTestMakeUploadFile(
            'test_etiq.csv',
            "nom,prix\nProduit A,9.99\n",
            'text/csv'
        );
        try {
            $rec = adminTestUploadCsv($testProjectId, $csv, [
                'headers_json' => json_encode(['nom', 'prix'], JSON_UNESCAPED_UNICODE),
                'row_count' => 1,
                'delimiter' => ',',
            ]);
            $testCsvId = (int)$rec['id'];

            return 'CSV #' . $testCsvId . ' · ' . (int)$rec['row_count'] . ' ligne(s)';
        } finally {
            adminTestRemoveUploadFile($csv);
        }
    });

    $run('read_csv', 'Lecture contenu CSV', static function () use (&$testProjectId, &$testCsvId): string {
        if (!$testProjectId || !$testCsvId) {
            throw new RuntimeException('CSV test manquant.');
        }
        $data = readCsvImportContent($testProjectId, $testCsvId);
        $content = (string)($data['content'] ?? '');
        if ($content === '' || !str_contains($content, 'Produit A')) {
            throw new RuntimeException('Fichier CSV illisible ou vide sur le disque.');
        }

        $rows = (int)($data['row_count'] ?? 0);
        if ($rows < 1) {
            $rows = max(1, substr_count(trim($content), "\n"));
        }

        return $rows . ' ligne(s) lue(s)';
    });

    $run('upload_pdf', 'Import modèle PDF test', static function () use (&$testProjectId, &$testTemplateId): string {
        if (!$testProjectId) {
            throw new RuntimeException('Projet test manquant.');
        }
        $pdf = adminTestMakeUploadFile(
            'test_etiq.pdf',
            "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n",
            'application/pdf'
        );
        try {
            $rec = uploadTemplate($testProjectId, $pdf);
            $testTemplateId = (int)$rec['id'];

            return 'Modèle #' . $testTemplateId;
        } finally {
            adminTestRemoveUploadFile($pdf);
        }
    });

    $run('upload_font', 'Import police test', static function () use (&$testProjectId, &$testFontId): string {
        if (!$testProjectId) {
            throw new RuntimeException('Projet test manquant.');
        }
        $font = adminTestMakeUploadFile(
            'test_font.ttf',
            "\0\x01\x00\x00test",
            'font/ttf'
        );
        try {
            $rec = uploadFont($testProjectId, $font);
            $testFontId = (int)$rec['id'];

            return 'Police #' . $testFontId;
        } finally {
            adminTestRemoveUploadFile($font);
        }
    });

    $run('list_files', 'Lecture CSV, modèles et polices', static function () use (&$testProjectId): string {
        if (!$testProjectId) {
            throw new RuntimeException('Projet test manquant.');
        }

        return sprintf(
            '%d CSV · %d modèle(s) · %d police(s)',
            count(listCsvImports($testProjectId)),
            count(listTemplates($testProjectId)),
            count(listFonts($testProjectId))
        );
    });

    $run('settings', 'Réglages projet (lastCsv)', static function () use (&$testProjectId): string {
        if (!$testProjectId) {
            throw new RuntimeException('Projet test manquant.');
        }
        $value = [
            'headers' => ['nom', 'prix'],
            'rows' => [['Produit A', '9.99']],
            'fileName' => 'test_etiq.csv',
        ];
        setSetting($testProjectId, 'lastCsv', $value);
        $read = getSetting($testProjectId, 'lastCsv');
        if (!is_array($read) || ($read['fileName'] ?? '') !== 'test_etiq.csv') {
            throw new RuntimeException('Lecture lastCsv incorrecte.');
        }

        return 'Écriture / lecture OK';
    });

    $run('calibration', 'Sauvegarde calibration PDF', static function () use (&$testProjectId, &$testTemplateId): string {
        if (!$testProjectId || !$testTemplateId) {
            throw new RuntimeException('Projet ou modèle test manquant.');
        }
        saveCalibration($testProjectId, $testTemplateId, [
            'zones' => [
                ['col' => 'nom', 'x' => 0.1, 'y' => 0.1, 'w' => 0.3, 'h' => 0.1, 'type' => 'text'],
            ],
        ]);
        $tpl = getTemplate($testProjectId, $testTemplateId);
        $zones = $tpl['calibration']['zones'] ?? [];

        return count($zones) . ' zone(s) enregistrée(s)';
    });

    $run('duplicate_project', 'Duplication projet (+ chat si partagé)', static function () use (
        &$testProjectId,
        &$testDuplicateId,
        &$cleanupProjectIds,
        $ownerId
    ): string {
        if (!$testProjectId) {
            throw new RuntimeException('Projet test manquant.');
        }
        if (projectSharingAvailable()) {
            $otherId = adminTestFindOtherUserId($ownerId);
            if ($otherId !== null) {
                adminTestAddProjectMember($testProjectId, $otherId, 'viewer');
            }
        }
        $dup = duplicateProject($testProjectId, '__test_admin_dup__');
        $testDuplicateId = (int)$dup['id'];
        $cleanupProjectIds[] = $testDuplicateId;
        $tplCount = count(listTemplates($testDuplicateId));
        $chatLine = !empty($dup['chat_enabled'])
            ? sprintf(
                ' · chat actif (%d membres, %d fil(s))',
                (int)($dup['member_count'] ?? 0),
                (int)($dup['seeded_chat_threads'] ?? 0) + (int)($dup['copied_chat_messages'] ?? 0)
            )
            : ' · chat inactif (1 seul membre)';

        return 'Copie #' . $testDuplicateId . ' · ' . $tplCount . ' modèle(s)' . $chatLine;
    });

    $run('rename_project', 'Renommage projet', static function () use (&$testProjectId): string {
        if (!$testProjectId) {
            throw new RuntimeException('Projet test manquant.');
        }
        $newName = '__test_admin_renomme__';
        adminUpdateProject($testProjectId, ['name' => $newName]);

        return 'Nom → ' . $newName;
    });

    $run('change_owner', 'Changement propriétaire (null puis restauration)', static function () use (
        &$testProjectId,
        $ownerId
    ): string {
        if (!$testProjectId) {
            throw new RuntimeException('Projet test manquant.');
        }
        $before = adminCountOwnerlessProjects();
        adminUpdateProject($testProjectId, ['owner_user_id' => null]);
        $afterNull = adminCountOwnerlessProjects();
        if ($afterNull < $before + 1) {
            throw new RuntimeException('Compteur projets sans propriétaire incorrect après retrait.');
        }
        adminUpdateProject($testProjectId, ['owner_user_id' => $ownerId]);

        return 'Propriétaire retiré puis réattribué';
    });

    if (projectSharingAvailable()) {
        $run('project_members', 'Membres du projet test', static function () use (
            &$testProjectId,
            &$testSecondMemberId,
            $ownerId
        ): string {
            if (!$testProjectId) {
                throw new RuntimeException('Projet test manquant.');
            }
            $otherId = adminTestFindOtherUserId($ownerId);
            if ($otherId === null) {
                throw new RuntimeException('Aucun autre utilisateur actif pour tester le partage.');
            }
            adminTestAddProjectMember($testProjectId, $otherId, 'viewer');
            $testSecondMemberId = $otherId;
            $members = listProjectMembers($testProjectId);
            $results = searchUsersForInvite('a', $testProjectId);

            return count($members) . ' membre(s) · recherche invite : ' . count($results) . ' résultat(s)';
        });
    } else {
        $skip('project_members', 'Membres du projet test', 'Partage non activé');
    }

    if (
        projectSharingAvailable()
        && templateChatAvailable()
        && $testProjectId
        && $testTemplateId
    ) {
        $run('template_chat_flow', 'Discussion par modèle (envoi / liste / suppression)', static function () use (
            &$testProjectId,
            &$testTemplateId,
            &$testChatMessageId,
            &$testSecondMemberId,
            $ownerId
        ): string {
            if ($testSecondMemberId === null) {
                $otherId = adminTestFindOtherUserId($ownerId);
                if ($otherId === null) {
                    throw new RuntimeException('Deuxième membre requis pour le chat par modèle.');
                }
                adminTestAddProjectMember($testProjectId, $otherId, 'viewer');
                $testSecondMemberId = $otherId;
            }
            if (!templateChatEnabledForProject($testProjectId)) {
                throw new RuntimeException('Chat non activé (2 membres requis).');
            }

            $sent = sendTemplateChatMessage($testProjectId, $testTemplateId, '__test message__');
            $testChatMessageId = (int)($sent['message']['id'] ?? 0);
            if ($testChatMessageId <= 0) {
                throw new RuntimeException('Message non créé.');
            }

            $listed = listTemplateChatMessages($testProjectId, $testTemplateId);
            $adminListed = adminGetTemplateChatMessages($testProjectId, $testTemplateId, 10);

            deleteTemplateChatMessage($testProjectId, $testTemplateId, $testChatMessageId);
            $testChatMessageId = null;

            return count($listed) . ' message(s) · admin : ' . count($adminListed) . ' lu(s)';
        });
    } else {
        $reason = !projectSharingAvailable()
            ? 'Partage requis (≥ 2 membres)'
            : (!templateChatAvailable()
                ? 'Migration template_chat requise'
                : 'Projet ou modèle test manquant');
        $skip('template_chat_flow', 'Discussion par modèle (envoi / liste / suppression)', $reason);
    }

    $run('delete_font', 'Suppression police test', static function () use (&$testProjectId, &$testFontId): string {
        if (!$testProjectId || !$testFontId) {
            throw new RuntimeException('Police test manquante.');
        }
        deleteFont($testProjectId, $testFontId);
        $testFontId = null;

        return 'Police supprimée';
    });

    $run('delete_csv', 'Suppression CSV test', static function () use (&$testProjectId, &$testCsvId): string {
        if (!$testProjectId || !$testCsvId) {
            throw new RuntimeException('CSV test manquant.');
        }
        deleteCsv($testProjectId, $testCsvId);
        $testCsvId = null;

        return 'CSV supprimé';
    });

    $run('delete_template', 'Suppression modèle PDF test', static function () use (&$testProjectId, &$testTemplateId): string {
        if (!$testProjectId || !$testTemplateId) {
            throw new RuntimeException('Modèle test manquant.');
        }
        deleteTemplate($testProjectId, $testTemplateId);
        $testTemplateId = null;

        return 'Modèle supprimé';
    });

    $run('cleanup_duplicate', 'Suppression copie projet test', static function () use (&$testDuplicateId, &$cleanupProjectIds): string {
        if (!$testDuplicateId) {
            return 'Aucune copie à supprimer';
        }
        adminDeleteProject($testDuplicateId);
        $cleanupProjectIds = array_values(array_filter(
            $cleanupProjectIds,
            static fn (int $id): bool => $id !== $testDuplicateId
        ));
        $testDuplicateId = null;

        return 'Copie supprimée';
    });

    $run('cleanup', 'Suppression projet test', static function () use (&$testProjectId, &$cleanupProjectIds): string {
        if (!$testProjectId) {
            return 'Rien à nettoyer';
        }
        adminDeleteProject($testProjectId);
        $cleanupProjectIds = array_values(array_filter(
            $cleanupProjectIds,
            static fn (int $id): bool => $id !== $testProjectId
        ));
        $testProjectId = null;

        return 'Projet test supprimé';
    });

    foreach (array_unique($cleanupProjectIds) as $orphanId) {
        try {
            adminDeleteProject((int)$orphanId);
        } catch (Throwable $e) {
            $tests[] = [
                'id' => 'cleanup_fallback_' . $orphanId,
                'label' => 'Nettoyage projet test (secours #' . $orphanId . ')',
                'status' => 'fail',
                'message' => $e->getMessage(),
                'ms' => 0,
            ];
        }
    }

    $passed = count(array_filter($tests, static fn (array $t): bool => $t['status'] === 'pass'));
    $failed = count(array_filter($tests, static fn (array $t): bool => $t['status'] === 'fail'));
    $skipped = count(array_filter($tests, static fn (array $t): bool => $t['status'] === 'skip'));

    return [
        'ok' => $failed === 0,
        'version' => API_VERSION,
        'summary' => [
            'total' => count($tests),
            'passed' => $passed,
            'failed' => $failed,
            'skipped' => $skipped,
        ],
        'duration_ms' => (int)round((microtime(true) - $started) * 1000),
        'tests' => $tests,
    ];
}

function adminTestFindOtherUserId(int $excludeId): ?int
{
    foreach (listAdminUsers() as $user) {
        $id = (int)($user['id'] ?? 0);
        if ($id > 0 && $id !== $excludeId && !empty($user['is_active'])) {
            return $id;
        }
    }

    return null;
}

function adminTestAddProjectMember(int $projectId, int $userId, string $role = 'viewer'): void
{
    ensureProjectRolesSchema();
    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'INSERT INTO project_members (project_id, user_id, role)
         VALUES (:pid, :uid, :role)
         ON DUPLICATE KEY UPDATE role = VALUES(role)'
    );
    $stmt->execute([
        'pid' => $projectId,
        'uid' => $userId,
        'role' => normalizeMemberRole($role),
    ]);
}

/** @param array{headers_json?: string, row_count?: int, delimiter?: string} $meta */
function adminTestUploadCsv(int $projectId, array $file, array $meta = []): array
{
    $backup = [
        'headers_json' => $_POST['headers_json'] ?? null,
        'row_count' => $_POST['row_count'] ?? null,
        'delimiter' => $_POST['delimiter'] ?? null,
    ];

    if (array_key_exists('headers_json', $meta)) {
        $_POST['headers_json'] = $meta['headers_json'];
    }
    if (array_key_exists('row_count', $meta)) {
        $_POST['row_count'] = (string)(int)$meta['row_count'];
    }
    if (array_key_exists('delimiter', $meta)) {
        $_POST['delimiter'] = $meta['delimiter'];
    }

    try {
        return uploadCsv($projectId, $file);
    } finally {
        foreach ($backup as $key => $value) {
            if ($value === null) {
                unset($_POST[$key]);
            } else {
                $_POST[$key] = $value;
            }
        }
    }
}

function adminTestMakeUploadFile(string $name, string $content, string $mime): array
{
    $tmp = tempnam(sys_get_temp_dir(), 'etiq_');
    if ($tmp === false) {
        throw new RuntimeException('Impossible de créer un fichier temporaire.');
    }
    $path = $tmp . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $name);
    rename($tmp, $path);
    if (file_put_contents($path, $content) === false) {
        throw new RuntimeException('Écriture fichier temporaire impossible.');
    }

    return [
        'name' => $name,
        'type' => $mime,
        'tmp_name' => $path,
        'error' => UPLOAD_ERR_OK,
        'size' => strlen($content),
        '_etiq_temp' => true,
    ];
}

function adminTestRemoveUploadFile(array $file): void
{
    if (!empty($file['_etiq_temp']) && !empty($file['tmp_name']) && is_file($file['tmp_name'])) {
        @unlink($file['tmp_name']);
    }
}
