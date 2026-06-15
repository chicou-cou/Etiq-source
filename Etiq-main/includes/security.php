<?php
declare(strict_types=1);

const SETTING_MAX_BYTES = 524288;
const LAST_CSV_MAX_ROWS = 5000;
const ALLOWED_SETTING_KEYS = ['lastCsv'];

function appDebug(): bool
{
    return defined('APP_DEBUG') && APP_DEBUG;
}

function sendSecurityHeaders(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Cache-Control: no-store');
    header(
        "Content-Security-Policy: default-src 'self'; "
        . "script-src 'self'; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data: blob:; connect-src 'self'; font-src 'self' data: blob:; "
        . "worker-src 'self' blob:; frame-ancestors 'self'; base-uri 'self'; form-action 'self'"
    );

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    if ($secure) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function failPlain(string $message, int $status = 400): void
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}

function safeServerError(Throwable $e): string
{
    error_log($e->getMessage());

    return appDebug() ? $e->getMessage() : 'Erreur serveur.';
}

function normalizeProjectName(string $name): string
{
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    if ($name === '') {
        fail('Le nom du projet est obligatoire.', 422);
    }
    if (mb_strlen($name) > 150) {
        fail('Le nom du projet est trop long (150 caracteres max).', 422);
    }

    return $name;
}

function assertProjectExists(int $projectId): void
{
    if (isCurrentUserAdmin()) {
        $stmt = getPDO()->prepare(
            'SELECT id FROM projects WHERE id = :id AND archived_at IS NULL LIMIT 1'
        );
        $stmt->execute(['id' => $projectId]);
        if (!$stmt->fetchColumn()) {
            fail('Projet introuvable.', 404);
        }

        return;
    }

    if (function_exists('userCanAccessProject') && projectSharingAvailable()) {
        if (!userCanAccessProject($projectId)) {
            fail('Projet introuvable.', 404);
        }

        return;
    }

    $stmt = getPDO()->prepare(
        'SELECT id FROM projects
         WHERE id = :id AND archived_at IS NULL AND owner_user_id = :owner_id
         LIMIT 1'
    );
    $stmt->execute([
        'id' => $projectId,
        'owner_id' => getCurrentUserId(),
    ]);
    if (!$stmt->fetchColumn()) {
        fail('Projet introuvable.', 404);
    }
}

function assertAllowedSettingKey(string $key): void
{
    if (!in_array($key, ALLOWED_SETTING_KEYS, true)) {
        fail('Cle de reglage non autorisee.', 422);
    }
}

function validateSettingValue(string $key, $value): void
{
    $encoded = json_encode($value, JSON_UNESCAPED_UNICODE);
    if ($encoded === false) {
        fail('Valeur de reglage invalide.', 422);
    }
    if (strlen($encoded) > SETTING_MAX_BYTES) {
        fail('Reglage trop volumineux.', 413);
    }

    if ($key === 'lastCsv' && is_array($value)) {
        $rows = $value['rows'] ?? [];
        if (is_array($rows) && count($rows) > LAST_CSV_MAX_ROWS) {
            fail('Trop de lignes CSV a enregistrer (' . LAST_CSV_MAX_ROWS . ' max).', 413);
        }
    }
}

function assertSafeRelativePath(string $relativePath, int $projectId): void
{
    $path = str_replace('\\', '/', $relativePath);
    $pattern = '#^projects/' . $projectId . '/(templates|csv|fonts)/[a-f0-9]{32}\.(pdf|csv|json|ttf|otf)$#';
    if (!preg_match($pattern, $path)) {
        fail('Chemin de fichier invalide.', 400);
    }
}

function validatePdfFile(string $absolutePath): void
{
    $handle = fopen($absolutePath, 'rb');
    if ($handle === false) {
        fail('Impossible de lire le PDF.', 422);
    }
    $header = fread($handle, 5);
    fclose($handle);
    if ($header !== '%PDF-') {
        fail('Le fichier n est pas un PDF valide.', 422);
    }
}

function fileUrl(string $relativePath, int $projectId): string
{
    $path = str_replace('\\', '/', ltrim($relativePath, '/\\'));

    return 'api.php?' . http_build_query([
        'action' => 'project_file',
        'project_id' => $projectId,
        'path' => $path,
    ], '', '&', PHP_QUERY_RFC3986);
}

const USER_SESSION_KEY = 'etiquettes_user_id';
const USER_SESSION_NAME_KEY = 'etiquettes_username';
const USER_SESSION_ADMIN_KEY = 'etiquettes_is_admin';
const SESSION_LIFETIME_DAYS = 14;
const CSRF_SESSION_KEY = 'etiquettes_csrf';

/** Actions POST sans jeton CSRF (connexion publique). */
const CSRF_EXEMPT_ACTIONS = ['login', 'register'];

function ensureCsrfToken(): string
{
    bootstrapUserSession();
    if (empty($_SESSION[CSRF_SESSION_KEY])) {
        $_SESSION[CSRF_SESSION_KEY] = bin2hex(random_bytes(32));
    }

    return (string)$_SESSION[CSRF_SESSION_KEY];
}

function csrfToken(): string
{
    return ensureCsrfToken();
}

function readSubmittedCsrfToken(): string
{
    $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (is_string($header) && $header !== '') {
        return trim($header);
    }

    $post = $_POST['csrf_token'] ?? '';

    return is_string($post) ? trim($post) : '';
}

function requireCsrfToken(): void
{
    $expected = ensureCsrfToken();
    $submitted = readSubmittedCsrfToken();
    if ($submitted === '' || !hash_equals($expected, $submitted)) {
        fail('Jeton CSRF invalide ou manquant.', 403);
    }
}

function enforceCsrfForApiAction(string $action): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    if (in_array($action, CSRF_EXEMPT_ACTIONS, true)) {
        return;
    }
    requireCsrfToken();
}

$userActivityFile = __DIR__ . '/user_activity.php';
if (is_file($userActivityFile)) {
    require_once $userActivityFile;
} else {
    if (!defined('USER_DB_SESSION_TOKEN_KEY')) {
        define('USER_DB_SESSION_TOKEN_KEY', 'etiquettes_session_token');
    }

    function sessionHasUser(): bool
    {
        return !empty($_SESSION[USER_SESSION_KEY]);
    }

    function userTrackingAvailable(): bool
    {
        return false;
    }

    function recordUserLogin(int $userId): void
    {
    }

    function ensureValidDbSession(): void
    {
    }

    function touchUserSession(): void
    {
    }

    function revokeDbSession(?string $token): void
    {
    }

    function getAdminUserActivity(int $userId): array
    {
        return [
            'tracking_enabled' => false,
            'message' => 'Fichier user_activity.php manquant sur le serveur.',
            'last_login' => null,
            'login_history' => [],
            'active_sessions' => [],
        ];
    }

    function adminRevokeUserSession(int $sessionId): void
    {
    }

    function lastLoginSummaryFromRow(array $row): ?array
    {
        return null;
    }
}

/** @return list<array{id: int, username: string, display_name: ?string}> */
function searchUsersByUsername(string $query, int $excludeUserId, int $limit = 15): array
{
    $query = strtolower(trim($query));
    if (strlen($query) < 2) {
        return [];
    }

    $limit = max(1, min(50, $limit));
    $like = '%' . $query . '%';
    $stmt = getUsersPDO()->prepare(
        'SELECT id, username, display_name
         FROM users
         WHERE is_active = 1 AND id != :me AND username LIKE :q
         ORDER BY username ASC
         LIMIT ' . $limit
    );
    $stmt->execute(['me' => $excludeUserId, 'q' => $like]);

    $results = [];
    foreach ($stmt->fetchAll() as $row) {
        $results[] = [
            'id' => (int)$row['id'],
            'username' => (string)$row['username'],
            'display_name' => $row['display_name'] !== null ? (string)$row['display_name'] : null,
        ];
    }

    return $results;
}

function bootstrapUserSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (sessionHasUser()) {
            ensureValidDbSession();
            touchUserSession();
        }

        return;
    }

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME_DAYS * 86400,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_name('etiquettes_sid');
    session_start();

    if (sessionHasUser()) {
        ensureValidDbSession();
        touchUserSession();
    }
}

function publicRegistrationAllowed(): bool
{
    return defined('ALLOW_PUBLIC_REGISTER') && ALLOW_PUBLIC_REGISTER;
}

function authClientIp(): string
{
    if (function_exists('clientIpAddress')) {
        return clientIpAddress();
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'unknown';
}

function loginRateLimitFile(): string
{
    return APP_ROOT . '/cache/login_rate_limit.json';
}

/** @return array<string, array{count: int, first_at: int, locked_until: int}> */
function readLoginRateLimitStore(): array
{
    $path = loginRateLimitFile();
    if (!is_file($path)) {
        return [];
    }
    $raw = @file_get_contents($path);
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);

    return is_array($data) ? $data : [];
}

/** @param array<string, array{count: int, first_at: int, locked_until: int}> $store */
function writeLoginRateLimitStore(array $store): void
{
    $dir = dirname(loginRateLimitFile());
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    @file_put_contents(loginRateLimitFile(), json_encode($store, JSON_UNESCAPED_UNICODE));
}

function assertLoginRateLimitAllowed(): void
{
    $ip = authClientIp();
    $now = time();
    $store = readLoginRateLimitStore();
    $entry = $store[$ip] ?? null;

    if (!is_array($entry)) {
        return;
    }

    $lockedUntil = (int)($entry['locked_until'] ?? 0);
    if ($lockedUntil > $now) {
        $minutes = max(1, (int)ceil(($lockedUntil - $now) / 60));
        fail('Trop de tentatives. Reessayez dans ' . $minutes . ' minute(s).', 429);
    }

    $firstAt = (int)($entry['first_at'] ?? 0);
    $window = defined('LOGIN_RATE_LIMIT_WINDOW_SEC') ? (int)LOGIN_RATE_LIMIT_WINDOW_SEC : 900;
    if ($firstAt > 0 && ($now - $firstAt) > $window) {
        unset($store[$ip]);
        writeLoginRateLimitStore($store);
    }
}

function recordLoginFailure(): void
{
    $ip = authClientIp();
    $now = time();
    $max = defined('LOGIN_RATE_LIMIT_MAX') ? max(1, (int)LOGIN_RATE_LIMIT_MAX) : 5;
    $window = defined('LOGIN_RATE_LIMIT_WINDOW_SEC') ? (int)LOGIN_RATE_LIMIT_WINDOW_SEC : 900;
    $store = readLoginRateLimitStore();
    $entry = $store[$ip] ?? ['count' => 0, 'first_at' => $now, 'locked_until' => 0];

    if (($now - (int)$entry['first_at']) > $window) {
        $entry = ['count' => 0, 'first_at' => $now, 'locked_until' => 0];
    }

    $entry['count'] = (int)$entry['count'] + 1;
    if ($entry['count'] >= $max) {
        $entry['locked_until'] = $now + $window;
    }

    $store[$ip] = $entry;
    writeLoginRateLimitStore($store);
}

function clearLoginFailures(): void
{
    $ip = authClientIp();
    $store = readLoginRateLimitStore();
    if (!isset($store[$ip])) {
        return;
    }
    unset($store[$ip]);
    writeLoginRateLimitStore($store);
}

function invalidateUserSession(): void
{
    if (function_exists('revokeDbSession')) {
        revokeDbSession((string)($_SESSION[USER_DB_SESSION_TOKEN_KEY] ?? ''));
    }
    unset(
        $_SESSION[USER_SESSION_KEY],
        $_SESSION[USER_SESSION_NAME_KEY],
        $_SESSION[USER_SESSION_ADMIN_KEY]
    );
    if (defined('USER_DB_SESSION_TOKEN_KEY')) {
        unset($_SESSION[USER_DB_SESSION_TOKEN_KEY]);
    }
    if (defined('USER_ACTIVITY_TOUCH_KEY')) {
        unset($_SESSION[USER_ACTIVITY_TOUCH_KEY]);
    }
}

/** @return ?array{id: int, username: string, display_name: ?string, is_active: int, is_admin: int}> */
function fetchAuthenticatedUserRow(bool $forceRefresh = false): ?array
{
    static $cached = null;
    static $loaded = false;

    if ($forceRefresh) {
        $loaded = false;
        $cached = null;
    }

    if ($loaded) {
        return $cached;
    }

    $loaded = true;
    bootstrapUserSession();

    if (!sessionHasUser()) {
        $cached = null;

        return null;
    }

    $stmt = getUsersPDO()->prepare(
        'SELECT id, username, display_name, is_active, is_admin
         FROM users
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute(['id' => (int)$_SESSION[USER_SESSION_KEY]]);
    $row = $stmt->fetch();

    if (!$row || !(int)$row['is_active']) {
        invalidateUserSession();
        $cached = null;

        return null;
    }

    $_SESSION[USER_SESSION_ADMIN_KEY] = (int)$row['is_admin'] === 1;
    $cached = $row;

    return $cached;
}

function isUserAuthenticated(): bool
{
    return fetchAuthenticatedUserRow() !== null;
}

function requireUserAuth(): void
{
    if (!isUserAuthenticated()) {
        fail('Connexion requise.', 401);
    }
}

function getCurrentUserId(): int
{
    requireUserAuth();
    $row = fetchAuthenticatedUserRow();

    return (int)($row['id'] ?? $_SESSION[USER_SESSION_KEY]);
}

function isCurrentUserAdmin(): bool
{
    $row = fetchAuthenticatedUserRow();

    return $row !== null && (int)$row['is_admin'] === 1;
}

function requireAdminAuth(): void
{
    requireUserAuth();
    if (!isCurrentUserAdmin()) {
        fail('Acces administrateur requis.', 403);
    }
}

function normalizeUsername(string $username): string
{
    $username = strtolower(trim($username));
    if ($username === '') {
        fail('Pseudo obligatoire.', 422);
    }
    if (strlen($username) < 3 || strlen($username) > 80) {
        fail('Le pseudo doit faire entre 3 et 80 caracteres.', 422);
    }
    if (!preg_match('/^[a-z0-9_-]+$/', $username)) {
        fail('Le pseudo ne peut contenir que lettres, chiffres, _ et -.', 422);
    }

    return $username;
}

require_once __DIR__ . '/schema_util.php';
require_once __DIR__ . '/project_sharing.php';
require_once __DIR__ . '/template_chat.php';

$adminSocialFile = __DIR__ . '/admin_social.php';
if (is_file($adminSocialFile)) {
    require_once $adminSocialFile;
}

function validatePassword(string $password): void
{
    $minLen = defined('PASSWORD_MIN_LENGTH') ? max(8, (int)PASSWORD_MIN_LENGTH) : 10;
    if (strlen($password) < $minLen) {
        fail('Le mot de passe doit faire au moins ' . $minLen . ' caracteres.', 422);
    }
    if (strlen($password) > 200) {
        fail('Mot de passe trop long.', 422);
    }
    if (!preg_match('/[a-zA-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
        fail('Le mot de passe doit contenir au moins une lettre et un chiffre.', 422);
    }
}

/** Vérification minimale à la connexion (les anciens comptes peuvent avoir un MDP plus faible). */
function assertLoginPasswordPresent(string $password): void
{
    if ($password === '') {
        fail('Mot de passe obligatoire.', 422);
    }
    if (strlen($password) > 200) {
        fail('Mot de passe trop long.', 422);
    }
}

/** @return array{id: int, username: string, display_name: ?string, is_admin: bool} */
function userPublicPayloadFromRow(array $row): array
{
    $displayName = $row['display_name'] ?? null;
    if ($displayName !== null) {
        $displayName = trim((string)$displayName);
        if ($displayName === '') {
            $displayName = null;
        }
    }

    return [
        'id' => (int)$row['id'],
        'username' => (string)$row['username'],
        'display_name' => $displayName,
        'is_admin' => (int)($row['is_admin'] ?? 0) === 1,
    ];
}

function currentUserPayload(): ?array
{
    $row = fetchAuthenticatedUserRow();
    if ($row === null) {
        return null;
    }

    return userPublicPayloadFromRow($row);
}

function establishUserSession(array $row): array
{
    bootstrapUserSession();
    session_regenerate_id(true);
    $_SESSION[USER_SESSION_KEY] = (int)$row['id'];
    $_SESSION[USER_SESSION_NAME_KEY] = (string)$row['username'];
    $_SESSION[USER_SESSION_ADMIN_KEY] = (int)($row['is_admin'] ?? 0) === 1;
    $_SESSION[CSRF_SESSION_KEY] = bin2hex(random_bytes(32));

    try {
        recordUserLogin((int)$row['id']);
    } catch (Throwable $e) {
        error_log('establishUserSession: ' . $e->getMessage());
    }

    return userPublicPayloadFromRow($row);
}

function updateUserProfile(int $userId, string $displayName): array
{
    $displayName = trim($displayName);
    if ($displayName === '') {
        $displayName = null;
    } elseif (mb_strlen($displayName) > 100) {
        fail('Nom affiche trop long (100 caracteres max).', 422);
    }

    $stmt = getUsersPDO()->prepare(
        'UPDATE users SET display_name = :display_name WHERE id = :id AND is_active = 1'
    );
    $stmt->execute([
        'display_name' => $displayName,
        'id' => $userId,
    ]);

    if ($stmt->rowCount() === 0) {
        fail('Utilisateur introuvable.', 404);
    }

    $payload = currentUserPayload();
    if ($payload === null) {
        fail('Session invalide.', 401);
    }

    return $payload;
}

function changeUserPassword(int $userId, string $currentPassword, string $newPassword): void
{
    if ($currentPassword === '') {
        fail('Mot de passe actuel obligatoire.', 422);
    }
    validatePassword($newPassword);

    $stmt = getUsersPDO()->prepare(
        'SELECT password_hash, is_active FROM users WHERE id = :id LIMIT 1'
    );
    $stmt->execute(['id' => $userId]);
    $row = $stmt->fetch();

    if (!$row || !(int)$row['is_active']) {
        fail('Utilisateur introuvable.', 404);
    }

    if (!password_verify($currentPassword, (string)$row['password_hash'])) {
        fail('Mot de passe actuel incorrect.', 401);
    }

    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $update = getUsersPDO()->prepare(
        'UPDATE users SET password_hash = :password_hash WHERE id = :id'
    );
    $update->execute([
        'password_hash' => $hash,
        'id' => $userId,
    ]);
}

function loginUser(string $username, string $password): array
{
    assertLoginRateLimitAllowed();
    $username = normalizeUsername($username);
    assertLoginPasswordPresent($password);

    $stmt = getUsersPDO()->prepare(
        'SELECT id, username, display_name, password_hash, is_active, is_admin
         FROM users
         WHERE username = :username
         LIMIT 1'
    );
    $stmt->execute(['username' => $username]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($password, (string)$row['password_hash'])) {
        recordLoginFailure();
        fail('Pseudo ou mot de passe incorrect.', 401);
    }

    if (!(int)$row['is_active']) {
        recordLoginFailure();
        fail('Compte desactive.', 403);
    }

    clearLoginFailures();
    $payload = establishUserSession($row);
    fetchAuthenticatedUserRow(true);

    return $payload;
}

function registerUser(string $username, string $password): array
{
    if (!publicRegistrationAllowed()) {
        fail('Inscription publique desactivee. Contactez un administrateur.', 403);
    }

    assertLoginRateLimitAllowed();
    $username = normalizeUsername($username);
    validatePassword($password);

    $pdo = getUsersPDO();
    $hash = password_hash($password, PASSWORD_DEFAULT);

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO users (username, password_hash) VALUES (:username, :password_hash)'
        );
        $stmt->execute([
            'username' => $username,
            'password_hash' => $hash,
        ]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            fail('Ce pseudo est deja utilise.', 409);
        }
        throw $e;
    }

    return loginUser($username, $password);
}

function logoutUser(): void
{
    bootstrapUserSession();
    revokeDbSession((string)($_SESSION[USER_DB_SESSION_TOKEN_KEY] ?? ''));
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
