<?php
/**
 * 日志管理 —— 只读，支持 tab（操作/登录）、日期筛选、分页（10 条/页）
 */
require_once __DIR__ . '/inc/admin-core.php';
require_once __DIR__ . '/../func/security.php';
admin_require_login();

// ========== 严格校验 YYYY-MM-DD（含真实日期与闰年） ==========
$today = date('Y-m-d');
$tab_param = $_GET['tab'] ?? 'operation';
$log_tab = is_string($tab_param) && in_array($tab_param, array('operation', 'login'), true)
    ? $tab_param
    : 'operation';
$date_invalid = false;
$date_param_exists = array_key_exists('date', $_GET);
$log_date = $today;

if ($date_param_exists) {
    $date_param = $_GET['date'];
    if (is_string($date_param) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_param)) {
        $parts = explode('-', $date_param);
        if (checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
            $log_date = $date_param;
        } else {
            $date_invalid = true;
        }
    } else {
        $date_invalid = true;
    }
}

// 分页参数
$per_page = 10;
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
if ($page < 1) $page = 1;

// ========== 日志目录防护检查 ==========
$project_root = dirname(__DIR__);
$logs_directory = $project_root . '/data/logs';
$logs_read_blocked = is_dir($logs_directory) && (
    !is_file($logs_directory . '/index.html')
    || !is_file($logs_directory . '/.htaccess')
);
$can_read_logs = is_dir($logs_directory)
    && is_readable($logs_directory)
    && !$logs_read_blocked;

$pager = $can_read_logs ? mt_read_logs($log_tab, $log_date, $per_page, $page) : array(
    'rows' => array(), 'total' => 0, 'page' => 1, 'per_page' => $per_page, 'pages' => 0,
);
$log_rows_raw = $pager['rows'];
$log_rows = array();
foreach ($log_rows_raw as $raw_log) {
    if (!is_array($raw_log)) continue;
    $context = $raw_log['context'] ?? array();
    if (is_array($context) && function_exists('mt_log_scrub')) {
        $context = mt_log_scrub($context);
    }
    $context_json = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($context_json === false) {
        $context_json = '[上下文无法编码显示]';
    }

    $user = (string)($raw_log['user'] ?? '');
    if ($user === '' || $user === '-') {
        $user_id = isset($raw_log['user_id']) && is_scalar($raw_log['user_id']) ? (int) $raw_log['user_id'] : 0;
        $user = $user_id > 0 ? '用户 #' . $user_id : '系统/未登录';
    }

    $log_rows[] = array(
        'time'    => (string)($raw_log['time'] ?? ''),
        'ip'      => (string)($raw_log['ip'] ?? ''),
        'user'    => $user,
        'event'   => (string)($raw_log['event'] ?? ''),
        'context' => $context_json,
    );
}

if ($logs_read_blocked) {
    $log_empty_message = '检测到日志目录缺少 index.html 或 .htaccess；为避免本页自动补建文件，已跳过日志读取。请由管理员核对目录与 Web 访问防护。';
} elseif (!is_dir($logs_directory)) {
    $log_empty_message = '日志目录尚未创建，所选日期没有可显示的日志；本页不会自动创建目录。';
} else {
    $log_empty_message = $log_date . ' 没有' . ($log_tab === 'login' ? '登录' : '操作') . '日志，或日志文件无法读取。';
}

// 构建分页 URL 辅助：保持 tab 和 date 参数，只替换 page
$base_pager_url = 'logs.php?tab=' . urlencode($log_tab) . '&date=' . urlencode($log_date);

admin_header(array(
    'title' => '日志管理',
    'slug' => 'extend',
    'css' => array('backups-logs'),
    'body_class' => 'logs-page',
));

// 视图变量
// $log_tab $log_date $date_invalid $log_rows $log_empty_message $today
// + $pager {total, page, per_page, pages}, $base_pager_url
include __DIR__ . '/views/logs.php';

admin_footer();
