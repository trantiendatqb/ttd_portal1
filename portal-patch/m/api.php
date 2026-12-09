<?php
/**
 * API cho app điện thoại (m/index.php). Dùng CHUNG CSDL, phiên đăng nhập và mã CSRF với bản web
 * => mọi thay đổi ở web hiện ngay trên điện thoại và ngược lại (điện thoại hỏi lại máy chủ mỗi vài giây qua ?a=sync).
 *
 * GET  ?a=sync | home | mail_list | mail_get | users | notices | att | theme | nav | directory | it_list
 * POST (JSON, header X-CSRF-Token) ?a=mail_flag | mail_send | notice_ack | att_in | att_out | leave | it_create
 *
 * Chat (nhóm + cá nhân) và Công việc gọi thẳng API sẵn có: teams.php?chat_api=1&... và api/tasks.php.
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
require_once __DIR__ . '/../includes/attendance.php';
require_once __DIR__ . '/../includes/calendar_helpers.php';
require_once __DIR__ . '/../includes/notices_lib.php';
require_once __DIR__ . '/../includes/team_helpers.php';
require_once __DIR__ . '/../includes/it_helpers.php';
require_once __DIR__ . '/theme_lib.php';

// Danh bạ: có hiện số điện thoại (do mỗi người tự nhập ở Hồ sơ) cho đồng nghiệp hay không. Đặt false nếu muốn ẩn.
const M_DIR_SHOW_PHONE = true;

function m_out(array $d, int $code = 200): void {
    while (ob_get_level() > 0) { @ob_end_clean(); }   // bỏ mọi chữ lạ in trước JSON (cảnh báo PHP, BOM...) để app đọc được
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function m_fail(string $msg, int $code = 400): void { m_out(['ok' => false, 'error' => $msg], $code); }

if (empty($_SESSION['user_id'])) m_fail('Chưa đăng nhập.', 401);

// Tài khoản bị khóa / phải đổi mật khẩu: trả JSON thay vì chuyển hướng để app tự xử lý.
try {
    $chk = $pdo->prepare("SELECT status, must_change_password FROM users WHERE id = ?");
    $chk->execute([$_SESSION['user_id']]);
    $c = $chk->fetch();
    if (!$c || $c['status'] !== 'active') m_fail('Tài khoản đã bị khóa hoặc không tồn tại.', 401);
    if (!empty($c['must_change_password'])) m_fail('Cần đổi mật khẩu trước khi dùng tiếp.', 403);
} catch (Throwable $e) { /* DB cũ chưa có cột must_change_password: bỏ qua */ }

$user = require_login('../auth/login.php');
if (defined('MAINTENANCE_ACTIVE') && $user['role'] !== 'admin') m_fail('Hệ thống đang bảo trì, chỉ Admin được sử dụng.', 503);
$uid = (int)$user['id'];
$a = (string)($_GET['a'] ?? '');
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$in = [];
if ($isPost) {
    if (!m_native_is_bearer_request() && !verify_csrf((string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) m_fail('Phiên làm việc hết hạn, hãy tải lại ứng dụng.', 403);
    $in = json_decode((string)file_get_contents('php://input', false, null, 0, 1024 * 1024), true);
    if (!is_array($in)) m_fail('Dữ liệu không hợp lệ.');
}
session_write_close();   // không khóa phiên: nhiều yêu cầu đồng bộ chạy song song được

/* ------------------------------------------------------------------ tiện ích */
function m_avatar(?string $f): string { return $f ? basename($f) : ''; }
function m_preview(?string $html, int $n = 110): string {
    $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '</p>', '</div>'], ' ', (string)$html)), ENT_QUOTES, 'UTF-8')));
    return mb_strlen($t) > $n ? mb_substr($t, 0, $n - 1) . '…' : $t;
}
function m_val(PDO $pdo, string $sql, array $p = [], $def = 0) {
    try { $s = $pdo->prepare($sql); $s->execute($p); $v = $s->fetchColumn(); return $v === false || $v === null ? $def : $v; }
    catch (Throwable $e) { error_log('m/api: ' . $e->getMessage()); return $def; }
}
function m_user_public(array $u): array {
    return ['id' => (int)$u['id'], 'name' => (string)$u['full_name'], 'avatar' => m_avatar($u['avatar'] ?? ''),
        'department' => (string)($u['department'] ?? ''), 'job_title' => (string)($u['job_title'] ?? '')];
}
function m_att_today(PDO $pdo, int $uid): array {
    $today = date('Y-m-d');
    $st = $pdo->prepare("SELECT check_in, check_out FROM att_logs WHERE user_id = ? AND work_date = ?");
    try { $st->execute([$uid, $today]); $r = $st->fetch() ?: []; } catch (Throwable $e) { $r = []; }
    return ['date' => $today, 'in' => !empty($r['check_in']) ? date('H:i', strtotime($r['check_in'])) : null,
        'out' => !empty($r['check_out']) ? date('H:i', strtotime($r['check_out'])) : null];
}
function m_notice_rows(PDO $pdo, array $u): array {
    return ntc_feed($pdo, ['id' => (int)$u['id'], 'full_name' => $u['full_name'], 'department' => $u['department'], 'role' => $u['role'],
        'status' => 'active', 'dept_position' => $u['dept_position'] ?? 'member'], false);
}

/* ------------------------------------------------------------------ GET */
try {
    if (!$isPost && $a === 'sync') {
        touch_presence($pdo, $uid, false);
        mark_delivered($pdo, $uid);
        try { team_sync_public($pdo, $uid); } catch (Throwable $e) {}
        $mailUnread = (int)m_val($pdo, "SELECT COUNT(*) FROM message_recipients WHERE user_id = ? AND box_type = 'inbox' AND is_read = 0 AND deleted_permanently = 0", [$uid]);
        $mailMax = (int)m_val($pdo, "SELECT COALESCE(MAX(message_id),0) FROM message_recipients WHERE user_id = ? AND deleted_permanently = 0", [$uid]);
        $mailVer = (string)m_val($pdo, "SELECT COALESCE(MAX(updated_at),'') FROM message_recipients WHERE user_id = ? AND deleted_permanently = 0", [$uid], '');
        $dmUnread = (int)m_val($pdo, "SELECT COUNT(*) FROM direct_messages WHERE receiver_id = ? AND read_at IS NULL AND is_recalled = 0", [$uid]);
        $dmMax = (int)m_val($pdo, "SELECT COALESCE(MAX(id),0) FROM direct_messages WHERE sender_id = ? OR receiver_id = ?", [$uid, $uid]);
        $tmUnread = (int)m_val($pdo, "SELECT COUNT(*) FROM team_messages tm JOIN team_members x ON x.team_id = tm.team_id AND x.user_id = ?
            WHERE tm.sender_id <> ? AND tm.id > COALESCE((SELECT r.last_read_id FROM team_reads r WHERE r.team_id = tm.team_id AND r.user_id = ?), 0)", [$uid, $uid, $uid]);
        $tmMax = (int)m_val($pdo, "SELECT COALESCE(MAX(tm.id),0) FROM team_messages tm JOIN team_members x ON x.team_id = tm.team_id AND x.user_id = ?", [$uid]);
        $ntcRows = m_notice_rows($pdo, $user);
        $ntcUnread = 0; $ntcMax = 0;
        foreach ($ntcRows as $n) { if (empty($n['read'])) $ntcUnread++; $ntcMax = max($ntcMax, (int)$n['id']); }
        $today = date('Y-m-d');
        $taskVer = (string)m_val($pdo, "SELECT CONCAT(COUNT(*), '|', COALESCE(MAX(updated_at),'')) FROM work_tasks t
            WHERE t.assignee_id = ? OR EXISTS (SELECT 1 FROM work_task_members m WHERE m.task_id = t.id AND m.user_id = ?)", [$uid, $uid], '');
        $taskOverdue = (int)m_val($pdo, "SELECT COUNT(*) FROM work_tasks t WHERE t.recurrence = 'none' AND t.status IN ('todo','in_progress') AND t.due_date < ?
            AND (t.assignee_id = ? OR EXISTS (SELECT 1 FROM work_task_members m WHERE m.task_id = t.id AND m.user_id = ?))", [$today, $uid, $uid]);
        $taskToday = (int)m_val($pdo, "SELECT COUNT(*) FROM work_tasks t WHERE t.recurrence = 'none' AND t.status IN ('todo','in_progress') AND COALESCE(t.start_date, t.due_date) <= ? AND t.due_date >= ?
            AND (t.assignee_id = ? OR EXISTS (SELECT 1 FROM work_task_members m WHERE m.task_id = t.id AND m.user_id = ?))", [$today, $today, $uid, $uid]);
        $itVer = (string)m_val($pdo, "SELECT CONCAT(COUNT(*), '|', COALESCE(MAX(updated_at),'')) FROM it_tickets WHERE requester_id = ?", [$uid], '');
        m_out(['ok' => true, 'now' => date('c'), 'badges' => ['mail' => $mailUnread, 'chat' => $dmUnread + $tmUnread, 'notice' => $ntcUnread, 'task' => $taskOverdue],
            'rev' => ['mail' => "$mailMax|$mailUnread|$mailVer", 'dm' => "$dmMax|$dmUnread", 'team' => "$tmMax|$tmUnread", 'notice' => "$ntcMax|$ntcUnread", 'task' => $taskVer,
                'att' => implode('|', array_values(m_att_today($pdo, $uid))), 'it' => $itVer, 'theme' => m_theme_version($pdo, $user)],
            'task_today' => $taskToday]);
    }

    if (!$isPost && $a === 'home') {
        $today = cal_today();
        $r = cal_range($pdo, $user, $today, cal_add_days($today, 6), ['scope' => 'mine', 'status' => ['todo', 'in_progress']]);
        $od = cal_range($pdo, $user, cal_add_days($today, -60), cal_add_days($today, -1), ['scope' => 'mine', 'overdue' => 1]);
        $mails = [];
        $st = $pdo->prepare("SELECT mr.message_id, mr.is_read, m.subject, m.body, m.created_at, u.full_name AS sender_name
            FROM message_recipients mr JOIN messages m ON m.id = mr.message_id JOIN users u ON u.id = m.sender_id
            WHERE mr.user_id = ? AND mr.box_type = 'inbox' AND mr.deleted_permanently = 0 ORDER BY m.created_at DESC, m.id DESC LIMIT 4");
        $st->execute([$uid]);
        foreach ($st->fetchAll() as $m) $mails[] = ['id' => (int)$m['message_id'], 'read' => (int)$m['is_read'] === 1, 'subject' => $m['subject'], 'preview' => m_preview($m['body'], 80),
            'sender' => $m['sender_name'], 'at' => $m['created_at']];
        $notices = array_slice(m_notice_rows($pdo, $user), 0, 4);
        $cfg = att_cfg($pdo);
        m_out(['ok' => true, 'today' => $today, 'tasks' => array_slice($r['items'], 0, 30), 'overdue' => array_slice($od['items'], 0, 10), 'mails' => $mails, 'notices' => $notices,
            'att' => m_att_today($pdo, $uid) + ['shift_start' => $cfg['start'], 'shift_end' => $cfg['end']]]);
    }

    if (!$isPost && $a === 'mail_list') {
        $box = (string)($_GET['box'] ?? 'inbox');
        if (!in_array($box, ['inbox', 'starred', 'sent', 'drafts', 'archive', 'trash'], true)) $box = 'inbox';
        $q = trim((string)($_GET['q'] ?? ''));
        $offset = max(0, (int)($_GET['offset'] ?? 0));
        $limit = 25;
        $p = [':uid' => $uid];
        if ($box === 'starred') { $w = " WHERE mr.user_id = :uid AND mr.is_starred = 1 AND mr.box_type <> 'trash' AND mr.deleted_permanently = 0 "; }
        else { $w = " WHERE mr.user_id = :uid AND mr.box_type = :box AND mr.deleted_permanently = 0 "; $p[':box'] = $box; }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $w .= " AND (m.subject LIKE :q1 OR m.body LIKE :q2 OR u.full_name LIKE :q3) ";
            $p[':q1'] = $p[':q2'] = $p[':q3'] = $like;
        }
        $st = $pdo->prepare("SELECT mr.id AS rrid, mr.message_id, mr.box_type, mr.is_read, mr.is_starred, mr.recipient_type, m.subject, m.body, m.created_at, m.sender_id,
                u.full_name AS sender_name, u.avatar AS sender_avatar,
                (SELECT GROUP_CONCAT(ru2.full_name ORDER BY ru2.full_name SEPARATOR ', ') FROM message_recipients r2 JOIN users ru2 ON ru2.id = r2.user_id
                  WHERE r2.message_id = m.id AND r2.recipient_type IN ('to','cc')) AS to_names,
                (SELECT COUNT(*) FROM message_attachments a WHERE a.message_id = m.id) AS att_count
            FROM message_recipients mr JOIN messages m ON m.id = mr.message_id JOIN users u ON u.id = m.sender_id $w
            ORDER BY m.created_at DESC, m.id DESC LIMIT :lim OFFSET :off");
        foreach ($p as $k => $v) $st->bindValue($k, $v);
        $st->bindValue(':lim', $limit + 1, PDO::PARAM_INT);
        $st->bindValue(':off', $offset, PDO::PARAM_INT);
        $st->execute();
        $rows = $st->fetchAll();
        $more = count($rows) > $limit;
        $items = [];
        foreach (array_slice($rows, 0, $limit) as $r) {
            $items[] = ['id' => (int)$r['message_id'], 'rrid' => (int)$r['rrid'], 'box' => $r['box_type'], 'subject' => $r['subject'], 'preview' => m_preview($r['body']),
                'sender' => $r['sender_name'], 'sender_id' => (int)$r['sender_id'], 'avatar' => m_avatar($r['sender_avatar']), 'to' => (string)$r['to_names'],
                'at' => $r['created_at'], 'unread' => ($r['box_type'] === 'inbox' && $r['recipient_type'] !== 'sender' && (int)$r['is_read'] === 0), 'star' => (int)$r['is_starred'] === 1,
                'att' => (int)$r['att_count']];
        }
        m_out(['ok' => true, 'items' => $items, 'more' => $more, 'next' => $offset + $limit]);
    }

    if (!$isPost && $a === 'mail_get') {
        $id = (int)($_GET['id'] ?? 0);
        $st = $pdo->prepare("SELECT mr.id AS rrid, mr.box_type, mr.is_read, mr.is_starred, mr.recipient_type, m.id, m.subject, m.body, m.created_at, m.sender_id, m.parent_id,
                u.full_name AS sender_name, u.email AS sender_email, u.avatar AS sender_avatar
            FROM message_recipients mr JOIN messages m ON m.id = mr.message_id JOIN users u ON u.id = m.sender_id
            WHERE mr.message_id = ? AND mr.user_id = ? AND mr.deleted_permanently = 0 ORDER BY (mr.box_type = 'inbox') DESC LIMIT 1");
        $st->execute([$id, $uid]);
        $m = $st->fetch();
        if (!$m) m_fail('Không tìm thấy thư.', 404);
        if ($m['recipient_type'] !== 'sender' && (int)$m['is_read'] === 0) {   // mở thư = "Đã xem" (người gửi thấy ở web)
            $now = now_realtime();
            $pdo->prepare("UPDATE message_recipients SET is_read = 1, read_at = COALESCE(read_at, ?), delivered_at = COALESCE(delivered_at, ?), updated_at = ? WHERE id = ?")
                ->execute([$now, $now, $now, $m['rrid']]);
        }
        $rc = $pdo->prepare("SELECT r.recipient_type, u.id, u.full_name FROM message_recipients r JOIN users u ON u.id = r.user_id
            WHERE r.message_id = ? AND r.recipient_type IN ('to','cc','bcc') ORDER BY FIELD(r.recipient_type,'to','cc','bcc'), u.full_name");
        $rc->execute([$id]);
        $rec = [];
        foreach ($rc->fetchAll() as $r) {
            if ($r['recipient_type'] === 'bcc' && (int)$m['sender_id'] !== $uid && (int)$r['id'] !== $uid) continue;
            $rec[] = ['type' => $r['recipient_type'], 'id' => (int)$r['id'], 'name' => $r['full_name']];
        }
        $at = $pdo->prepare("SELECT id, original_name, file_size FROM message_attachments WHERE message_id = ?");
        $at->execute([$id]);
        m_out(['ok' => true, 'mail' => ['id' => (int)$m['id'], 'rrid' => (int)$m['rrid'], 'box' => $m['box_type'], 'subject' => $m['subject'], 'html' => sanitize_html($m['body']),
            'sender' => $m['sender_name'], 'sender_id' => (int)$m['sender_id'], 'sender_email' => $m['sender_email'], 'avatar' => m_avatar($m['sender_avatar']), 'at' => $m['created_at'],
            'star' => (int)$m['is_starred'] === 1, 'recipients' => $rec, 'attachments' => array_map(fn($x) => ['id' => (int)$x['id'], 'name' => $x['original_name'], 'size' => (int)$x['file_size']], $at->fetchAll())]]);
    }

    if (!$isPost && $a === 'users') {
        $q = trim((string)($_GET['q'] ?? ''));
        $sql = "SELECT id, full_name, avatar, department, job_title FROM users WHERE status = 'active' AND id <> ?";
        $p = [$uid];
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $sql .= " AND (full_name LIKE ? OR department LIKE ? OR job_title LIKE ? OR email LIKE ?)";
            array_push($p, $like, $like, $like, $like);
        }
        $sql .= " ORDER BY (department = ?) DESC, full_name ASC LIMIT 40";
        $p[] = (string)($user['department'] ?? '');
        $st = $pdo->prepare($sql);
        $st->execute($p);
        m_out(['ok' => true, 'users' => array_map('m_user_public', $st->fetchAll())]);
    }

    // 80 tin mới nhất của một nhóm (API chat cũ với after_id=0 trả về tin CŨ nhất nên không dùng cho lần mở đầu).
    if (!$isPost && $a === 'team_tail') {
        $teamId = (int)($_GET['team_id'] ?? 0);
        $isAdm = ($user['role'] === 'admin');
        if ($teamId <= 0 || team_role($pdo, $teamId, $uid, $isAdm) === null) m_fail('Bạn không thuộc nhóm này.', 403);
        $st = $pdo->prepare("SELECT * FROM (
                SELECT tm.id, tm.sender_id, tm.message_type, tm.body, tm.created_at, u.full_name AS sender_name
                FROM team_messages tm JOIN users u ON u.id = tm.sender_id WHERE tm.team_id = ? ORDER BY tm.id DESC LIMIT 80) x ORDER BY id ASC");
        $st->execute([$teamId]);
        $items = []; $max = 0;
        foreach ($st->fetchAll() as $r) {
            $max = max($max, (int)$r['id']);
            $items[] = ['id' => (int)$r['id'], 'sender_id' => (int)$r['sender_id'], 'is_mine' => (int)$r['sender_id'] === $uid, 'sender_name' => $r['sender_name'],
                'message_type' => $r['message_type'], 'body' => $r['body'], 'created_at' => $r['created_at']];
        }
        if ($max > 0) team_mark_read($pdo, $teamId, $uid, $max);
        m_out(['ok' => true, 'messages' => $items]);
    }

    if (!$isPost && $a === 'notices') {
        m_out(['ok' => true, 'items' => array_slice(m_notice_rows($pdo, $user), 0, 60)]);
    }

    if (!$isPost && $a === 'att') {
        $period = (string)($_GET['period'] ?? date('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) $period = date('Y-m');
        $cfg = att_cfg($pdo);
        $from = $period . '-01'; $to = date('Y-m-t', strtotime($from));
        $st = $pdo->prepare("SELECT work_date, check_in, check_out FROM att_logs WHERE user_id = ? AND work_date BETWEEN ? AND ? ORDER BY work_date DESC");
        $st->execute([$uid, $from, $to]);
        $hol = att_holidays($pdo, $from, $to);
        $days = []; $sumWork = 0.0; $sumLate = 0; $sumOt = 0.0;
        foreach ($st->fetchAll() as $r) {
            $d = $r['work_date'];
            $isWd = att_is_workday($cfg, $d) && !isset($hol[$d]);
            $c = att_calc_day($cfg, $d, $r['check_in'], $r['check_out'], $isWd);
            $sumWork += $c['work']; $sumLate += $c['late'] > 0 ? 1 : 0; $sumOt += $c['ot'];
            $days[] = ['date' => $d, 'in' => $r['check_in'] ? date('H:i', strtotime($r['check_in'])) : null, 'out' => $r['check_out'] ? date('H:i', strtotime($r['check_out'])) : null,
                'hours' => $c['hours'], 'late' => $c['late'], 'early' => $c['early'], 'ot' => $c['ot'], 'status' => $c['status'], 'label' => att_status_label($c['status'])[0] ?? $c['status']];
        }
        $lv = $pdo->prepare("SELECT id, type, from_date, to_date, days, reason, status FROM att_leaves WHERE user_id = ? ORDER BY id DESC LIMIT 10");
        $lv->execute([$uid]);
        $types = [];
        foreach (ATT_LEAVE_TYPES as $k => $v) $types[] = ['key' => $k, 'label' => $v[0]];
        m_out(['ok' => true, 'period' => $period, 'today' => m_att_today($pdo, $uid), 'cfg' => ['start' => $cfg['start'], 'end' => $cfg['end']], 'days' => $days,
            'sum' => ['work' => $sumWork, 'late' => $sumLate, 'ot' => $sumOt], 'balance' => att_leave_balance($pdo, $uid, (int)substr($period, 0, 4)),
            'leaves' => $lv->fetchAll(), 'leave_types' => $types]);
    }

    // Giao diện đang áp dụng ở portal (màu, biểu ngữ, hiệu ứng). App hỏi lại khi rev.theme đổi.
    if (!$isPost && $a === 'theme') {
        m_out(['ok' => true, 'theme' => m_theme_payload($pdo, $user)]);
    }

    // Menu của portal (cùng bộ mục, cùng phân quyền với thanh trượt bên trái của bản web).
    if (!$isPost && $a === 'nav') {
        $secs = [];
        try {
            foreach (ttd_nav_sections($pdo, $user) as [$title, $items]) {
                $row = [];
                foreach ($items as $it) $row[] = ['label' => (string)$it[0], 'icon' => (string)$it[1], 'href' => (string)$it[2]];
                $secs[] = ['title' => (string)$title, 'items' => $row];
            }
        } catch (Throwable $e) {
            error_log('m/api nav: ' . $e->getMessage());
        }
        m_out(['ok' => true, 'sections' => $secs]);
    }

    // Danh bạ nhân viên đang hoạt động.
    if (!$isPost && $a === 'directory') {
        $st = $pdo->prepare("SELECT id, full_name, avatar, department, job_title, email, phone, employee_code FROM users WHERE status = 'active' AND id <> ?
            ORDER BY department ASC, full_name ASC LIMIT 400");
        $st->execute([$uid]);
        $items = [];
        foreach ($st->fetchAll() as $r) {
            $items[] = m_user_public($r) + ['email' => (string)($r['email'] ?? ''), 'phone' => M_DIR_SHOW_PHONE ? (string)($r['phone'] ?? '') : '', 'code' => (string)($r['employee_code'] ?? '')];
        }
        m_out(['ok' => true, 'items' => $items]);
    }

    // Yêu cầu hỗ trợ CNTT của chính người dùng (giống it_request.php).
    if (!$isPost && $a === 'it_list') {
        $st = $pdo->prepare("SELECT t.id, t.title, t.description, t.category, t.priority, t.status, t.resolution, t.created_at, t.updated_at, a.full_name AS assignee_name
            FROM it_tickets t LEFT JOIN users a ON a.id = t.assignee_id WHERE t.requester_id = ? ORDER BY t.created_at DESC, t.id DESC LIMIT 100");
        $st->execute([$uid]);
        $items = [];
        foreach ($st->fetchAll() as $r) {
            $items[] = ['id' => (int)$r['id'], 'code' => it_ticket_code((int)$r['id']), 'title' => (string)$r['title'], 'desc' => (string)($r['description'] ?? ''),
                'cat' => (string)$r['category'], 'pri' => (string)$r['priority'], 'status' => (string)$r['status'], 'resolution' => (string)($r['resolution'] ?? ''),
                'assignee' => (string)($r['assignee_name'] ?? ''), 'at' => (string)$r['created_at'], 'upd' => (string)$r['updated_at']];
        }
        $lab = fn(array $m) => array_map(fn($k, $v) => ['key' => (string)$k, 'label' => (string)$v], array_keys($m), array_values($m));
        m_out(['ok' => true, 'items' => $items, 'cats' => $lab(it_categories()), 'pris' => $lab(it_priorities()), 'statuses' => $lab(it_ticket_statuses())]);
    }

    /* ------------------------------------------------------------------ POST */
    if ($isPost && $a === 'mail_flag') {
        $rrid = (int)($in['rrid'] ?? 0);
        $op = (string)($in['op'] ?? '');
        $st = $pdo->prepare("SELECT * FROM message_recipients WHERE id = ? AND user_id = ?");
        $st->execute([$rrid, $uid]);
        $row = $st->fetch();
        if (!$row) m_fail('Không tìm thấy thư.', 404);
        $now = now_realtime();
        $map = [
            'star' => ["UPDATE message_recipients SET is_starred = 1 WHERE id = ?", [$rrid]],
            'unstar' => ["UPDATE message_recipients SET is_starred = 0 WHERE id = ?", [$rrid]],
            'unread' => ["UPDATE message_recipients SET is_read = 0 WHERE id = ?", [$rrid]],
            'read' => ["UPDATE message_recipients SET is_read = 1, read_at = COALESCE(read_at, ?), delivered_at = COALESCE(delivered_at, ?) WHERE id = ?", [$now, $now, $rrid]],
            'archive' => ["UPDATE message_recipients SET box_type = 'archive', updated_at = ? WHERE id = ?", [$now, $rrid]],
            'trash' => ["UPDATE message_recipients SET box_type = 'trash', updated_at = ? WHERE id = ?", [$now, $rrid]],
            'restore' => ["UPDATE message_recipients SET box_type = 'inbox', updated_at = ? WHERE id = ?", [$now, $rrid]],
        ];
        if (!isset($map[$op])) m_fail('Thao tác không hợp lệ.');
        $pdo->prepare($map[$op][0])->execute($map[$op][1]);
        if (in_array($op, ['archive', 'trash', 'restore'], true)) write_audit_log($uid, $uid, $op . '_message', 'message', (string)$row['message_id'], "Điện thoại: {$op} thư #{$row['message_id']}.");
        m_out(['ok' => true]);
    }

    if ($isPost && $a === 'mail_send') {
        $subject = trim((string)($in['subject'] ?? ''));
        $text = trim((string)($in['body'] ?? ''));
        $parentId = !empty($in['parent_id']) ? (int)$in['parent_id'] : null;
        $ids = array_values(array_unique(array_map('intval', (array)($in['to'] ?? []))));
        if ($subject === '') m_fail('Vui lòng nhập tiêu đề.');
        if (mb_strlen($subject) > 250) m_fail('Tiêu đề quá dài.');
        if (!$ids) m_fail('Chọn ít nhất một người nhận.');
        if ($text === '') m_fail('Nội dung thư đang trống.');
        $q = $pdo->prepare("SELECT id FROM users WHERE status = 'active' AND id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")");
        $q->execute($ids);
        $valid = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
        $ids = array_values(array_diff($valid, [])); // chỉ giữ người nhận hợp lệ (có thể gồm chính mình)
        if (!$ids) m_fail('Người nhận không hợp lệ.');
        if ($parentId !== null) {
            $c = $pdo->prepare("SELECT 1 FROM message_recipients WHERE message_id = ? AND user_id = ? AND deleted_permanently = 0 LIMIT 1");
            $c->execute([$parentId, $uid]);
            if (!$c->fetchColumn()) $parentId = null;
        }
        $html = sanitize_html('<p>' . nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')) . '</p>');
        $now = now_realtime();
        $pdo->beginTransaction();
        try {
            $pdo->prepare("INSERT INTO messages (sender_id, subject, body, parent_id, is_draft, created_at) VALUES (?, ?, ?, ?, 0, ?)")->execute([$uid, $subject, $html, $parentId, $now]);
            $mid = (int)$pdo->lastInsertId();
            $ins = $pdo->prepare("INSERT INTO message_recipients (message_id, user_id, box_type, recipient_type, is_read, updated_at) VALUES (?, ?, ?, ?, ?, ?)");
            $ins->execute([$mid, $uid, 'sent', 'sender', 1, $now]);
            foreach ($ids as $rid) $ins->execute([$mid, $rid, 'inbox', 'to', 0, $now]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('m mail_send: ' . $e->getMessage());
            m_fail('Không gửi được thư, vui lòng thử lại.', 500);
        }
        write_audit_log($uid, null, 'send_message', 'message', (string)$mid, "Điện thoại: gửi thư #{$mid} ('{$subject}') đến " . implode(',', $ids));
        m_out(['ok' => true, 'id' => $mid]);
    }

    if ($isPost && $a === 'notice_ack') {
        $id = (int)($in['id'] ?? 0);
        $ack = !empty($in['ack']);
        $row = null;
        foreach (ntc_live_rows($pdo) as $n) { if ((int)$n['id'] === $id) { $row = $n; break; } }
        if (!$row || !ntc_matches($row, ['id' => $uid, 'department' => $user['department'], 'role' => $user['role'], 'dept_position' => $user['dept_position'] ?? 'member'])) m_fail('Không tìm thấy thông báo.', 404);
        if ($ack) $pdo->prepare("INSERT INTO ttd_notice_reads (notice_id, user_id, acked) VALUES (?,?,1) ON DUPLICATE KEY UPDATE acked = 1, read_at = NOW()")->execute([$id, $uid]);
        else $pdo->prepare("INSERT IGNORE INTO ttd_notice_reads (notice_id, user_id, acked) VALUES (?,?,0)")->execute([$id, $uid]);
        m_out(['ok' => true]);
    }

    if ($isPost && ($a === 'att_in' || $a === 'att_out')) {
        $cfg = att_cfg($pdo);
        $today = date('Y-m-d');
        $ip = function_exists('client_ip') ? client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $st = $pdo->prepare("SELECT * FROM att_logs WHERE user_id = ? AND work_date = ?");
        $st->execute([$uid, $today]);
        $row = $st->fetch() ?: null;
        if (!att_ip_allowed($cfg, $ip)) m_fail('Chỉ chấm công được khi kết nối mạng công ty (địa chỉ ' . $ip . ' không nằm trong danh sách cho phép).');
        if (att_period_locked($pdo, date('Y-m'))) m_fail('Kỳ lương tháng này đã được duyệt nên không thể chấm công thêm. Liên hệ HR.');
        if ($a === 'att_in') {
            if ($row && $row['check_in']) m_fail('Hôm nay bạn đã vào ca lúc ' . date('H:i', strtotime($row['check_in'])) . ' rồi.');
            $pdo->prepare("INSERT INTO att_logs (user_id, work_date, check_in, in_ip, source) VALUES (?,?,NOW(),?, 'self')
                ON DUPLICATE KEY UPDATE check_in = COALESCE(check_in, NOW()), in_ip = COALESCE(in_ip, VALUES(in_ip))")->execute([$uid, $today, $ip]);
            $msg = 'Đã vào ca lúc ' . date('H:i') . '. Chúc bạn một ngày làm việc hiệu quả!';
        } else {
            if (!$row || !$row['check_in']) m_fail('Bạn chưa vào ca hôm nay. Nếu quên, hãy gửi giải trình công trên bản web.');
            if (time() - strtotime($row['check_in']) < 60) m_fail('Vừa mới vào ca, vui lòng đợi ít nhất 1 phút trước khi ra ca.');
            $pdo->prepare("UPDATE att_logs SET check_out = NOW(), out_ip = ? WHERE id = ?")->execute([$ip, $row['id']]);
            $msg = 'Đã ra ca lúc ' . date('H:i') . '. Hẹn gặp lại!';
        }
        m_out(['ok' => true, 'message' => $msg, 'today' => m_att_today($pdo, $uid)]);
    }

    if ($isPost && $a === 'leave') {
        $cfg = att_cfg($pdo);
        $type = (string)($in['type'] ?? '');
        $from = (string)($in['from'] ?? ''); $to = (string)($in['to'] ?? '') ?: $from;
        $half = !empty($in['half']) ? 1 : 0;
        $reason = mb_substr(trim((string)($in['reason'] ?? '')), 0, 250);
        $okD = fn($d) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        if (!isset(ATT_LEAVE_TYPES[$type])) m_fail('Chọn loại nghỉ.');
        if (!$okD($from) || !$okD($to) || $to < $from) m_fail('Ngày nghỉ không hợp lệ (ngày kết thúc phải sau ngày bắt đầu).');
        if ($from < date('Y-m-d', strtotime('-31 days')) || $to > date('Y-m-d', strtotime('+366 days'))) m_fail('Chỉ xin nghỉ trong khoảng từ 31 ngày trước đến 1 năm tới.');
        if ($reason === '') m_fail('Vui lòng ghi lý do.');
        $hol = att_holidays($pdo, $from, $to);
        $days = att_count_days($cfg, $hol, $from, $to, (bool)$half);
        $dup = (int)m_val($pdo, "SELECT COUNT(*) FROM att_leaves WHERE user_id = ? AND status IN ('pending','approved') AND from_date <= ? AND to_date >= ?", [$uid, $to, $from]);
        if ($days <= 0) m_fail('Khoảng ngày bạn chọn không có ngày làm việc nào (toàn ngày nghỉ/lễ).');
        if ($dup) m_fail('Bạn đã có đơn nghỉ trùng khoảng thời gian này.');
        if ($type === 'annual') {
            $b = att_leave_balance($pdo, $uid, (int)substr($from, 0, 4));
            if ($b['left'] - $b['pending'] < $days) m_fail('Số ngày phép năm còn lại không đủ. Hãy chọn "Nghỉ không lương" hoặc giảm số ngày.');
        }
        $pdo->prepare("INSERT INTO att_leaves (user_id, type, from_date, to_date, half, days, reason) VALUES (?,?,?,?,?,?,?)")->execute([$uid, $type, $from, $to, $half && $from === $to ? 1 : 0, $days, $reason]);
        write_audit_log($uid, $uid, 'att_leave_request', 'att_leave', (string)$pdo->lastInsertId(), "Điện thoại: xin nghỉ {$type} {$from}→{$to} ({$days} ngày).");
        m_out(['ok' => true, 'message' => "Đã gửi đơn nghỉ {$days} ngày. HR sẽ duyệt và bạn thấy trạng thái ngay trong ứng dụng."]);
    }

    if ($isPost && $a === 'it_create') {
        $cats = it_categories(); $pris = it_priorities();
        $title = trim((string)($in['title'] ?? ''));
        $catIn = (string)($in['category'] ?? ''); $priIn = (string)($in['priority'] ?? '');
        $cat = array_key_exists($catIn, $cats) ? $catIn : 'other';
        $pri = array_key_exists($priIn, $pris) ? $priIn : 'normal';
        $desc = trim((string)($in['description'] ?? ''));
        if ($title === '') m_fail('Vui lòng nhập tiêu đề yêu cầu.');
        if (mb_strlen($desc) > 5000) m_fail('Mô tả quá dài (tối đa 5000 ký tự).');
        $pdo->prepare("INSERT INTO it_tickets (title, description, category, priority, requester_id) VALUES (?,?,?,?,?)")
            ->execute([mb_substr($title, 0, 200), $desc !== '' ? $desc : null, $cat, $pri, $uid]);
        $id = (int)$pdo->lastInsertId();
        write_audit_log($uid, $uid, 'it_ticket_create', 'it_ticket', (string)$id, 'Điện thoại: gửi yêu cầu CNTT ' . it_ticket_code($id) . ": {$title}.");
        m_out(['ok' => true, 'id' => $id, 'message' => 'Đã gửi yêu cầu ' . it_ticket_code($id) . ' tới phòng CNTT.']);
    }

    m_fail('Thao tác không hợp lệ.', 404);
} catch (Throwable $e) {
    error_log('m/api [' . $a . ']: ' . $e->getMessage());
    m_fail('Lỗi máy chủ: ' . $e->getMessage(), 500);
}
