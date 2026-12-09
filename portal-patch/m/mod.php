<?php
/**
 * Cổng "module" cho app Android (native): trả JSON mô tả màn hình (khối giao diện), dùng CHUNG CSDL / phiên / phân quyền với web.
 *   GET  m/mod.php?m=<module>&v=<view>&...tham số  -> {ok,title,tabs?,blocks:[...]}
 *   POST m/mod.php?m=<module>&a=<action>  (JSON + header X-CSRF-Token) -> {ok,msg?,reload?,open?,back?}
 * Hợp đồng chi tiết: m/mod/CONTRACT.md. Mỗi module nằm ở m/mod/<module>.php, định nghĩa
 *   mod_<module>_view(array $c, string $v, array $q): array   và   mod_<module>_act(array $c, string $a, array $in): array
 */
define('TTD_NO_PAGE_BOOT', true);
$mOriginalScriptName = $_SERVER['SCRIPT_NAME'] ?? '';
$_SERVER['SCRIPT_NAME'] = '/xacthuc/dangnhap.php'; // Let the native API apply maintenance rules after bearer authentication.
require_once __DIR__ . '/../config/db.php';
$_SERVER['SCRIPT_NAME'] = $mOriginalScriptName;
require_once __DIR__ . '/native_auth.php';
m_native_cors();
$nativeUid = m_native_user_id($pdo);
if ($nativeUid > 0) $_SESSION['user_id'] = $nativeUid;
require_once __DIR__ . '/../includes/hub.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/mod/_lib.php';

if (empty($_SESSION['user_id'])) mb_fail('Chưa đăng nhập.', 401);
try {
    $chk = $pdo->prepare("SELECT status, must_change_password FROM users WHERE id = ?");
    $chk->execute([$_SESSION['user_id']]);
    $c0 = $chk->fetch();
    if (!$c0 || $c0['status'] !== 'active') mb_fail('Tài khoản đã bị khóa hoặc không tồn tại.', 401);
    if (!empty($c0['must_change_password'])) mb_fail('Cần đổi mật khẩu trước khi dùng tiếp.', 403);
} catch (Throwable $e) { /* DB cũ: bỏ qua */ }

$user = require_login('../auth/login.php');
if (defined('MAINTENANCE_ACTIVE') && $user['role'] !== 'admin') mb_fail('Hệ thống đang bảo trì, chỉ Admin được sử dụng.', 503);
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$in = [];
if ($isPost) {
    if (!m_native_is_bearer_request() && !verify_csrf((string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) mb_fail('Phiên làm việc hết hạn, hãy tải lại ứng dụng.', 403);
    $in = json_decode((string)file_get_contents('php://input', false, null, 0, 4 * 1024 * 1024), true);
    if (!is_array($in)) mb_fail('Dữ liệu không hợp lệ.');
}
// KHÔNG đóng phiên ở đây: một số trang web dùng $_SESSION khi ghi (CSRF, flash). Mỗi module tự gọi session_write_close() nếu chỉ đọc.

$mod = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($_GET['m'] ?? '')));
$MODS = ['exec', 'lookup', 'dangbo', 'hr', 'acct', 'media', 'cal', 'admin', 'profile'];
if (!in_array($mod, $MODS, true)) mb_fail('Module không tồn tại.', 404);
$file = __DIR__ . '/mod/' . $mod . '.php';
if (!is_file($file)) mb_fail('Module chưa được cài đặt trên máy chủ.', 501);
require_once $file;

$c = ['pdo' => $pdo, 'user' => $user, 'uid' => (int)$user['id']];
try {
    if ($isPost) {
        $fn = 'mod_' . $mod . '_act';
        if (!function_exists($fn)) mb_fail('Module không có thao tác này.', 404);
        $a = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($_GET['a'] ?? '')));
        $r = $fn($c, $a, $in);
        mb_out(['ok' => true] + $r);
    }
    $fn = 'mod_' . $mod . '_view';
    if (!function_exists($fn)) mb_fail('Module không có màn hình này.', 404);
    $v = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($_GET['v'] ?? 'home')));
    $q = $_GET;
    unset($q['m'], $q['v']);
    $r = $fn($c, $v, $q);
    mb_out(['ok' => true] + $r);
} catch (MbError $e) {
    mb_fail($e->getMessage(), $e->getCode() >= 400 ? $e->getCode() : 400);
} catch (Throwable $e) {
    error_log('m/mod ' . $mod . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    mb_fail('Lỗi xử lý dữ liệu: ' . $e->getMessage(), 500);
}
