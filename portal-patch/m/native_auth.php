<?php
/**
 * TTD Native App authentication.
 * Uses opaque bearer tokens instead of cross-site PHP cookies.
 * Tokens are stored hashed; raw tokens are returned only once at login.
 */
function m_native_cors(): void {
    $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    $allowed = ['capacitor://localhost', 'http://localhost', 'https://localhost'];
    if ($origin !== '' && in_array($origin, $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, X-CSRF-Token');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Max-Age: 600');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}
function m_native_bearer(): string {
    $h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if ($h === '' && function_exists('getallheaders')) {
        $headers = getallheaders();
        $h = (string)($headers['Authorization'] ?? $headers['authorization'] ?? '');
    }
    return preg_match('/^Bearer\s+([A-Za-z0-9_-]{40,120})$/i', trim($h), $m) ? $m[1] : '';
}
function m_native_is_bearer_request(): bool { return m_native_bearer() !== ''; }
function m_native_ensure_table(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS ttd_mobile_tokens (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        token_hash CHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_used_at DATETIME NULL,
        revoked_at DATETIME NULL,
        user_agent VARCHAR(255) NULL,
        UNIQUE KEY uq_ttd_mobile_token_hash (token_hash),
        KEY idx_ttd_mobile_user (user_id, revoked_at, expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function m_native_user_id(PDO $pdo): int {
    $token = m_native_bearer();
    if ($token === '') return 0;
    try {
        $hash = hash('sha256', $token);
        $st = $pdo->prepare("SELECT t.id, t.user_id FROM ttd_mobile_tokens t
            JOIN users u ON u.id=t.user_id
            WHERE t.token_hash=? AND t.revoked_at IS NULL AND t.expires_at>NOW() AND u.status='active'
            LIMIT 1");
        $st->execute([$hash]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) return 0;
        $pdo->prepare("UPDATE ttd_mobile_tokens SET last_used_at=NOW() WHERE id=?")->execute([(int)$r['id']]);
        return (int)$r['user_id'];
    } catch (Throwable $e) {
        error_log('TTD native auth: ' . $e->getMessage());
        return 0;
    }
}
function m_native_issue_token(PDO $pdo, int $uid): string {
    m_native_ensure_table($pdo);
    $raw = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    $pdo->prepare("INSERT INTO ttd_mobile_tokens (user_id, token_hash, expires_at, user_agent)
        VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 DAY), ?)")
        ->execute([$uid, hash('sha256', $raw), substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'TTD Android'), 0, 255)]);
    return $raw;
}
function m_native_revoke_current(PDO $pdo): void {
    $token = m_native_bearer();
    if ($token === '') return;
    m_native_ensure_table($pdo);
    $pdo->prepare("UPDATE ttd_mobile_tokens SET revoked_at=NOW() WHERE token_hash=? AND revoked_at IS NULL")
        ->execute([hash('sha256', $token)]);
}
