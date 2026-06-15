<?php
declare(strict_types=1);

const USER_DB_SESSION_TOKEN_KEY = 'etiquettes_session_token';
const USER_ACTIVITY_TOUCH_KEY = 'etiquettes_activity_touch';
const LOGIN_EVENTS_KEEP = 100;
const GEO_CACHE_TTL = 86400;

function geoCacheFile(): string
{
    return APP_ROOT . '/cache/ip_geo.json';
}

function clientIpAddress(): string
{
    $candidates = [
        $_SERVER['HTTP_CF_CONNECTING_IP'] ?? null,
        $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null,
        $_SERVER['HTTP_X_REAL_IP'] ?? null,
        $_SERVER['REMOTE_ADDR'] ?? null,
    ];

    foreach ($candidates as $value) {
        if (!is_string($value) || trim($value) === '') {
            continue;
        }
        if (strpos($value, ',') !== false) {
            $value = trim(explode(',', $value)[0]);
        }
        if (filter_var($value, FILTER_VALIDATE_IP)) {
            return $value;
        }
    }

    return '';
}

function isPrivateOrLocalIp(string $ip): bool
{
    if ($ip === '' || $ip === '127.0.0.1' || $ip === '::1') {
        return true;
    }

    return filter_var(
        $ip,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    ) === false;
}

function parseDeviceLabel(string $userAgent): string
{
    $ua = trim(substr($userAgent, 0, 500));
    if ($ua === '') {
        return 'Appareil inconnu';
    }

    $os = 'Appareil';
    if (preg_match('/Windows NT/i', $ua)) {
        $os = 'Windows';
    } elseif (preg_match('/iPhone/i', $ua)) {
        $os = 'iPhone';
    } elseif (preg_match('/iPad/i', $ua)) {
        $os = 'iPad';
    } elseif (preg_match('/Android/i', $ua)) {
        $os = 'Android';
    } elseif (preg_match('/Mac OS X|Macintosh/i', $ua)) {
        $os = 'macOS';
    } elseif (preg_match('/Linux/i', $ua)) {
        $os = 'Linux';
    }

    $browser = '';
    if (preg_match('/Edg\//i', $ua)) {
        $browser = 'Edge';
    } elseif (preg_match('/OPR\//i', $ua) || preg_match('/Opera/i', $ua)) {
        $browser = 'Opera';
    } elseif (preg_match('/Firefox\//i', $ua)) {
        $browser = 'Firefox';
    } elseif (preg_match('/Chrome\//i', $ua)) {
        $browser = 'Chrome';
    } elseif (preg_match('/Safari\//i', $ua)) {
        $browser = 'Safari';
    }

    return $browser !== '' ? $os . ' · ' . $browser : $os;
}

function readGeoCache(): array
{
    if (!is_file(geoCacheFile())) {
        return [];
    }
    $raw = @file_get_contents(geoCacheFile());
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);

    return is_array($data) ? $data : [];
}

function writeGeoCache(array $cache): void
{
    $dir = dirname(geoCacheFile());
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    @file_put_contents(geoCacheFile(), json_encode($cache, JSON_UNESCAPED_UNICODE));
}

function ipGeolocationEnabled(): bool
{
    return defined('ALLOW_IP_GEOLOOKUP') && ALLOW_IP_GEOLOOKUP;
}

function resolveIpGeo(string $ip): array
{
    $empty = [
        'country' => null,
        'region' => null,
        'city' => null,
        'latitude' => null,
        'longitude' => null,
        'location_label' => 'Localisation inconnue',
    ];

    if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
        return $empty;
    }

    if (isPrivateOrLocalIp($ip)) {
        $empty['location_label'] = 'Réseau local';

        return $empty;
    }

    if (!ipGeolocationEnabled()) {
        $empty['location_label'] = 'Géolocalisation désactivée';

        return $empty;
    }

    $now = time();
    $cache = readGeoCache();
    if (isset($cache[$ip]) && ($now - (int)($cache[$ip]['ts'] ?? 0)) < GEO_CACHE_TTL) {
        return $cache[$ip]['data'];
    }

    $url = 'http://ip-api.com/json/' . rawurlencode($ip)
        . '?fields=status,country,regionName,city,lat,lon,query&lang=fr';

    $context = stream_context_create([
        'http' => [
            'timeout' => 3,
            'header' => "User-Agent: EtiquettesApp/1.0\r\n",
        ],
    ]);

    $raw = @file_get_contents($url, false, $context);
    $payload = is_string($raw) ? json_decode($raw, true) : null;

    if (!is_array($payload) || ($payload['status'] ?? '') !== 'success') {
        return $empty;
    }

    $country = trim((string)($payload['country'] ?? '')) ?: null;
    $region = trim((string)($payload['regionName'] ?? '')) ?: null;
    $city = trim((string)($payload['city'] ?? '')) ?: null;
    $lat = isset($payload['lat']) ? (float)$payload['lat'] : null;
    $lon = isset($payload['lon']) ? (float)$payload['lon'] : null;

    $parts = array_filter([$city, $region, $country], static fn ($v) => $v !== null && $v !== '');
    $label = $parts ? implode(', ', $parts) : 'Localisation inconnue';

    $data = [
        'country' => $country,
        'region' => $region,
        'city' => $city,
        'latitude' => $lat,
        'longitude' => $lon,
        'location_label' => $label,
    ];

    $cache[$ip] = ['ts' => $now, 'data' => $data];
    if (count($cache) > 500) {
        uasort($cache, static fn ($a, $b) => ($b['ts'] ?? 0) <=> ($a['ts'] ?? 0));
        $cache = array_slice($cache, 0, 400, true);
    }
    writeGeoCache($cache);

    return $data;
}

function formatLocationLabel(?string $city, ?string $region, ?string $country): string
{
    $parts = array_filter([$city, $region, $country], static fn ($v) => $v !== null && trim($v) !== '');

    return $parts ? implode(', ', $parts) : '—';
}

function userTrackingAvailable(): bool
{
    static $available = null;
    if ($available !== null) {
        return $available;
    }

    try {
        $pdo = getUsersPDO();
        $pdo->query(
            'SELECT last_login_ip, last_login_device FROM users LIMIT 1'
        );
        $pdo->query(
            'SELECT device_label FROM user_login_events LIMIT 1'
        );
        $pdo->query(
            'SELECT device_label, last_seen_at FROM user_sessions LIMIT 1'
        );
        $available = true;
    } catch (Throwable $e) {
        $available = false;
    }

    return $available;
}

function recordUserLogin(int $userId): void
{
    if (!userTrackingAvailable()) {
        updateLastLoginOnly($userId);

        return;
    }

    try {
        recordUserLoginTracked($userId);
    } catch (Throwable $e) {
        error_log('recordUserLogin: ' . $e->getMessage());
        updateLastLoginOnly($userId);
    }
}

function updateLastLoginOnly(int $userId): void
{
    try {
        getUsersPDO()->prepare(
            'UPDATE users SET last_login_at = CURRENT_TIMESTAMP WHERE id = :id'
        )->execute(['id' => $userId]);
    } catch (Throwable $e) {
        error_log('updateLastLoginOnly: ' . $e->getMessage());
    }
}

function recordUserLoginTracked(int $userId): void
{
    $ip = clientIpAddress();
    $userAgent = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
    $device = parseDeviceLabel($userAgent);
    $geo = resolveIpGeo($ip);
    $pdo = getUsersPDO();

    $pdo->prepare(
        'INSERT INTO user_login_events
            (user_id, ip_address, user_agent, device_label, country, region, city, latitude, longitude)
         VALUES
            (:user_id, :ip_address, :user_agent, :device_label, :country, :region, :city, :latitude, :longitude)'
    )->execute([
        'user_id' => $userId,
        'ip_address' => $ip !== '' ? $ip : null,
        'user_agent' => $userAgent !== '' ? $userAgent : null,
        'device_label' => $device,
        'country' => $geo['country'],
        'region' => $geo['region'],
        'city' => $geo['city'],
        'latitude' => $geo['latitude'],
        'longitude' => $geo['longitude'],
    ]);

    $pdo->prepare(
        'UPDATE users SET
            last_login_at = CURRENT_TIMESTAMP,
            last_login_ip = :ip_address,
            last_login_user_agent = :user_agent,
            last_login_device = :device_label,
            last_login_country = :country,
            last_login_region = :region,
            last_login_city = :city,
            last_login_latitude = :latitude,
            last_login_longitude = :longitude
         WHERE id = :id'
    )->execute([
        'id' => $userId,
        'ip_address' => $ip !== '' ? $ip : null,
        'user_agent' => $userAgent !== '' ? $userAgent : null,
        'device_label' => $device,
        'country' => $geo['country'],
        'region' => $geo['region'],
        'city' => $geo['city'],
        'latitude' => $geo['latitude'],
        'longitude' => $geo['longitude'],
    ]);

    pruneLoginEvents($userId);

    $token = bin2hex(random_bytes(32));
    $expiresAt = (new DateTimeImmutable('+' . SESSION_LIFETIME_DAYS . ' days'))->format('Y-m-d H:i:s');

    $pdo->prepare(
        'INSERT INTO user_sessions
            (user_id, session_token, ip_address, user_agent, device_label,
             country, region, city, latitude, longitude, expires_at, last_seen_at)
         VALUES
            (:user_id, :session_token, :ip_address, :user_agent, :device_label,
             :country, :region, :city, :latitude, :longitude, :expires_at, CURRENT_TIMESTAMP)'
    )->execute([
        'user_id' => $userId,
        'session_token' => $token,
        'ip_address' => $ip !== '' ? $ip : null,
        'user_agent' => $userAgent !== '' ? $userAgent : null,
        'device_label' => $device,
        'country' => $geo['country'],
        'region' => $geo['region'],
        'city' => $geo['city'],
        'latitude' => $geo['latitude'],
        'longitude' => $geo['longitude'],
        'expires_at' => $expiresAt,
    ]);

    $_SESSION[USER_DB_SESSION_TOKEN_KEY] = $token;
    $_SESSION[USER_ACTIVITY_TOUCH_KEY] = time();
}

function pruneLoginEvents(int $userId): void
{
    $pdo = getUsersPDO();
    $stmt = $pdo->prepare(
        'SELECT id FROM user_login_events WHERE user_id = :user_id ORDER BY created_at DESC, id DESC'
    );
    $stmt->execute(['user_id' => $userId]);
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (count($ids) <= LOGIN_EVENTS_KEEP) {
        return;
    }
    $toDelete = array_slice($ids, LOGIN_EVENTS_KEEP);
    $placeholders = implode(',', array_fill(0, count($toDelete), '?'));
    $del = $pdo->prepare("DELETE FROM user_login_events WHERE id IN ($placeholders)");
    $del->execute(array_map('intval', $toDelete));
}

function sessionHasUser(): bool
{
    return !empty($_SESSION[USER_SESSION_KEY]);
}

function ensureValidDbSession(): void
{
    if (!sessionHasUser()) {
        return;
    }

    $token = (string)($_SESSION[USER_DB_SESSION_TOKEN_KEY] ?? '');
    if ($token === '' || !userTrackingAvailable()) {
        return;
    }

    try {
        $stmt = getUsersPDO()->prepare(
            'SELECT id FROM user_sessions
             WHERE session_token = :token AND user_id = :user_id AND expires_at > CURRENT_TIMESTAMP
             LIMIT 1'
        );
        $stmt->execute([
            'token' => $token,
            'user_id' => (int)$_SESSION[USER_SESSION_KEY],
        ]);

        if ($stmt->fetchColumn()) {
            return;
        }

        revokeDbSession($token);
        unset(
            $_SESSION[USER_DB_SESSION_TOKEN_KEY],
            $_SESSION[USER_ACTIVITY_TOUCH_KEY]
        );
    } catch (Throwable $e) {
        error_log('ensureValidDbSession: ' . $e->getMessage());
        unset(
            $_SESSION[USER_DB_SESSION_TOKEN_KEY],
            $_SESSION[USER_ACTIVITY_TOUCH_KEY]
        );
    }
}

function touchUserSession(): void
{
    if (!userTrackingAvailable() || !sessionHasUser()) {
        return;
    }

    $token = (string)($_SESSION[USER_DB_SESSION_TOKEN_KEY] ?? '');
    if ($token === '') {
        return;
    }

    $lastTouch = (int)($_SESSION[USER_ACTIVITY_TOUCH_KEY] ?? 0);
    if (time() - $lastTouch < 300) {
        return;
    }

    try {
        getUsersPDO()->prepare(
            'UPDATE user_sessions SET last_seen_at = CURRENT_TIMESTAMP
             WHERE session_token = :token AND user_id = :user_id AND expires_at > CURRENT_TIMESTAMP'
        )->execute([
            'token' => $token,
            'user_id' => (int)$_SESSION[USER_SESSION_KEY],
        ]);
        $_SESSION[USER_ACTIVITY_TOUCH_KEY] = time();
    } catch (Throwable $e) {
        error_log('touchUserSession: ' . $e->getMessage());
    }
}

function revokeDbSession(?string $token): void
{
    if (!userTrackingAvailable() || $token === null || $token === '') {
        return;
    }

    try {
        getUsersPDO()->prepare('DELETE FROM user_sessions WHERE session_token = :token')
            ->execute(['token' => $token]);
    } catch (Throwable $e) {
        error_log('revokeDbSession: ' . $e->getMessage());
    }
}

function loginEventPayload(array $row): array
{
    return [
        'id' => (int)$row['id'],
        'ip_address' => $row['ip_address'],
        'device_label' => $row['device_label'],
        'user_agent' => $row['user_agent'],
        'country' => $row['country'],
        'region' => $row['region'],
        'city' => $row['city'],
        'latitude' => $row['latitude'] !== null ? (float)$row['latitude'] : null,
        'longitude' => $row['longitude'] !== null ? (float)$row['longitude'] : null,
        'location_label' => formatLocationLabel($row['city'] ?? null, $row['region'] ?? null, $row['country'] ?? null),
        'created_at' => $row['created_at'],
    ];
}

function sessionPayload(array $row, bool $isCurrent = false): array
{
    return [
        'id' => (int)$row['id'],
        'ip_address' => $row['ip_address'],
        'device_label' => $row['device_label'],
        'user_agent' => $row['user_agent'],
        'country' => $row['country'],
        'region' => $row['region'],
        'city' => $row['city'],
        'latitude' => $row['latitude'] !== null ? (float)$row['latitude'] : null,
        'longitude' => $row['longitude'] !== null ? (float)$row['longitude'] : null,
        'location_label' => formatLocationLabel($row['city'] ?? null, $row['region'] ?? null, $row['country'] ?? null),
        'created_at' => $row['created_at'],
        'last_seen_at' => $row['last_seen_at'],
        'expires_at' => $row['expires_at'],
        'is_current' => $isCurrent,
    ];
}

function assertUserExists(int $userId): void
{
    $stmt = getUsersPDO()->prepare('SELECT id FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $userId]);
    if (!$stmt->fetchColumn()) {
        fail('Utilisateur introuvable.', 404);
    }
}

function getAdminUserActivity(int $userId): array
{
    assertUserExists($userId);

    if (!userTrackingAvailable()) {
        return [
            'tracking_enabled' => false,
            'message' => 'Executez install/schemas/schema_users_tracking.sql ou install/migrations/migrate_user_tracking.php.',
            'last_login' => null,
            'login_history' => [],
            'active_sessions' => [],
        ];
    }

    $pdo = getUsersPDO();
    $userStmt = $pdo->prepare(
        'SELECT id, username, last_login_at, last_login_ip, last_login_user_agent, last_login_device,
                last_login_country, last_login_region, last_login_city,
                last_login_latitude, last_login_longitude
         FROM users WHERE id = :id LIMIT 1'
    );
    $userStmt->execute(['id' => $userId]);
    $user = $userStmt->fetch();

    $lastLogin = null;
    if ($user && $user['last_login_at']) {
        $lastLogin = [
            'at' => $user['last_login_at'],
            'ip_address' => $user['last_login_ip'],
            'device_label' => $user['last_login_device'],
            'user_agent' => $user['last_login_user_agent'],
            'country' => $user['last_login_country'],
            'region' => $user['last_login_region'],
            'city' => $user['last_login_city'],
            'latitude' => $user['last_login_latitude'] !== null ? (float)$user['last_login_latitude'] : null,
            'longitude' => $user['last_login_longitude'] !== null ? (float)$user['last_login_longitude'] : null,
            'location_label' => formatLocationLabel(
                $user['last_login_city'],
                $user['last_login_region'],
                $user['last_login_country']
            ),
        ];
    }

    $historyStmt = $pdo->prepare(
        'SELECT id, ip_address, user_agent, device_label, country, region, city,
                latitude, longitude, created_at
         FROM user_login_events
         WHERE user_id = :user_id
         ORDER BY created_at DESC, id DESC
         LIMIT 30'
    );
    $historyStmt->execute(['user_id' => $userId]);

    $sessionsStmt = $pdo->prepare(
        'SELECT id, ip_address, user_agent, device_label, country, region, city,
                latitude, longitude, created_at, last_seen_at, expires_at, session_token
         FROM user_sessions
         WHERE user_id = :user_id AND expires_at > CURRENT_TIMESTAMP
         ORDER BY last_seen_at DESC, created_at DESC'
    );
    $sessionsStmt->execute(['user_id' => $userId]);

    $currentToken = isUserAuthenticated() && getCurrentUserId() === $userId
        ? (string)($_SESSION[USER_DB_SESSION_TOKEN_KEY] ?? '')
        : '';

    $sessions = [];
    foreach ($sessionsStmt->fetchAll() as $row) {
        $sessions[] = sessionPayload($row, $currentToken !== '' && $row['session_token'] === $currentToken);
    }

    return [
        'tracking_enabled' => true,
        'last_login' => $lastLogin,
        'login_history' => array_map('loginEventPayload', $historyStmt->fetchAll()),
        'active_sessions' => $sessions,
    ];
}

function adminRevokeUserSession(int $sessionId): void
{
    if (!userTrackingAvailable()) {
        fail('Suivi des sessions non active.', 503);
    }

    getUsersPDO()->prepare(
        'DELETE FROM user_sessions WHERE id = :id'
    )->execute(['id' => $sessionId]);
}

function lastLoginSummaryFromRow(array $row): ?array
{
    if (empty($row['last_login_at'])) {
        return null;
    }

    return [
        'at' => $row['last_login_at'],
        'ip_address' => $row['last_login_ip'] ?? null,
        'device_label' => $row['last_login_device'] ?? null,
        'location_label' => formatLocationLabel(
            $row['last_login_city'] ?? null,
            $row['last_login_region'] ?? null,
            $row['last_login_country'] ?? null
        ),
    ];
}
