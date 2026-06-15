<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/admin_audit.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

bootstrapUserSession();

if ($action === 'project_file') {
    sendSecurityHeaders();
    serveProjectFile();
}

header('Content-Type: application/json; charset=utf-8');
sendSecurityHeaders();
enforceCsrfForApiAction($action);

const API_VERSION = '2026-06-04-v4';

try {
    switch ($action) {
        case 'auth_status':
            $payload = [
                'authenticated' => isUserAuthenticated(),
                'user' => currentUserPayload(),
                'registration_enabled' => publicRegistrationAllowed(),
                'csrf_token' => csrfToken(),
            ];
            if (isUserAuthenticated()) {
                $payload['sharing_enabled'] = projectSharingAvailable();
                $payload['pending_invitations'] = countPendingInvitations();
            }
            jsonResponse($payload);
            break;

        case 'login':
            $input = readJsonInput();
            $username = (string)($input['username'] ?? '');
            $password = (string)($input['password'] ?? '');
            if ($password === '') {
                fail('Mot de passe obligatoire.', 422);
            }
            jsonResponse([
                'ok' => true,
                'user' => loginUser($username, $password),
                'csrf_token' => csrfToken(),
            ]);
            break;

        case 'register':
            $input = readJsonInput();
            $username = (string)($input['username'] ?? '');
            $password = (string)($input['password'] ?? '');
            if ($password === '') {
                fail('Mot de passe obligatoire.', 422);
            }
            jsonResponse([
                'ok' => true,
                'user' => registerUser($username, $password),
                'csrf_token' => csrfToken(),
            ]);
            break;

        case 'logout':
            logoutUser();
            jsonResponse(['ok' => true]);
            break;

        case 'update_profile':
            requireUserAuth();
            $input = readJsonInput();
            jsonResponse([
                'ok' => true,
                'user' => updateUserProfile(
                    getCurrentUserId(),
                    (string)($input['display_name'] ?? '')
                ),
            ]);
            break;

        case 'change_password':
            requireUserAuth();
            $input = readJsonInput();
            $currentPassword = (string)($input['current_password'] ?? '');
            $newPassword = (string)($input['new_password'] ?? '');
            if ($newPassword === '') {
                fail('Nouveau mot de passe obligatoire.', 422);
            }
            changeUserPassword(getCurrentUserId(), $currentPassword, $newPassword);
            jsonResponse(['ok' => true]);
            break;

        case 'admin_users':
            requireAdminAuth();
            jsonResponse(['users' => listAdminUsers()]);
            break;

        case 'admin_projects':
            requireAdminAuth();
            jsonResponse(['projects' => listAdminProjects()]);
            break;

        case 'admin_update_user':
            requireAdminAuth();
            $input = readJsonInput();
            $userId = (int)($input['user_id'] ?? 0);
            if ($userId <= 0) {
                fail('Utilisateur invalide.', 422);
            }
            jsonResponse([
                'user' => adminUpdateUser($userId, $input),
            ]);
            break;

        case 'admin_create_user':
            requireAdminAuth();
            $input = readJsonInput();
            jsonResponse(['user' => adminCreateUser($input)]);
            break;

        case 'admin_delete_user':
            requireAdminAuth();
            $input = readJsonInput();
            $userId = (int)($input['user_id'] ?? 0);
            if ($userId <= 0) {
                fail('Utilisateur invalide.', 422);
            }
            adminDeleteUser($userId, !empty($input['delete_projects']));
            jsonResponse(['ok' => true]);
            break;

        case 'admin_import_user_passwords':
            requireAdminAuth();
            $input = readJsonInput();
            $rows = $input['entries'] ?? $input['rows'] ?? null;
            if (!is_array($rows) || $rows === []) {
                fail('Liste de comptes invalide.', 422);
            }
            jsonResponse(adminImportUserPasswords($rows));
            break;

        case 'admin_reset_unknown_passwords':
            requireAdminAuth();
            $input = readJsonInput();
            jsonResponse([
                'reset' => adminResetUnknownPasswords(!empty($input['random'])),
            ]);
            break;

        case 'admin_create_project':
            requireAdminAuth();
            $input = readJsonInput();
            $name = normalizeProjectName((string)($input['name'] ?? ''));
            $ownerId = isset($input['owner_user_id']) && $input['owner_user_id'] !== ''
                ? (int)$input['owner_user_id']
                : null;
            jsonResponse(['project' => adminCreateProject($name, $ownerId)]);
            break;

        case 'admin_update_project':
            requireAdminAuth();
            $input = readJsonInput();
            $projectId = (int)($input['project_id'] ?? 0);
            if ($projectId <= 0) {
                fail('Projet invalide.', 422);
            }
            require_once __DIR__ . '/includes/admin_maintenance.php';
            jsonResponse([
                'project' => adminUpdateProject($projectId, $input),
                'ownerless_project_count' => adminCountOwnerlessProjects(),
            ]);
            break;

        case 'admin_delete_project':
            requireAdminAuth();
            $input = readJsonInput();
            $projectId = (int)($input['project_id'] ?? 0);
            if ($projectId <= 0) {
                fail('Projet invalide.', 422);
            }
            adminDeleteProject($projectId);
            jsonResponse(['ok' => true]);
            break;

        case 'admin_user_activity':
            requireAdminAuth();
            $userId = (int)($_GET['user_id'] ?? 0);
            if ($userId <= 0) {
                fail('Utilisateur invalide.', 422);
            }
            jsonResponse(getAdminUserActivity($userId));
            break;

        case 'admin_revoke_session':
            requireAdminAuth();
            $input = readJsonInput();
            $sessionId = (int)($input['session_id'] ?? 0);
            if ($sessionId <= 0) {
                fail('Session invalide.', 422);
            }
            adminRevokeUserSession($sessionId);
            jsonResponse(['ok' => true]);
            break;

        case 'admin_site_tests':
            require_once __DIR__ . '/includes/admin_tests.php';
            jsonResponse(adminRunSiteTests());
            break;

        case 'admin_project_groups':
            requireAdminAuth();
            if (!function_exists('adminListProjectGroups')) {
                fail('Fichier admin_social.php manquant sur le serveur.', 503);
            }
            jsonResponse(adminListProjectGroups());
            break;

        case 'admin_search_project_member':
            requireAdminAuth();
            if (!function_exists('adminSearchUsersForProjectMember')) {
                fail('Fichier admin_social.php manquant sur le serveur.', 503);
            }
            $projectId = (int)($_GET['project_id'] ?? 0);
            if ($projectId <= 0) {
                fail('Projet invalide.', 422);
            }
            $query = trim((string)($_GET['q'] ?? ''));
            jsonResponse(['users' => adminSearchUsersForProjectMember($projectId, $query)]);
            break;

        case 'admin_add_project_member':
            requireAdminAuth();
            if (!function_exists('adminAddProjectMember')) {
                fail('Fichier admin_social.php manquant sur le serveur.', 503);
            }
            $input = readJsonInput();
            $projectId = (int)($input['project_id'] ?? 0);
            $userId = (int)($input['user_id'] ?? 0);
            if ($projectId <= 0 || $userId <= 0) {
                fail('Projet ou utilisateur invalide.', 422);
            }
            $role = (string)($input['role'] ?? 'editor');
            jsonResponse([
                'member' => adminAddProjectMember($projectId, $userId, $role),
            ]);
            break;

        case 'admin_remove_project_member':
            requireAdminAuth();
            if (!function_exists('adminRemoveProjectMember')) {
                fail('Fichier admin_social.php manquant sur le serveur.', 503);
            }
            $input = readJsonInput();
            $projectId = (int)($input['project_id'] ?? 0);
            $userId = (int)($input['user_id'] ?? 0);
            if ($projectId <= 0 || $userId <= 0) {
                fail('Projet ou utilisateur invalide.', 422);
            }
            adminRemoveProjectMember($projectId, $userId);
            jsonResponse(['ok' => true]);
            break;

        case 'admin_conversations':
            requireAdminAuth();
            if (!function_exists('adminListConversations')) {
                fail('Fichier admin_social.php manquant sur le serveur.', 503);
            }
            jsonResponse(adminListConversations());
            break;

        case 'admin_conversation_messages':
            requireAdminAuth();
            if (!function_exists('adminGetConversationMessages')) {
                fail('Fichier admin_social.php manquant sur le serveur.', 503);
            }
            $conversationId = (int)($_GET['conversation_id'] ?? 0);
            if ($conversationId <= 0) {
                fail('Conversation invalide.', 422);
            }
            jsonResponse(adminGetConversationMessages($conversationId));
            break;

        case 'admin_maintenance_overview':
            requireAdminAuth();
            require_once __DIR__ . '/includes/admin_maintenance.php';
            jsonResponse([
                'overview' => adminMaintenanceOverview(),
                'dashboard' => adminDashboardStats(),
            ]);
            break;

        case 'admin_audit_log':
            requireAdminAuth();
            $limit = max(1, min(500, (int)($_GET['limit'] ?? 100)));
            jsonResponse(listAdminAuditLog($limit));
            break;

        case 'admin_export_users':
            requireAdminAuth();
            require_once __DIR__ . '/includes/admin_maintenance.php';
            jsonResponse(adminExportUsersPayload());
            break;

        case 'admin_health':
            requireAdminAuth();
            require_once __DIR__ . '/includes/site_health.php';
            jsonResponse(adminSiteHealth());
            break;

        case 'admin_storage':
            requireAdminAuth();
            require_once __DIR__ . '/includes/admin_maintenance.php';
            jsonResponse([
                'summary' => adminStorageSummary(),
                'projects' => adminStorageByProject(),
            ]);
            break;

        case 'admin_storage_cleanup_orphans':
            requireAdminAuth();
            require_once __DIR__ . '/includes/admin_maintenance.php';
            jsonResponse(adminCleanupOrphanUploads());
            break;

        case 'admin_cleanup_ownerless_projects':
            requireAdminAuth();
            require_once __DIR__ . '/includes/admin_maintenance.php';
            jsonResponse(adminCleanupOwnerlessProjects());
            break;

        case 'admin_template_chats':
            requireAdminAuth();
            require_once __DIR__ . '/includes/admin_maintenance.php';
            jsonResponse([
                'enabled' => templateChatAdminAvailable(),
                'threads' => adminListTemplateChatThreads(),
            ]);
            break;

        case 'admin_template_chat_messages':
            requireAdminAuth();
            require_once __DIR__ . '/includes/admin_maintenance.php';
            $projectId = (int)($_GET['project_id'] ?? 0);
            $templateId = (int)($_GET['template_id'] ?? 0);
            if ($projectId <= 0 || $templateId <= 0) {
                fail('Parametres invalides.', 422);
            }
            jsonResponse(adminGetTemplateChatMessages($projectId, $templateId));
            break;

        case 'admin_purge_template_chat':
            requireAdminAuth();
            require_once __DIR__ . '/includes/admin_maintenance.php';
            $input = readJsonInput();
            $projectId = (int)($input['project_id'] ?? 0);
            $templateId = (int)($input['template_id'] ?? 0);
            if ($projectId <= 0 || $templateId <= 0) {
                fail('Parametres invalides.', 422);
            }
            jsonResponse([
                'deleted_count' => adminPurgeTemplateChatThread($projectId, $templateId),
            ]);
            break;

        case 'admin_purge_conversation':
            requireAdminAuth();
            require_once __DIR__ . '/includes/admin_maintenance.php';
            $input = readJsonInput();
            $conversationId = (int)($input['conversation_id'] ?? 0);
            if ($conversationId <= 0) {
                fail('Conversation invalide.', 422);
            }
            adminPurgeLegacyConversation($conversationId);
            jsonResponse(['ok' => true]);
            break;

        case 'admin_inactive_users':
            requireAdminAuth();
            require_once __DIR__ . '/includes/admin_maintenance.php';
            $days = (int)($_GET['days'] ?? 90);
            $mode = trim((string)($_GET['mode'] ?? 'all'));
            if (!in_array($mode, ['all', 'disabled', 'never_logged', 'inactive_days'], true)) {
                $mode = 'all';
            }
            jsonResponse([
                'summary' => adminInactiveUsersSummary($days),
                'users' => adminListInactiveUsers($days, $mode),
            ]);
            break;

        case 'admin_bulk_deactivate_users':
            requireAdminAuth();
            require_once __DIR__ . '/includes/admin_maintenance.php';
            $input = readJsonInput();
            $ids = $input['user_ids'] ?? [];
            if (!is_array($ids)) {
                fail('Liste invalide.', 422);
            }
            jsonResponse(['updated_count' => adminBulkDeactivateUsers($ids)]);
            break;

        case 'admin_bulk_delete_users':
            requireAdminAuth();
            require_once __DIR__ . '/includes/admin_maintenance.php';
            $input = readJsonInput();
            $ids = $input['user_ids'] ?? [];
            if (!is_array($ids)) {
                fail('Liste invalide.', 422);
            }
            jsonResponse([
                'deleted_count' => adminBulkDeleteInactiveUsers($ids, !empty($input['delete_projects'])),
            ]);
            break;

        case 'ping':
            requireUserAuth();
            getPDO()->query('SELECT 1');
            getUsersPDO()->query('SELECT 1');
            jsonResponse(['ok' => true, 'message' => 'Connexion OK', 'version' => API_VERSION]);
            break;

        case 'upload_diagnostics':
            requireUserAuth();
            jsonResponse([
                'ok' => true,
                'version' => API_VERSION,
                'upload_max_filesize' => ini_get('upload_max_filesize'),
                'post_max_size' => ini_get('post_max_size'),
                'max_execution_time' => ini_get('max_execution_time'),
                'upload_root_exists' => is_dir(UPLOAD_ROOT),
                'upload_root_writable' => is_dir(UPLOAD_ROOT) ? is_writable(UPLOAD_ROOT) : is_writable(__DIR__),
            ]);
            break;

        case 'projects':
            requireUserAuth();
            jsonResponse([
                'projects' => listProjects(),
                'sharing_enabled' => projectSharingAvailable(),
                'pending_invitations' => countPendingInvitations(),
            ]);
            break;

        case 'search_users':
            requireUserAuth();
            $projectId = requireProjectId();
            $q = trim((string)($_GET['q'] ?? ''));
            jsonResponse(['users' => searchUsersForInvite($q, $projectId)]);
            break;

        case 'invite_project_member':
            requireUserAuth();
            $input = readJsonInput();
            $projectId = requireProjectId($input);
            $userId = (int)($input['user_id'] ?? 0);
            if ($userId <= 0) {
                fail('Utilisateur invalide.', 422);
            }
            $memberRole = (string)($input['member_role'] ?? 'editor');
            jsonResponse(inviteUserToProject($projectId, $userId, $memberRole));
            break;

        case 'list_invitations':
            requireUserAuth();
            jsonResponse([
                'invitations' => listInvitationsForUser(),
                'pending_count' => countPendingInvitations(),
            ]);
            break;

        case 'accept_invitation':
            requireUserAuth();
            $input = readJsonInput();
            $invitationId = (int)($input['invitation_id'] ?? 0);
            if ($invitationId <= 0) {
                fail('Invitation invalide.', 422);
            }
            jsonResponse(acceptProjectInvitation($invitationId));
            break;

        case 'decline_invitation':
            requireUserAuth();
            $input = readJsonInput();
            $invitationId = (int)($input['invitation_id'] ?? 0);
            if ($invitationId <= 0) {
                fail('Invitation invalide.', 422);
            }
            declineProjectInvitation($invitationId);
            jsonResponse(['ok' => true, 'pending_count' => countPendingInvitations()]);
            break;

        case 'list_project_members':
            requireUserAuth();
            $projectId = requireProjectId();
            jsonResponse(['members' => listProjectMembers($projectId)]);
            break;

        case 'list_project_invitations':
            requireUserAuth();
            $projectId = requireProjectId();
            $pending = userOwnsProject($projectId)
                ? listProjectPendingInvitations($projectId)
                : [];
            jsonResponse(['invitations' => $pending]);
            break;

        case 'cancel_project_invitation':
            requireUserAuth();
            $input = readJsonInput();
            $projectId = requireProjectId($input);
            $invitationId = (int)($input['invitation_id'] ?? 0);
            if ($invitationId <= 0) {
                fail('Invitation invalide.', 422);
            }
            cancelProjectInvitation($projectId, $invitationId);
            jsonResponse(['ok' => true]);
            break;

        case 'remove_project_member':
            requireUserAuth();
            $input = readJsonInput();
            $projectId = requireProjectId($input);
            $userId = (int)($input['user_id'] ?? 0);
            if ($userId <= 0) {
                fail('Utilisateur invalide.', 422);
            }
            removeProjectMember($projectId, $userId);
            jsonResponse(['ok' => true]);
            break;

        case 'update_project_member_role':
            requireUserAuth();
            $input = readJsonInput();
            $projectId = requireProjectId($input);
            $userId = (int)($input['user_id'] ?? 0);
            $role = (string)($input['role'] ?? '');
            if ($userId <= 0) {
                fail('Utilisateur invalide.', 422);
            }
            updateProjectMemberRole($projectId, $userId, $role);
            jsonResponse(['ok' => true]);
            break;

        case 'duplicate_project':
            requireUserAuth();
            $input = readJsonInput();
            $projectId = requireProjectEditorId($input);
            $name = isset($input['name']) ? (string)$input['name'] : null;
            if ($name !== null && trim($name) === '') {
                $name = null;
            }
            $options = [
                'copy_members' => !empty($input['copy_members']),
                'copy_chat' => !empty($input['copy_chat']),
            ];
            if (!array_key_exists('copy_members', $input)) {
                $options['copy_members'] = true;
            }
            if (!array_key_exists('copy_chat', $input)) {
                $options['copy_chat'] = true;
            }
            jsonResponse(['project' => duplicateProject($projectId, $name, $options)]);
            break;

        case 'transfer_project_owner':
            requireUserAuth();
            $input = readJsonInput();
            $projectId = requireProjectId($input);
            $newOwnerId = (int)($input['new_owner_user_id'] ?? 0);
            if ($newOwnerId <= 0) {
                fail('Nouveau proprietaire invalide.', 422);
            }
            transferProjectOwnership($projectId, $newOwnerId);
            jsonResponse(['ok' => true, 'members' => listProjectMembers($projectId)]);
            break;

        case 'list_template_chat_messages':
            requireUserAuth();
            $projectId = requireProjectId();
            $templateId = (int)($_GET['template_id'] ?? 0);
            if ($templateId <= 0) {
                fail('Modele invalide.', 422);
            }
            jsonResponse([
                'messages' => listTemplateChatMessages($projectId, $templateId),
            ]);
            break;

        case 'send_template_chat_message':
            requireUserAuth();
            $input = readJsonInput();
            $projectId = requireProjectId($input);
            $templateId = (int)($input['template_id'] ?? 0);
            if ($templateId <= 0) {
                fail('Modele invalide.', 422);
            }
            jsonResponse(sendTemplateChatMessage(
                $projectId,
                $templateId,
                (string)($input['body'] ?? '')
            ));
            break;

        case 'delete_template_chat_message':
            requireUserAuth();
            $input = readJsonInput();
            $projectId = requireProjectId($input);
            $templateId = (int)($input['template_id'] ?? 0);
            $messageId = (int)($input['message_id'] ?? 0);
            if ($templateId <= 0 || $messageId <= 0) {
                fail('Parametres invalides.', 422);
            }
            deleteTemplateChatMessage($projectId, $templateId, $messageId);
            jsonResponse(['ok' => true]);
            break;

        case 'create_project':
            requireUserAuth();
            $input = readJsonInput();
            $name = normalizeProjectName((string)($input['name'] ?? ''));
            jsonResponse(['project' => createProject($name)]);
            break;

        case 'rename_project':
            requireUserAuth();
            $input = readJsonInput();
            $projectId = requireProjectId($input);
            $name = normalizeProjectName((string)($input['name'] ?? ''));
            jsonResponse(['project' => renameProject($projectId, $name)]);
            break;

        case 'delete_project':
            requireUserAuth();
            $input = readJsonInput();
            $projectId = requireProjectId($input);
            deleteProject($projectId);
            jsonResponse(['ok' => true]);
            break;

        case 'delete_projects':
            requireUserAuth();
            $input = readJsonInput();
            $ids = $input['project_ids'] ?? null;
            if (!is_array($ids) || $ids === []) {
                fail('Aucun projet a supprimer.', 422);
            }
            if (count($ids) > 50) {
                fail('Trop de projets selectionnes (50 max).', 422);
            }
            jsonResponse(deleteProjectsBulk($ids));
            break;

        case 'templates':
            requireUserAuth();
            $projectId = requireProjectId();
            jsonResponse(['templates' => listTemplates($projectId)]);
            break;

        case 'csv_imports':
            requireUserAuth();
            $projectId = requireProjectId();
            jsonResponse(['csv_imports' => listCsvImports($projectId)]);
            break;

        case 'get_csv_content':
            requireUserAuth();
            $projectId = requireProjectId();
            $csvId = (int)($_GET['csv_id'] ?? 0);
            if ($csvId <= 0) {
                fail('Fichier de donnees invalide.', 422);
            }
            jsonResponse(readCsvImportContent($projectId, $csvId));
            break;

        case 'upload_template':
            requireUserAuth();
            $projectId = requireProjectEditorId();
            if (!isset($_FILES['file'])) {
                failUploadMissing();
            }
            jsonResponse(['template' => uploadTemplate($projectId, $_FILES['file'])]);
            break;

        case 'upload_csv':
            requireUserAuth();
            $projectId = requireProjectEditorId();
            if (!isset($_FILES['file'])) {
                failUploadMissing();
            }
            jsonResponse(['csv' => uploadCsv($projectId, $_FILES['file'])]);
            break;

        case 'delete_template':
            requireUserAuth();
            $input = readJsonInput();
            $projectId = requireProjectEditorId($input);
            $templateId = (int)($input['template_id'] ?? 0);
            if ($templateId <= 0) {
                fail('Modele invalide.', 422);
            }
            deleteTemplate($projectId, $templateId);
            jsonResponse(['ok' => true]);
            break;

        case 'delete_csv':
            requireUserAuth();
            $input = readJsonInput();
            $projectId = requireProjectEditorId($input);
            $csvId = (int)($input['csv_id'] ?? 0);
            if ($csvId <= 0) {
                fail('CSV invalide.', 422);
            }
            deleteCsv($projectId, $csvId);
            jsonResponse(['ok' => true]);
            break;

        case 'save_calibration':
            requireUserAuth();
            $input = readJsonInput();
            $projectId = requireProjectEditorId($input);
            $templateId = (int)($input['template_id'] ?? 0);
            if ($templateId <= 0) {
                fail('Modele invalide.', 422);
            }
            saveCalibration($projectId, $templateId, $input['calibration'] ?? null);
            jsonResponse(['ok' => true]);
            break;

        case 'fonts':
            requireUserAuth();
            $projectId = requireProjectId();
            jsonResponse(['fonts' => listFonts($projectId)]);
            break;

        case 'upload_font':
            requireUserAuth();
            $projectId = requireProjectEditorId();
            if (!isset($_FILES['file'])) {
                failUploadMissing();
            }
            jsonResponse(['font' => uploadFont($projectId, $_FILES['file'])]);
            break;

        case 'delete_font':
            requireUserAuth();
            $input = readJsonInput();
            $projectId = requireProjectEditorId($input);
            $fontId = (int)($input['font_id'] ?? 0);
            if ($fontId <= 0) {
                fail('Police invalide.', 422);
            }
            deleteFont($projectId, $fontId);
            jsonResponse(['ok' => true]);
            break;

        case 'get_setting':
            requireUserAuth();
            $projectId = requireProjectId();
            $key = trim((string)($_GET['key'] ?? ''));
            if ($key === '') {
                fail('Cle de reglage obligatoire.', 422);
            }
            assertAllowedSettingKey($key);
            jsonResponse(['value' => getSetting($projectId, $key)]);
            break;

        case 'set_setting':
            requireUserAuth();
            $input = readJsonInput();
            $projectId = requireProjectEditorId($input);
            $key = trim((string)($input['key'] ?? ''));
            if ($key === '') {
                fail('Cle de reglage obligatoire.', 422);
            }
            assertAllowedSettingKey($key);
            validateSettingValue($key, $input['value'] ?? null);
            setSetting($projectId, $key, $input['value'] ?? null);
            jsonResponse(['ok' => true]);
            break;

        default:
            fail('Action inconnue.', 404);
    }
} catch (Throwable $e) {
    fail(safeServerError($e), 500);
}

function listProjects(): array
{
    if (isCurrentUserAdmin()) {
        return listAdminProjects();
    }

    return listProjectsForCurrentUser();
}

function createProject(string $name): array
{
    $pdo = getPDO();
    $ownerId = getCurrentUserId();
    $stmt = $pdo->prepare(
        'INSERT INTO projects (name, owner_user_id) VALUES (:name, :owner_id)'
    );
    $stmt->execute(['name' => $name, 'owner_id' => $ownerId]);

    return [
        'id' => (int)$pdo->lastInsertId(),
        'name' => $name,
    ];
}

function deleteProject(int $projectId): void
{
    if (isCurrentUserAdmin()) {
        adminDeleteProject($projectId);

        return;
    }

    assertProjectOwner($projectId);

    $ownerId = getCurrentUserId();
    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'DELETE FROM projects WHERE id = :id AND owner_user_id = :owner_id'
    );
    $stmt->execute(['id' => $projectId, 'owner_id' => $ownerId]);

    if ($stmt->rowCount() === 0) {
        fail('Projet introuvable.', 404);
    }

    deleteDirectory(UPLOAD_ROOT . '/projects/' . $projectId);
}

/** @param list<mixed> $projectIds */
function deleteProjectsBulk(array $projectIds): array
{
    $deleted = [];
    $ownerId = getCurrentUserId();
    $isAdmin = isCurrentUserAdmin();

    foreach ($projectIds as $rawId) {
        $projectId = (int)$rawId;
        if ($projectId <= 0) {
            continue;
        }

        if ($isAdmin) {
            $stmt = getPDO()->prepare(
                'DELETE FROM projects WHERE id = :id AND archived_at IS NULL'
            );
            $stmt->execute(['id' => $projectId]);
            if ($stmt->rowCount() > 0) {
                deleteDirectory(UPLOAD_ROOT . '/projects/' . $projectId);
                $deleted[] = $projectId;
            }
            continue;
        }

        $stmt = getPDO()->prepare(
            'DELETE FROM projects WHERE id = :id AND owner_user_id = :owner_id'
        );
        $stmt->execute(['id' => $projectId, 'owner_id' => $ownerId]);
        if ($stmt->rowCount() > 0) {
            deleteDirectory(UPLOAD_ROOT . '/projects/' . $projectId);
            $deleted[] = $projectId;
        }
    }

    if ($deleted === []) {
        fail('Aucun projet supprime (droits insuffisants ou projets introuvables).', 403);
    }

    return [
        'ok' => true,
        'deleted' => $deleted,
        'count' => count($deleted),
    ];
}

function renameProject(int $projectId, string $name): array
{
    if (isCurrentUserAdmin()) {
        return adminUpdateProject($projectId, ['name' => $name]);
    }

    assertProjectOwner($projectId);

    $ownerId = getCurrentUserId();
    $stmt = getPDO()->prepare(
        'UPDATE projects SET name = :name
         WHERE id = :id AND archived_at IS NULL AND owner_user_id = :owner_id'
    );
    $stmt->execute(['name' => $name, 'id' => $projectId, 'owner_id' => $ownerId]);

    return [
        'id' => $projectId,
        'name' => $name,
    ];
}

function listTemplates(int $projectId): array
{
    $stmt = getPDO()->prepare(
        'SELECT id, name, original_file_name, file_path, mime_type, file_size, calibration_json, created_at, updated_at
         FROM project_templates
         WHERE project_id = :project_id
         ORDER BY created_at DESC, id DESC'
    );
    $stmt->execute(['project_id' => $projectId]);

    return array_map(static function (array $row) use ($projectId): array {
        return templatePayload($row, $projectId);
    }, $stmt->fetchAll());
}

function listCsvImports(int $projectId): array
{
    $stmt = getPDO()->prepare(
        'SELECT id, original_file_name, file_path, delimiter_used, headers_json, row_count, created_at
         FROM project_csv_imports
         WHERE project_id = :project_id
         ORDER BY created_at DESC, id DESC'
    );
    $stmt->execute(['project_id' => $projectId]);

    return array_map(static function (array $row) use ($projectId): array {
        return csvPayload($row, $projectId);
    }, $stmt->fetchAll());
}

function uploadTemplate(int $projectId, array $file): array
{
    validateUpload($file);
    $original = (string)$file['name'];
    if (!preg_match('/\.pdf$/i', $original)) {
        fail('Le fichier doit etre un PDF.', 422);
    }

    $relativePath = storeUploadedFile($projectId, $file, 'templates', 'pdf');
    assertSafeRelativePath($relativePath, $projectId);
    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'INSERT INTO project_templates
            (project_id, name, original_file_name, file_path, mime_type, file_size)
         VALUES
            (:project_id, :name, :original_file_name, :file_path, :mime_type, :file_size)'
    );
    $stmt->execute([
        'project_id' => $projectId,
        'name' => $original,
        'original_file_name' => $original,
        'file_path' => $relativePath,
        'mime_type' => $file['type'] ?: 'application/pdf',
        'file_size' => (int)$file['size'],
    ]);

    $templateId = (int)$pdo->lastInsertId();
    touchProject($projectId);

    return [
        'id' => $templateId,
        'name' => $original,
        'original_file_name' => $original,
        'file_url' => fileUrl($relativePath, $projectId),
        'mime_type' => $file['type'] ?: 'application/pdf',
        'file_size' => (int)$file['size'],
        'calibration' => null,
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ];
}

function uploadCsv(int $projectId, array $file): array
{
    validateUpload($file);
    $original = (string)$file['name'];
    if (preg_match('/\.json$/i', $original)) {
        $extension = 'json';
    } elseif (preg_match('/\.csv$/i', $original)) {
        $extension = 'csv';
    } else {
        fail('Le fichier doit etre un CSV ou un JSON.', 422);
    }

    $relativePath = storeUploadedFile($projectId, $file, 'csv', $extension);
    assertSafeRelativePath($relativePath, $projectId);
    $headersJson = $_POST['headers_json'] ?? null;
    if (is_string($headersJson) && strlen($headersJson) > 65536) {
        fail('Metadonnees CSV trop volumineuses.', 413);
    }
    $rowCount = (int)($_POST['row_count'] ?? 0);
    $delimiter = $_POST['delimiter'] ?? null;
    if (is_string($delimiter) && strlen($delimiter) > 10) {
        fail('Separateur de donnees invalide.', 422);
    }
    if ($extension === 'json' && $delimiter !== null && $delimiter !== '' && $delimiter !== 'json') {
        $delimiter = 'json';
    }

    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'INSERT INTO project_csv_imports
            (project_id, original_file_name, file_path, delimiter_used, headers_json, row_count)
         VALUES
            (:project_id, :original_file_name, :file_path, :delimiter_used, :headers_json, :row_count)'
    );
    $stmt->execute([
        'project_id' => $projectId,
        'original_file_name' => $original,
        'file_path' => $relativePath,
        'delimiter_used' => $delimiter,
        'headers_json' => $headersJson,
        'row_count' => $rowCount,
    ]);

    $csvId = (int)$pdo->lastInsertId();
    touchProject($projectId);

    return [
        'id' => $csvId,
        'original_file_name' => $original,
        'file_url' => fileUrl($relativePath, $projectId),
        'row_count' => $rowCount,
    ];
}

function getTemplate(int $projectId, int $templateId): array
{
    $stmt = getPDO()->prepare(
        'SELECT id, name, original_file_name, file_path, mime_type, file_size, calibration_json, created_at, updated_at
         FROM project_templates
         WHERE project_id = :project_id AND id = :id'
    );
    $stmt->execute(['project_id' => $projectId, 'id' => $templateId]);
    $row = $stmt->fetch();

    if (!$row) {
        fail('Modele introuvable.', 404);
    }

    return templatePayload($row, $projectId);
}

function deleteTemplate(int $projectId, int $templateId): void
{
    $pdo = getPDO();
    getTemplate($projectId, $templateId);
    $path = fetchTemplateFilePath($projectId, $templateId);
    $stmt = $pdo->prepare('DELETE FROM project_templates WHERE project_id = :project_id AND id = :id');
    $stmt->execute(['project_id' => $projectId, 'id' => $templateId]);
    deleteStoredFile($path, $projectId);
    touchProject($projectId);
}

function getCsvImport(int $projectId, int $csvId): array
{
    $stmt = getPDO()->prepare(
        'SELECT id, original_file_name, file_path, delimiter_used, headers_json, row_count, created_at
         FROM project_csv_imports
         WHERE project_id = :project_id AND id = :id'
    );
    $stmt->execute(['project_id' => $projectId, 'id' => $csvId]);
    $row = $stmt->fetch();

    if (!$row) {
        fail('CSV introuvable.', 404);
    }

    return csvPayload($row, $projectId);
}

function readCsvImportContent(int $projectId, int $csvId): array
{
    $meta = getCsvImport($projectId, $csvId);
    $path = fetchCsvFilePath($projectId, $csvId);
    if ($path === '') {
        fail('Fichier introuvable.', 404);
    }

    assertSafeRelativePath($path, $projectId);
    $absolute = UPLOAD_ROOT . '/' . str_replace('\\', '/', ltrim($path, '/\\'));
    if (!is_readable($absolute)) {
        fail('Fichier introuvable sur le serveur.', 404);
    }

    $content = file_get_contents($absolute);
    if ($content === false) {
        fail('Impossible de lire le fichier.', 500);
    }

    return [
        'id' => $csvId,
        'original_file_name' => $meta['original_file_name'],
        'content' => $content,
        'delimiter_used' => $meta['delimiter_used'],
        'headers' => $meta['headers'],
        'row_count' => $meta['row_count'],
    ];
}

function deleteCsv(int $projectId, int $csvId): void
{
    getCsvImport($projectId, $csvId);
    $path = fetchCsvFilePath($projectId, $csvId);
    $stmt = getPDO()->prepare('DELETE FROM project_csv_imports WHERE project_id = :project_id AND id = :id');
    $stmt->execute(['project_id' => $projectId, 'id' => $csvId]);
    if ($path !== '') {
        deleteStoredFile($path, $projectId);
    }
    touchProject($projectId);
}

function saveCalibration(int $projectId, int $templateId, $calibration): void
{
    $stmt = getPDO()->prepare(
        'UPDATE project_templates
         SET calibration_json = :calibration_json
         WHERE project_id = :project_id AND id = :id'
    );
    $stmt->execute([
        'calibration_json' => json_encode($calibration, JSON_UNESCAPED_UNICODE),
        'project_id' => $projectId,
        'id' => $templateId,
    ]);

    if ($stmt->rowCount() === 0) {
        fail('Modele introuvable.', 404);
    }

    touchProject($projectId);
}

function listFonts(int $projectId): array
{
    $stmt = getPDO()->prepare(
        'SELECT id, name, original_file_name, file_path, mime_type, file_size, created_at
         FROM project_fonts
         WHERE project_id = :project_id
         ORDER BY created_at ASC, id ASC'
    );
    $stmt->execute(['project_id' => $projectId]);

    return array_map(static function (array $row) use ($projectId): array {
        return fontPayload($row, $projectId);
    }, $stmt->fetchAll());
}

function uploadFont(int $projectId, array $file): array
{
    validateUpload($file);
    $original = (string)$file['name'];
    if (!preg_match('/\.(ttf|otf)$/i', $original)) {
        fail('La police doit etre un fichier .ttf ou .otf.', 422);
    }

    $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $relativePath = storeUploadedFile($projectId, $file, 'fonts', $extension);
    assertSafeRelativePath($relativePath, $projectId);
    $name = preg_replace('/\.(ttf|otf)$/i', '', $original) ?: $original;
    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'INSERT INTO project_fonts
            (project_id, name, original_file_name, file_path, mime_type, file_size)
         VALUES
            (:project_id, :name, :original_file_name, :file_path, :mime_type, :file_size)'
    );
    $stmt->execute([
        'project_id' => $projectId,
        'name' => $name,
        'original_file_name' => $original,
        'file_path' => $relativePath,
        'mime_type' => $file['type'] ?: null,
        'file_size' => (int)$file['size'],
    ]);

    $fontId = (int)$pdo->lastInsertId();
    touchProject($projectId);

    return [
        'id' => $fontId,
        'name' => $name,
        'original_file_name' => $original,
        'file_url' => fileUrl($relativePath, $projectId),
        'mime_type' => $file['type'] ?: null,
        'file_size' => (int)$file['size'],
        'created_at' => date('Y-m-d H:i:s'),
    ];
}

function getFont(int $projectId, int $fontId): array
{
    $stmt = getPDO()->prepare(
        'SELECT id, name, original_file_name, file_path, mime_type, file_size, created_at
         FROM project_fonts
         WHERE project_id = :project_id AND id = :id'
    );
    $stmt->execute(['project_id' => $projectId, 'id' => $fontId]);
    $row = $stmt->fetch();

    if (!$row) {
        fail('Police introuvable.', 404);
    }

    return fontPayload($row, $projectId);
}

function deleteFont(int $projectId, int $fontId): void
{
    getFont($projectId, $fontId);
    $path = fetchFontFilePath($projectId, $fontId);
    $stmt = getPDO()->prepare('DELETE FROM project_fonts WHERE project_id = :project_id AND id = :id');
    $stmt->execute(['project_id' => $projectId, 'id' => $fontId]);
    deleteStoredFile($path, $projectId);
    touchProject($projectId);
}

function fetchProjectAssetPath(string $table, int $projectId, int $assetId): string
{
    static $allowed = [
        'project_templates' => true,
        'project_csv_imports' => true,
        'project_fonts' => true,
    ];
    if (!isset($allowed[$table])) {
        return '';
    }

    $stmt = getPDO()->prepare(
        "SELECT file_path FROM {$table} WHERE project_id = :project_id AND id = :id"
    );
    $stmt->execute(['project_id' => $projectId, 'id' => $assetId]);
    $path = $stmt->fetchColumn();

    return $path === false ? '' : (string)$path;
}

function fetchTemplateFilePath(int $projectId, int $templateId): string
{
    return fetchProjectAssetPath('project_templates', $projectId, $templateId);
}

function fetchCsvFilePath(int $projectId, int $csvId): string
{
    return fetchProjectAssetPath('project_csv_imports', $projectId, $csvId);
}

function fetchFontFilePath(int $projectId, int $fontId): string
{
    return fetchProjectAssetPath('project_fonts', $projectId, $fontId);
}

function getSetting(int $projectId, string $key)
{
    $stmt = getPDO()->prepare(
        'SELECT setting_value
         FROM project_settings
         WHERE project_id = :project_id AND setting_key = :setting_key'
    );
    $stmt->execute(['project_id' => $projectId, 'setting_key' => $key]);
    $value = $stmt->fetchColumn();

    return $value === false ? null : json_decode((string)$value, true);
}

function setSetting(int $projectId, string $key, $value): void
{
    $stmt = getPDO()->prepare(
        'INSERT INTO project_settings (project_id, setting_key, setting_value)
         VALUES (:project_id, :setting_key, :setting_value)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([
        'project_id' => $projectId,
        'setting_key' => $key,
        'setting_value' => json_encode($value, JSON_UNESCAPED_UNICODE),
    ]);
    touchProject($projectId);
}

function templatePayload(array $row, int $projectId): array
{
    $calibration = null;
    if (!empty($row['calibration_json'])) {
        $calibration = json_decode((string)$row['calibration_json'], true);
    }

    $templateId = (int)$row['id'];

    return [
        'id' => $templateId,
        'name' => $row['name'],
        'original_file_name' => $row['original_file_name'],
        'file_url' => fileUrl((string)$row['file_path'], $projectId),
        'mime_type' => $row['mime_type'],
        'file_size' => isset($row['file_size']) ? (int)$row['file_size'] : null,
        'calibration' => $calibration,
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    ];
}

function fontPayload(array $row, int $projectId): array
{
    $fontId = (int)$row['id'];

    return [
        'id' => $fontId,
        'name' => $row['name'],
        'original_file_name' => $row['original_file_name'],
        'file_url' => fileUrl((string)$row['file_path'], $projectId),
        'mime_type' => $row['mime_type'],
        'file_size' => isset($row['file_size']) ? (int)$row['file_size'] : null,
        'created_at' => $row['created_at'],
    ];
}

function csvPayload(array $row, int $projectId): array
{
    $headers = null;
    if (!empty($row['headers_json'])) {
        $headers = json_decode((string)$row['headers_json'], true);
    }

    $csvId = (int)$row['id'];

    return [
        'id' => $csvId,
        'original_file_name' => $row['original_file_name'],
        'file_url' => fileUrl((string)$row['file_path'], $projectId),
        'delimiter_used' => $row['delimiter_used'],
        'headers' => $headers,
        'row_count' => (int)$row['row_count'],
        'created_at' => $row['created_at'],
    ];
}

function requireProjectId(?array $input = null): int
{
    $value = $input['project_id'] ?? $_GET['project_id'] ?? $_POST['project_id'] ?? 0;
    $projectId = (int)$value;
    if ($projectId <= 0) {
        fail('Projet obligatoire.', 422);
    }

    assertProjectExists($projectId);

    return $projectId;
}

function requireProjectEditorId(?array $input = null): int
{
    $projectId = requireProjectId($input);
    assertProjectEditor($projectId);

    return $projectId;
}

function duplicateProjectAsset(int $sourceProjectId, int $destProjectId, string $relativePath): string
{
    assertSafeRelativePath($relativePath, $sourceProjectId);
    $src = UPLOAD_ROOT . '/' . str_replace('\\', '/', ltrim($relativePath, '/\\'));
    if (!is_readable($src)) {
        fail('Fichier source introuvable pour la copie.', 500);
    }

    if (!preg_match('#^projects/' . $sourceProjectId . '/([^/]+)/#', $relativePath, $m)) {
        fail('Chemin de fichier invalide.', 422);
    }
    $folder = $m[1];
    $extension = pathinfo($relativePath, PATHINFO_EXTENSION) ?: 'bin';
    $directory = UPLOAD_ROOT . '/projects/' . $destProjectId . '/' . $folder;
    if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
        fail('Impossible de creer le dossier de copie.', 500);
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extension;
    $destination = $directory . '/' . $filename;
    if (!copy($src, $destination)) {
        fail('Impossible de copier le fichier du projet.', 500);
    }

    if ($extension === 'pdf') {
        validatePdfFile($destination);
    }

    return 'projects/' . $destProjectId . '/' . $folder . '/' . $filename;
}

/** @param array<int, int> $templateIdMap */
function ensureTemplateChatThreadsOnDuplicate(int $destProjectId, array $templateIdMap, int $destOwnerId): int
{
    if (!function_exists('templateChatAvailable') || !templateChatAvailable() || $templateIdMap === []) {
        return 0;
    }
    if (!function_exists('countProjectMembersForChat') || countProjectMembersForChat($destProjectId) < 2) {
        return 0;
    }

    $pdo = getPDO();
    $countStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM template_chat_messages
         WHERE project_id = :pid AND template_id = :tid'
    );
    $ins = $pdo->prepare(
        'INSERT INTO template_chat_messages (project_id, template_id, sender_id, body)
         VALUES (:pid, :tid, :sid, :body)'
    );

    $seeded = 0;
    foreach ($templateIdMap as $newTemplateId) {
        $countStmt->execute(['pid' => $destProjectId, 'tid' => $newTemplateId]);
        if ((int)$countStmt->fetchColumn() > 0) {
            continue;
        }
        $ins->execute([
            'pid' => $destProjectId,
            'tid' => $newTemplateId,
            'sid' => $destOwnerId,
            'body' => 'Discussion ouverte pour ce modèle (projet dupliqué).',
        ]);
        $seeded++;
    }

    return $seeded;
}

function duplicateProject(int $sourceProjectId, ?string $newName = null, array $options = []): array
{
    assertProjectExists($sourceProjectId);
    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'SELECT name FROM projects WHERE id = :id AND archived_at IS NULL LIMIT 1'
    );
    $stmt->execute(['id' => $sourceProjectId]);
    $srcName = $stmt->fetchColumn();
    if ($srcName === false) {
        fail('Projet introuvable.', 404);
    }

    $name = $newName !== null ? normalizeProjectName($newName) : normalizeProjectName((string)$srcName . ' (copie)');
    $created = createProject($name);
    $destId = (int)$created['id'];

    $settings = $pdo->prepare(
        'SELECT setting_key, setting_value FROM project_settings WHERE project_id = :pid'
    );
    $settings->execute(['pid' => $sourceProjectId]);
    $insSetting = $pdo->prepare(
        'INSERT INTO project_settings (project_id, setting_key, setting_value)
         VALUES (:pid, :key, :val)'
    );
    foreach ($settings->fetchAll() as $row) {
        $insSetting->execute([
            'pid' => $destId,
            'key' => $row['setting_key'],
            'val' => $row['setting_value'],
        ]);
    }

    $tplStmt = $pdo->prepare(
        'SELECT id, name, original_file_name, file_path, mime_type, file_size, calibration_json
         FROM project_templates WHERE project_id = :pid ORDER BY id ASC'
    );
    $tplStmt->execute(['pid' => $sourceProjectId]);
    $insTpl = $pdo->prepare(
        'INSERT INTO project_templates
            (project_id, name, original_file_name, file_path, mime_type, file_size, calibration_json)
         VALUES
            (:project_id, :name, :original_file_name, :file_path, :mime_type, :file_size, :calibration_json)'
    );
    $templateIdMap = [];
    foreach ($tplStmt->fetchAll() as $row) {
        $oldTemplateId = (int)$row['id'];
        $newPath = duplicateProjectAsset($sourceProjectId, $destId, (string)$row['file_path']);
        $insTpl->execute([
            'project_id' => $destId,
            'name' => $row['name'],
            'original_file_name' => $row['original_file_name'],
            'file_path' => $newPath,
            'mime_type' => $row['mime_type'],
            'file_size' => $row['file_size'],
            'calibration_json' => $row['calibration_json'],
        ]);
        $templateIdMap[$oldTemplateId] = (int)$pdo->lastInsertId();
    }

    $csvStmt = $pdo->prepare(
        'SELECT original_file_name, file_path, delimiter_used, headers_json, row_count
         FROM project_csv_imports WHERE project_id = :pid ORDER BY id ASC'
    );
    $csvStmt->execute(['pid' => $sourceProjectId]);
    $insCsv = $pdo->prepare(
        'INSERT INTO project_csv_imports
            (project_id, original_file_name, file_path, delimiter_used, headers_json, row_count)
         VALUES
            (:project_id, :original_file_name, :file_path, :delimiter_used, :headers_json, :row_count)'
    );
    foreach ($csvStmt->fetchAll() as $row) {
        $newPath = duplicateProjectAsset($sourceProjectId, $destId, (string)$row['file_path']);
        $insCsv->execute([
            'project_id' => $destId,
            'original_file_name' => $row['original_file_name'],
            'file_path' => $newPath,
            'delimiter_used' => $row['delimiter_used'],
            'headers_json' => $row['headers_json'],
            'row_count' => $row['row_count'],
        ]);
    }

    $fontStmt = $pdo->prepare(
        'SELECT name, original_file_name, file_path, mime_type, file_size
         FROM project_fonts WHERE project_id = :pid ORDER BY id ASC'
    );
    $fontStmt->execute(['pid' => $sourceProjectId]);
    $insFont = $pdo->prepare(
        'INSERT INTO project_fonts
            (project_id, name, original_file_name, file_path, mime_type, file_size)
         VALUES
            (:project_id, :name, :original_file_name, :file_path, :mime_type, :file_size)'
    );
    foreach ($fontStmt->fetchAll() as $row) {
        $newPath = duplicateProjectAsset($sourceProjectId, $destId, (string)$row['file_path']);
        $insFont->execute([
            'project_id' => $destId,
            'name' => $row['name'],
            'original_file_name' => $row['original_file_name'],
            'file_path' => $newPath,
            'mime_type' => $row['mime_type'],
            'file_size' => $row['file_size'],
        ]);
    }

    $destOwnerId = getCurrentUserId();
    $copyMembers = !array_key_exists('copy_members', $options) || (bool)$options['copy_members'];
    $copyChat = !array_key_exists('copy_chat', $options) || (bool)$options['copy_chat'];

    $copiedMembers = 0;
    $copiedChatMessages = 0;
    $seededChatThreads = 0;
    if ($copyMembers) {
        $copiedMembers = duplicateProjectMembers($sourceProjectId, $destId, $destOwnerId);
    }
    if ($copyChat && $copyMembers) {
        $copiedChatMessages = duplicateProjectTemplateChats($sourceProjectId, $destId, $templateIdMap);
        $seededChatThreads = ensureTemplateChatThreadsOnDuplicate($destId, $templateIdMap, $destOwnerId);
    }
    $memberCount = countProjectMembersForChat($destId);

    touchProject($destId);

    return [
        'id' => $destId,
        'name' => $name,
        'my_role' => 'owner',
        'is_shared' => false,
        'can_edit' => true,
        'owner_user_id' => $destOwnerId,
        'duplicated_from' => $sourceProjectId,
        'copy_members' => $copyMembers,
        'copy_chat' => $copyChat,
        'copied_members' => $copiedMembers,
        'copied_chat_messages' => $copiedChatMessages,
        'seeded_chat_threads' => $seededChatThreads,
        'member_count' => $memberCount,
        'chat_enabled' => $memberCount >= 2,
    ];
}

function validateUpload(array $file): void
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        fail(uploadErrorMessage((int)$file['error']), 422);
    }

    if (($file['size'] ?? 0) <= 0) {
        fail('Le fichier est vide.', 422);
    }
}

function failUploadMissing(): void
{
    $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    $postMaxSize = parseIniSize((string)ini_get('post_max_size'));

    if ($contentLength > 0 && $postMaxSize > 0 && $contentLength > $postMaxSize) {
        fail('Le fichier depasse la limite serveur post_max_size (' . ini_get('post_max_size') . ').', 413);
    }

    fail('Aucun fichier recu par le serveur. Verifiez la limite upload_max_filesize/post_max_size.', 422);
}

function uploadErrorMessage(int $error): string
{
    switch ($error) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'Le fichier depasse la taille maximale autorisee par PHP (' . ini_get('upload_max_filesize') . ').';
        case UPLOAD_ERR_PARTIAL:
            return 'Le fichier n a ete envoye que partiellement. Reessayez.';
        case UPLOAD_ERR_NO_FILE:
            return 'Aucun fichier recu par le serveur.';
        case UPLOAD_ERR_NO_TMP_DIR:
            return 'Le dossier temporaire PHP est manquant sur le serveur.';
        case UPLOAD_ERR_CANT_WRITE:
            return 'Le serveur n arrive pas a ecrire le fichier sur le disque.';
        case UPLOAD_ERR_EXTENSION:
            return 'Une extension PHP a bloque l upload.';
        default:
            return 'Upload impossible.';
    }
}

function parseIniSize(string $value): int
{
    $value = trim($value);
    if ($value === '') {
        return 0;
    }

    $unit = strtolower($value[strlen($value) - 1]);
    $size = (float)$value;
    if ($unit === 'g') return (int)($size * 1024 * 1024 * 1024);
    if ($unit === 'm') return (int)($size * 1024 * 1024);
    if ($unit === 'k') return (int)($size * 1024);

    return (int)$size;
}

function storeUploadedFile(int $projectId, array $file, string $folder, string $extension): string
{
    $directory = UPLOAD_ROOT . '/projects/' . $projectId . '/' . $folder;
    if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
        fail('Impossible de creer le dossier upload.', 500);
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extension;
    $destination = $directory . '/' . $filename;
    $tmpPath = (string)$file['tmp_name'];
    $saved = false;

    if ($tmpPath !== '' && is_uploaded_file($tmpPath)) {
        $saved = move_uploaded_file($tmpPath, $destination);
    } elseif ($tmpPath !== '' && is_readable($tmpPath) && appDebug()) {
        $saved = copy($tmpPath, $destination);
    }

    if (!$saved) {
        fail('Impossible de sauvegarder le fichier.', 500);
    }

    if ($extension === 'pdf') {
        validatePdfFile($destination);
    }

    return 'projects/' . $projectId . '/' . $folder . '/' . $filename;
}

function deleteStoredFile(string $relativePath, int $projectId): void
{
    assertSafeRelativePath($relativePath, $projectId);
    $path = UPLOAD_ROOT . '/' . ltrim($relativePath, '/\\');
    if (is_file($path)) {
        unlink($path);
    }
}

function deleteDirectory(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }

    $items = scandir($directory);
    if ($items === false) {
        return;
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $path = $directory . '/' . $item;
        if (is_dir($path)) {
            deleteDirectory($path);
        } elseif (is_file($path)) {
            unlink($path);
        }
    }

    rmdir($directory);
}

function touchProject(int $projectId): void
{
    $stmt = getPDO()->prepare('UPDATE projects SET updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $stmt->execute(['id' => $projectId]);
}

function projectCountByOwner(): array
{
    $stmt = getPDO()->query(
        'SELECT owner_user_id, COUNT(*) AS project_count
         FROM projects
         WHERE archived_at IS NULL AND owner_user_id IS NOT NULL
         GROUP BY owner_user_id'
    );
    $counts = [];
    foreach ($stmt->fetchAll() as $row) {
        $counts[(int)$row['owner_user_id']] = (int)$row['project_count'];
    }

    return $counts;
}

function listAdminUsers(): array
{
    $tracking = userTrackingAvailable();
    $sql = $tracking
        ? 'SELECT id, username, display_name, is_active, is_admin, created_at, last_login_at,
                  last_login_ip, last_login_device, last_login_country, last_login_region, last_login_city,
                  (SELECT COUNT(*) FROM user_sessions s
                   WHERE s.user_id = users.id AND s.expires_at > CURRENT_TIMESTAMP) AS active_session_count
           FROM users ORDER BY username ASC'
        : 'SELECT id, username, display_name, is_active, is_admin, created_at, last_login_at
           FROM users ORDER BY username ASC';

    $stmt = getUsersPDO()->query($sql);
    $users = $stmt->fetchAll();
    $counts = projectCountByOwner();

    return array_map(static function (array $row) use ($counts, $tracking): array {
        return adminUserRowToPayload($row, $counts, $tracking);
    }, $users);
}

function listAdminProjects(): array
{
    $stmt = getPDO()->query(
        'SELECT id, name, owner_user_id, created_at, updated_at
         FROM projects
         WHERE archived_at IS NULL
         ORDER BY updated_at DESC, id DESC'
    );
    $projects = $stmt->fetchAll();
    $usernames = [];
    $userStmt = getUsersPDO()->query('SELECT id, username FROM users');
    foreach ($userStmt->fetchAll() as $row) {
        $usernames[(int)$row['id']] = $row['username'];
    }

    return array_map(static function (array $row) use ($usernames): array {
        $projectId = (int)$row['id'];
        $ownerId = normalizeProjectOwnerId($row['owner_user_id']);
        $counts = adminProjectFileCounts($projectId);

        return [
            'id' => $projectId,
            'name' => $row['name'],
            'owner_user_id' => $ownerId,
            'owner_username' => $ownerId !== null ? ($usernames[$ownerId] ?? '?') : null,
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
            'template_count' => $counts['templates'],
            'csv_count' => $counts['csv'],
            'font_count' => $counts['fonts'],
        ];
    }, $projects);
}

function adminUserRowToPayload(array $row, array $counts, bool $tracking = true): array
{
    $id = (int)$row['id'];

    $payload = [
        'id' => $id,
        'username' => $row['username'],
        'display_name' => $row['display_name'],
        'is_active' => (int)$row['is_active'] === 1,
        'is_admin' => (int)$row['is_admin'] === 1,
        'project_count' => $counts[$id] ?? 0,
        'created_at' => $row['created_at'],
        'last_login_at' => $row['last_login_at'],
        'tracking_enabled' => $tracking && userTrackingAvailable(),
    ];

    if ($payload['tracking_enabled']) {
        $payload['last_login'] = lastLoginSummaryFromRow($row);
        $payload['active_session_count'] = (int)($row['active_session_count'] ?? 0);
    }

    return $payload;
}

function generateAdminResetPassword(int $length = 10): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $max = strlen($chars) - 1;
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $chars[random_int(0, $max)];
    }

    return $out;
}

function adminSetUserPasswordHash(int $userId, string $password): void
{
    validatePassword($password);
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = getUsersPDO()->prepare(
        'UPDATE users SET password_hash = :hash WHERE id = :id'
    );
    $stmt->execute(['hash' => $hash, 'id' => $userId]);
}

/** @param list<array{username?: string, password?: string}> $rows */
function adminImportUserPasswords(array $rows): array
{
    $updated = [];
    $errors = [];

    foreach ($rows as $index => $row) {
        if (!is_array($row)) {
            $errors[] = [
                'line' => $index + 1,
                'username' => '',
                'message' => 'Ligne invalide.',
            ];
            continue;
        }

        $usernameRaw = trim((string)($row['username'] ?? ''));
        $password = (string)($row['password'] ?? '');

        try {
            if ($usernameRaw === '' || $password === '') {
                throw new RuntimeException('Pseudo et mot de passe obligatoires.');
            }
            $username = normalizeUsername($usernameRaw);
            $stmt = getUsersPDO()->prepare('SELECT id FROM users WHERE username = :u LIMIT 1');
            $stmt->execute(['u' => $username]);
            $userId = $stmt->fetchColumn();
            if ($userId === false) {
                throw new RuntimeException('Compte introuvable.');
            }
            adminSetUserPasswordHash((int)$userId, $password);
            $updated[] = [
                'username' => $username,
                'password' => $password,
            ];
        } catch (Throwable $e) {
            $errors[] = [
                'line' => $index + 1,
                'username' => $usernameRaw,
                'message' => $e->getMessage(),
            ];
        }
    }

    adminAuditLog('passwords_import', 'users', null, [
        'updated_count' => count($updated),
        'error_count' => count($errors),
    ]);

    return [
        'updated_count' => count($updated),
        'updated' => $updated,
        'errors' => $errors,
    ];
}

/** @return list<array{username: string, password: string}> */
function adminResetUnknownPasswords(bool $random = true): array
{
    $stmt = getUsersPDO()->query(
        'SELECT id, username FROM users
         WHERE last_login_at IS NULL AND is_active = 1'
    );

    $reset = [];
    foreach ($stmt->fetchAll() as $row) {
        $userId = (int)$row['id'];
        $username = (string)$row['username'];
        $password = $random ? generateAdminResetPassword() : ($username . 'Etiq1');
        adminSetUserPasswordHash($userId, $password);
        $reset[] = [
            'username' => $username,
            'password' => $password,
        ];
    }

    adminAuditLog('passwords_reset_unknown', 'users', null, [
        'reset_count' => count($reset),
        'random' => $random,
    ]);

    return $reset;
}

function assertAdminUserExists(int $userId): array
{
    $stmt = getUsersPDO()->prepare(
        'SELECT id, username, display_name, is_active, is_admin, created_at, last_login_at
         FROM users WHERE id = :id LIMIT 1'
    );
    $stmt->execute(['id' => $userId]);
    $row = $stmt->fetch();
    if (!$row) {
        fail('Utilisateur introuvable.', 404);
    }

    return $row;
}

function adminCreateUser(array $input): array
{
    $username = normalizeUsername((string)($input['username'] ?? ''));
    $password = (string)($input['password'] ?? '');
    validatePassword($password);

    $displayName = trim((string)($input['display_name'] ?? ''));
    if ($displayName === '') {
        $displayName = null;
    } elseif (mb_strlen($displayName) > 100) {
        fail('Nom affiche trop long (100 caracteres max).', 422);
    }

    $isActive = !array_key_exists('is_active', $input) || (bool)$input['is_active'];
    $isAdmin = !empty($input['is_admin']);

    $pdo = getUsersPDO();
    $hash = password_hash($password, PASSWORD_DEFAULT);

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO users (username, password_hash, display_name, is_active, is_admin)
             VALUES (:username, :password_hash, :display_name, :is_active, :is_admin)'
        );
        $stmt->execute([
            'username' => $username,
            'password_hash' => $hash,
            'display_name' => $displayName,
            'is_active' => $isActive ? 1 : 0,
            'is_admin' => $isAdmin ? 1 : 0,
        ]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            fail('Ce pseudo est deja utilise.', 409);
        }
        throw $e;
    }

    $userId = (int)$pdo->lastInsertId();
    $counts = projectCountByOwner();
    $payload = adminUserRowToPayload(assertAdminUserExists($userId), $counts);
    $payload['one_time_password'] = $password;

    adminAuditLog('user_create', 'user', $userId, [
        'username' => $username,
        'is_admin' => $isAdmin,
    ]);

    return $payload;
}

function adminUpdateUser(int $userId, array $input): array
{
    $currentId = getCurrentUserId();
    $pdo = getUsersPDO();
    $row = assertAdminUserExists($userId);

    $newActive = array_key_exists('is_active', $input)
        ? ((bool)$input['is_active'] ? 1 : 0)
        : (int)$row['is_active'];
    $newAdmin = array_key_exists('is_admin', $input)
        ? ((bool)$input['is_admin'] ? 1 : 0)
        : (int)$row['is_admin'];

    if ($userId === $currentId && $newAdmin === 0) {
        $adminCount = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE is_admin = 1')->fetchColumn();
        if ($adminCount <= 1) {
            fail('Impossible de retirer le dernier administrateur.', 422);
        }
    }

    if ($userId === $currentId && $newActive === 0) {
        fail('Vous ne pouvez pas desactiver votre propre compte.', 422);
    }

    $newUsername = $row['username'];
    if (array_key_exists('username', $input) && trim((string)$input['username']) !== '') {
        $newUsername = normalizeUsername((string)$input['username']);
        if ($newUsername !== $row['username']) {
            $check = $pdo->prepare('SELECT id FROM users WHERE username = :username AND id <> :id LIMIT 1');
            $check->execute(['username' => $newUsername, 'id' => $userId]);
            if ($check->fetchColumn()) {
                fail('Ce pseudo est deja utilise.', 409);
            }
        }
    }

    $displayName = $row['display_name'];
    if (array_key_exists('display_name', $input)) {
        $displayName = trim((string)$input['display_name']);
        if ($displayName === '') {
            $displayName = null;
        } elseif (mb_strlen($displayName) > 100) {
            fail('Nom affiche trop long (100 caracteres max).', 422);
        }
    }

    $newPassword = !empty($input['password']) ? (string)$input['password'] : null;

    if ($newPassword !== null) {
        $update = $pdo->prepare(
            'UPDATE users
             SET username = :username, display_name = :display_name,
                 is_active = :is_active, is_admin = :is_admin
             WHERE id = :id'
        );
        $update->execute([
            'username' => $newUsername,
            'display_name' => $displayName,
            'is_active' => $newActive,
            'is_admin' => $newAdmin,
            'id' => $userId,
        ]);
        adminSetUserPasswordHash($userId, $newPassword);
    } else {
        $update = $pdo->prepare(
            'UPDATE users
             SET username = :username, display_name = :display_name,
                 is_active = :is_active, is_admin = :is_admin
             WHERE id = :id'
        );
        $update->execute([
            'username' => $newUsername,
            'display_name' => $displayName,
            'is_active' => $newActive,
            'is_admin' => $newAdmin,
            'id' => $userId,
        ]);
    }

    if ($userId === $currentId) {
        $_SESSION[USER_SESSION_NAME_KEY] = $newUsername;
        $_SESSION[USER_SESSION_ADMIN_KEY] = $newAdmin === 1;
    }

    $fresh = assertAdminUserExists($userId);
    $counts = projectCountByOwner();

    adminAuditLog('user_update', 'user', $userId, [
        'username' => $newUsername,
        'is_active' => $newActive === 1,
        'is_admin' => $newAdmin === 1,
        'password_changed' => $newPassword !== null,
    ]);

    $result = adminUserRowToPayload($fresh, $counts);
    if ($newPassword !== null) {
        $result['one_time_password'] = $newPassword;
    }

    return $result;
}

function adminDeleteUser(int $userId, bool $deleteProjects): void
{
    $currentId = getCurrentUserId();
    if ($userId === $currentId) {
        fail('Vous ne pouvez pas supprimer votre propre compte.', 422);
    }

    assertAdminUserExists($userId);

    adminAuditLog('user_delete', 'user', $userId, [
        'delete_projects' => $deleteProjects,
    ]);

    $pdo = getPDO();
    if ($deleteProjects) {
        $stmt = $pdo->prepare(
            'SELECT id FROM projects WHERE owner_user_id = :owner_id AND archived_at IS NULL'
        );
        $stmt->execute(['owner_id' => $userId]);
        foreach ($stmt->fetchAll() as $projectRow) {
            adminDeleteProject((int)$projectRow['id']);
        }
    } else {
        $stmt = $pdo->prepare(
            'UPDATE projects SET owner_user_id = NULL WHERE owner_user_id = :owner_id'
        );
        $stmt->execute(['owner_id' => $userId]);
    }

    $del = getUsersPDO()->prepare('DELETE FROM users WHERE id = :id');
    $del->execute(['id' => $userId]);
    if ($del->rowCount() === 0) {
        fail('Utilisateur introuvable.', 404);
    }
}

function adminCreateProject(string $name, ?int $ownerUserId): array
{
    if ($ownerUserId !== null) {
        assertAdminUserExists($ownerUserId);
    }

    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'INSERT INTO projects (name, owner_user_id) VALUES (:name, :owner_id)'
    );
    if ($ownerUserId === null) {
        $stmt->bindValue(':owner_id', null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(':owner_id', $ownerUserId, PDO::PARAM_INT);
    }
    $stmt->bindValue(':name', $name, PDO::PARAM_STR);
    $stmt->execute();

    $projectId = (int)$pdo->lastInsertId();
    $dir = UPLOAD_ROOT . '/projects/' . $projectId;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    adminAuditLog('project_create', 'project', $projectId, [
        'name' => $name,
        'owner_user_id' => $ownerUserId,
    ]);

    return adminProjectPayload($projectId);
}

function normalizeProjectOwnerId(mixed $ownerRaw): ?int
{
    if ($ownerRaw === null || $ownerRaw === '') {
        return null;
    }

    $ownerId = (int)$ownerRaw;

    return $ownerId > 0 ? $ownerId : null;
}

function adminUpdateProject(int $projectId, array $input): array
{
    assertProjectExists($projectId);
    $pdo = getPDO();

    if (array_key_exists('name', $input)) {
        $name = normalizeProjectName((string)$input['name']);
        $stmt = $pdo->prepare(
            'UPDATE projects SET name = :name WHERE id = :id AND archived_at IS NULL'
        );
        $stmt->execute(['name' => $name, 'id' => $projectId]);
    }

    if (array_key_exists('owner_user_id', $input)) {
        $oldOwnerStmt = $pdo->prepare(
            'SELECT owner_user_id FROM projects WHERE id = :id AND archived_at IS NULL LIMIT 1'
        );
        $oldOwnerStmt->execute(['id' => $projectId]);
        $oldOwnerId = normalizeProjectOwnerId($oldOwnerStmt->fetchColumn());

        $ownerId = normalizeProjectOwnerId($input['owner_user_id']);
        if ($ownerId !== null) {
            assertAdminUserExists($ownerId);
        }
        $stmt = $pdo->prepare(
            'UPDATE projects SET owner_user_id = :owner_id WHERE id = :id AND archived_at IS NULL'
        );
        if ($ownerId === null) {
            $stmt->bindValue(':owner_id', null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(':owner_id', $ownerId, PDO::PARAM_INT);
        }
        $stmt->bindValue(':id', $projectId, PDO::PARAM_INT);
        $stmt->execute();

        if ($oldOwnerId !== $ownerId) {
            adminAuditLog('project_owner_change', 'project', $projectId, [
                'old_owner_user_id' => $oldOwnerId,
                'new_owner_user_id' => $ownerId,
            ]);
        }
    }

    touchProject($projectId);

    return adminProjectPayload($projectId);
}

function adminDeleteProject(int $projectId): void
{
    $pdo = getPDO();
    $nameStmt = $pdo->prepare('SELECT name FROM projects WHERE id = :id AND archived_at IS NULL LIMIT 1');
    $nameStmt->execute(['id' => $projectId]);
    $projectName = $nameStmt->fetchColumn();

    $stmt = $pdo->prepare(
        'DELETE FROM projects WHERE id = :id AND archived_at IS NULL'
    );
    $stmt->execute(['id' => $projectId]);

    if ($stmt->rowCount() === 0) {
        fail('Projet introuvable.', 404);
    }

    adminAuditLog('project_delete', 'project', $projectId, [
        'name' => $projectName !== false ? (string)$projectName : null,
    ]);

    deleteDirectory(UPLOAD_ROOT . '/projects/' . $projectId);
}

function adminProjectPayload(int $projectId): array
{
    $stmt = getPDO()->prepare(
        'SELECT id, name, owner_user_id, created_at, updated_at
         FROM projects WHERE id = :id LIMIT 1'
    );
    $stmt->execute(['id' => $projectId]);
    $row = $stmt->fetch();
    if (!$row) {
        fail('Projet introuvable.', 404);
    }

    $ownerId = normalizeProjectOwnerId($row['owner_user_id']);
    $ownerUsername = null;
    if ($ownerId !== null) {
        $u = getUsersPDO()->prepare('SELECT username FROM users WHERE id = :id LIMIT 1');
        $u->execute(['id' => $ownerId]);
        $ownerUsername = $u->fetchColumn() ?: null;
    }

    $counts = adminProjectFileCounts($projectId);

    return [
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'owner_user_id' => $ownerId,
        'owner_username' => $ownerUsername,
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
        'template_count' => $counts['templates'],
        'csv_count' => $counts['csv'],
        'font_count' => $counts['fonts'],
    ];
}

function adminProjectFileCounts(int $projectId): array
{
    $pdo = getPDO();
    $stmtT = $pdo->prepare('SELECT COUNT(*) FROM project_templates WHERE project_id = :id');
    $stmtT->execute(['id' => $projectId]);
    $templates = (int)$stmtT->fetchColumn();

    $stmtC = $pdo->prepare('SELECT COUNT(*) FROM project_csv_imports WHERE project_id = :id');
    $stmtC->execute(['id' => $projectId]);
    $csv = (int)$stmtC->fetchColumn();

    $stmtF = $pdo->prepare('SELECT COUNT(*) FROM project_fonts WHERE project_id = :id');
    $stmtF->execute(['id' => $projectId]);
    $fonts = (int)$stmtF->fetchColumn();

    return ['templates' => $templates, 'csv' => $csv, 'fonts' => $fonts];
}

function serveProjectFile(): void
{
    if (!isUserAuthenticated()) {
        failPlain('Connexion requise.', 401);
    }

    $projectId = (int)($_GET['project_id'] ?? 0);
    $path = str_replace('\\', '/', (string)($_GET['path'] ?? ''));
    if ($projectId <= 0 || $path === '') {
        failPlain('Parametres invalides.', 422);
    }

    if (isCurrentUserAdmin()) {
        $stmt = getPDO()->prepare(
            'SELECT id FROM projects WHERE id = :id AND archived_at IS NULL LIMIT 1'
        );
        $stmt->execute(['id' => $projectId]);
        if (!$stmt->fetchColumn()) {
            failPlain('Projet introuvable.', 404);
        }
    } elseif (function_exists('userCanAccessProject') && projectSharingAvailable()) {
        if (!userCanAccessProject($projectId)) {
            failPlain('Acces refuse.', 403);
        }
    } elseif (!userOwnsProject($projectId)) {
        failPlain('Acces refuse.', 403);
    }

    $pattern = '#^projects/' . $projectId . '/(templates|csv|fonts)/[a-f0-9]{32}\.(pdf|csv|json|ttf|otf)$#';
    if (!preg_match($pattern, $path)) {
        failPlain('Chemin invalide.', 400);
    }

    $absolute = UPLOAD_ROOT . '/' . ltrim($path, '/');
    if (!is_file($absolute) || !is_readable($absolute)) {
        failPlain('Fichier introuvable.', 404);
    }

    $ext = strtolower(pathinfo($absolute, PATHINFO_EXTENSION));
    $mimeMap = [
        'pdf' => 'application/pdf',
        'csv' => 'text/csv; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
    ];
    $mime = $mimeMap[$ext] ?? (mime_content_type($absolute) ?: 'application/octet-stream');

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string)filesize($absolute));
    header('Content-Disposition: inline; filename="' . basename($absolute) . '"');
    readfile($absolute);
    exit;
}

