<?php
/**
 * 备份管理 —— 只读列表、手动创建、历史下载
 *
 * 每周自动创建 1 份 weekly 备份（maybe_weekly_backup 在 admin-core 里按 ISO 周触发）；
 * 手动备份走 action=create_backup；两者统一纳入 20 份总保留上限。
 */
require_once __DIR__ . '/inc/admin-core.php';
require_once __DIR__ . '/../func/backup.php';
admin_require_login();

$flash = '';

// ========== 手动删除单份备份（POST） ==========
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'delete_backup') {
    csrf_check();
    $filename = basename((string)($_POST['file'] ?? ''));
    $backup_dir = mt_backup_dir();
    if ($filename === '' || !preg_match('/^database-[\w-]+\.db$/', $filename)) {
        $flash = '<div class="flash flash-error">备份文件名不合法，拒绝删除</div>';
    } else {
        $real_path = realpath($backup_dir . DIRECTORY_SEPARATOR . $filename);
        $real_dir = realpath($backup_dir);
        if ($real_path === false || strpos($real_path, $real_dir . DIRECTORY_SEPARATOR) !== 0 || !is_file($real_path)) {
            $flash = '<div class="flash flash-error">备份文件不存在</div>';
        } else {
            @unlink($real_path);
            mt_prune_backups_total($backup_dir, 20);
            mt_log_event('operation', 'backup_deleted', array('file' => $filename));
            $flash = '<div class="flash flash-success">备份已删除</div>';
        }
    }
}

// ========== 手动创建备份（POST） ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_backup') {
    try {
        $backup = mt_create_db_backup('manual');
        $dir = mt_backup_dir();
        mt_prune_backups_total($dir, 20);
        $flash = '<div class="flash flash-success">完整备份已创建（'
            . e(mt_format_backup_size($backup['size']))
            . '），已纳入 20 份总保留。</div>';
    } catch (Throwable $e) {
        $flash = '<div class="flash flash-error">' . e($e->getMessage()) . '</div>';
    }
}

// ========== 下载备份（POST 或 GET，CSRF 已由 admin-core 统一校验） ==========
$download_action = $_GET['action'] ?? ($_POST['action'] ?? '');
if ($download_action === 'download_backup') {
    $filename = basename((string)($_GET['file'] ?? ($_POST['file'] ?? '')));

    if ($filename === '' || !preg_match('/^database-[\w-]+\.db$/', $filename)) {
        http_response_code(404);
        exit('备份文件不存在。');
    }

    $backup_dir = mt_backup_dir();
    $path = $backup_dir . DIRECTORY_SEPARATOR . $filename;
    $real_path = realpath($path);

    if ($real_path === false
        || strpos($real_path, realpath($backup_dir)) !== 0
        || !is_file($real_path)) {
        http_response_code(404);
        exit('备份文件不存在。');
    }

    $size = @filesize($real_path);
    if ($size === false) {
        $size = 0;
    }

    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
    header('Content-Length: ' . (int) $size);
    header('Cache-Control: private, no-cache, must-revalidate');
    header('Pragma: public');

    readfile($real_path);
    exit;
}

// ========== 读取备份列表（最多 20 份） ==========
$backups = mt_list_db_backups(20);
$total_count = count(mt_list_db_backups(100));
$latest_backup = !empty($backups) ? $backups[0] : null;

admin_header(array(
    'title' => '备份管理',
    'slug' => 'extend',
    'css' => array('backups-logs'),
    'body_class' => 'backups-page',
));

// 视图变量：$flash $backups $total_count $latest_backup
include __DIR__ . '/views/backups.php';

admin_footer();
