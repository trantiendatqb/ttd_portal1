<?php
define('TTD_NO_PAGE_BOOT', true);
$mOriginalScriptName = $_SERVER['SCRIPT_NAME'] ?? '';
$_SERVER['SCRIPT_NAME'] = '/xacthuc/dangnhap.php'; // Let the native API apply maintenance rules after bearer authentication.
require_once __DIR__ . '/../config/db.php';
$_SERVER['SCRIPT_NAME'] = $mOriginalScriptName;
require_once __DIR__ . '/native_auth.php';
m_native_cors();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function m_app_reply(array $data, int $code=200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') m_app_reply(['ok'=>false,'error'=>'Method không hợp lệ.'],405);
$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origin !== '' && !in_array($origin, ['capacitor://localhost','http://localhost','https://localhost'], true)) {
    m_app_reply(['ok'=>false,'error'=>'Nguồn ứng dụng không được phép.'],403);
}
$in = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true);
if (!is_array($in)) m_app_reply(['ok'=>false,'error'=>'Dữ liệu không hợp lệ.'],400);
if (($in['action'] ?? '') === 'logout' && m_native_is_bearer_request()) {
    m_native_revoke_current($pdo);
    m_app_reply(['ok'=>true,'message'=>'Đã đăng xuất.']);
}
$rawEmail = trim((string)($in['email'] ?? ''));
$password = (string)($in['password'] ?? '');
if ($rawEmail === '' || $password === '' || strlen($password) > 4096) m_app_reply(['ok'=>false,'error'=>'Nhập tài khoản và mật khẩu.'],400);
$ip = function_exists('client_ip') ? client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
$ipBlock = active_ip_block($pdo, $ip);
if ($ipBlock) m_app_reply(['ok'=>false,'error'=>'Địa chỉ IP đang bị chặn đăng nhập.'],429);
$email = normalize_internal_email($rawEmail);
$candidates = [$email];
if (strpos($rawEmail, '@') === false) {
    $candidates = [];
    foreach (INTERNAL_EMAIL_DOMAINS as $dom) $candidates[] = strtolower($rawEmail) . '@' . $dom;
}
$ph = implode(',', array_fill(0, count($candidates), '?'));
$st = $pdo->prepare("SELECT * FROM users WHERE email IN ($ph) ORDER BY id ASC LIMIT 1");
$st->execute($candidates);
$user = $st->fetch(PDO::FETCH_ASSOC);
if (!$user || !password_verify($password, (string)$user['password_hash'])) {
    usleep(random_int(200000, 500000));
    write_audit_log(null, null, 'login_failed', 'auth', null, 'Android app: đăng nhập thất bại với email: ' . $email);
    log_security_event('login_failed', $user ? 'medium' : 'low', $rawEmail, $user ? (int)$user['id'] : null, 'Sai thông tin đăng nhập từ Android app.');
    if (failed_logins_since($pdo, $ip, LOGIN_FAIL_WINDOW_MIN) >= LOGIN_MAX_FAILS) {
        $until = date('Y-m-d H:i:s', time() + LOGIN_LOCK_MIN * 60);
        block_ip($pdo, $ip, 'login', 'Tự động khóa: dò mật khẩu qua Android app', null, $until, true);
        log_security_event('ip_auto_blocked', 'high', null, null, 'Tự động khóa IP do nhập sai nhiều lần từ Android app.');
    }
    m_app_reply(['ok'=>false,'error'=>'Email nội bộ hoặc mật khẩu không chính xác.'],401);
}
if ($user['status'] !== 'active') {
    write_audit_log((int)$user['id'], (int)$user['id'], 'login_blocked', 'user', (string)$user['id'], 'Android app: tài khoản bị khóa.');
    m_app_reply(['ok'=>false,'error'=>'Tài khoản đã bị khóa.'],403);
}
if (defined('MAINTENANCE_ACTIVE') && $user['role'] !== 'admin') {
    m_app_reply(['ok'=>false,'error'=>'Hệ thống đang bảo trì.'],503);
}
if (!empty($user['must_change_password'])) {
    m_app_reply(['ok'=>false,'code'=>'MUST_CHANGE_PASSWORD','error'=>'Bạn cần đổi mật khẩu trước khi sử dụng ứng dụng. Hãy đổi mật khẩu trên Portal rồi đăng nhập lại.'],403);
}
$priorFails = failed_logins_since($pdo, $ip, 30);
if ($priorFails >= 5) log_security_event('suspicious_login','high',$user['email'],(int)$user['id'],'Đăng nhập Android thành công sau nhiều lần sai.');
$now = now_realtime();
$pdo->prepare("UPDATE users SET last_login=?, last_seen=?, last_ip=?, last_ua=? WHERE id=?")
    ->execute([$now,$now,$ip,mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''),0,250),(int)$user['id']]);
write_audit_log((int)$user['id'],(int)$user['id'],'login_success','user',(string)$user['id'],'Đăng nhập thành công từ TTD Android lúc '.$now);
try {
    $token = m_native_issue_token($pdo, (int)$user['id']);
} catch (Throwable $e) {
    error_log('TTD app token issue: '.$e->getMessage());
    m_app_reply(['ok'=>false,'error'=>'Máy chủ chưa cấp được phiên ứng dụng. Kiểm tra quyền tạo bảng ttd_mobile_tokens.'],500);
}
m_app_reply(['ok'=>true,'token'=>$token,'expires_in'=>2592000,'user'=>[
    'id'=>(int)$user['id'],'name'=>(string)$user['full_name'],'email'=>(string)$user['email'],
    'department'=>(string)($user['department'] ?? ''),'role'=>(string)$user['role']
]]);
