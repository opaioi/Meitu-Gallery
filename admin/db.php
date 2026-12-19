<?php
/**
 * 数据库查看器 —— 控制器
 * 职责：登录校验、备份下载 / 导出 / 只读 SQL / 重置数据库、表数据查询。
 * 视图：admin/views/db.php
 */
require_once __DIR__ . '/inc/admin-core.php';
require_once __DIR__ . '/../inc/pagination.php';
require_once __DIR__ . '/../func/backup.php';
admin_require_login();

$flash = '';
$sql_result = array();
$sql_cols = array();

// ========== 下载完整备份（GET 链接；POST 也已经过统一 CSRF 校验） ==========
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
    $real_dir = realpath($backup_dir);

    if ($real_path === false || $real_dir === false || !is_file($real_path)
        || dirname($real_path) !== $real_dir || !is_readable($real_path)) {
        http_response_code(404);
        exit('备份文件不存在。');
    }

    $size = @filesize($real_path);
    if ($size === false) {
        error_log('无法读取待下载的数据库备份：' . $filename);
        http_response_code(500);
        exit('备份文件暂时无法读取。');
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . $size);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    readfile($real_path);
    exit;
}

$pdo = db();

// ========== 获取所有表 ==========
$tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll();
$table_info = array();
foreach ($tables as $t) {
    $name = $t['name'];
    $count = $pdo->query("SELECT COUNT(*) FROM \"{$name}\"")->fetchColumn();
    $table_info[] = array('name' => $name, 'count' => (int)$count);
}

// ========== 导出（POST） ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'backup_now') {
        try {
            $backup = mt_create_db_backup('manual');
            $flash = '<div class="flash flash-success">完整备份已创建（'
                . e(mt_format_backup_size($backup['size']))
                . '），可在“最近备份”中下载。</div>';
        } catch (Throwable $e) {
            $flash = '<div class="flash flash-error">' . e($e->getMessage()) . '</div>';
        }
    }

    if ($action === 'export_table_sql') {
        $table = $_POST['table'] ?? '';
        if ($table) {
            header('Content-Type: application/sql; charset=utf-8');
            header('Content-Disposition: attachment; filename="meitu_' . $table . '_' . date('Ymd_His') . '.sql"');
            echo "-- 表: {$table}\n";
            $schema = $pdo->query("SELECT sql FROM sqlite_master WHERE name = '{$table}'")->fetchColumn();
            echo "{$schema};\n\n";
            $rows = $pdo->query("SELECT * FROM \"{$table}\"")->fetchAll();
            foreach ($rows as $row) {
                $cols = array_keys($row);
                $vals = array_map(function($v) use ($pdo) { return $v === null ? 'NULL' : $pdo->quote($v); }, array_values($row));
                echo "INSERT INTO \"{$table}\" (\"" . implode('","', $cols) . "\") VALUES (" . implode(',', $vals) . ");\n";
            }
            exit;
        }
    }

    if ($action === 'export_db_sql') {
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="meitu_full_' . date('Ymd_His') . '.sql"');
        echo "-- 美图库 SQLite 完整导出\n-- " . date('Y-m-d H:i:s') . "\n\n";
        foreach ($table_info as $t) {
            $name = $t['name'];
            echo "-- ===== {$name} =====\n";
            $schema = $pdo->query("SELECT sql FROM sqlite_master WHERE name = '{$name}'")->fetchColumn();
            echo "{$schema};\n\n";
            $rows = $pdo->query("SELECT * FROM \"{$name}\"")->fetchAll();
            foreach ($rows as $row) {
                $cols = array_keys($row);
                $vals = array_map(function($v) use ($pdo) { return $v === null ? 'NULL' : $pdo->quote($v); }, array_values($row));
                echo "INSERT INTO \"{$name}\" (\"" . implode('","', $cols) . "\") VALUES (" . implode(',', $vals) . ");\n";
            }
            echo "\n";
        }
        exit;
    }

    if ($action === 'export_csv') {
        $table = $_POST['table'] ?? '';
        if ($table) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="meitu_' . $table . '_' . date('Ymd_His') . '.csv"');
            $out = fopen('php://output', 'w');
            $rows = $pdo->query("SELECT * FROM \"{$table}\"")->fetchAll();
            if (!empty($rows)) {
                fputcsv($out, array_keys($rows[0]));
                foreach ($rows as $row) fputcsv($out, $row);
            }
            fclose($out);
            exit;
        }
    }

    if ($action === 'export_json') {
        $table = $_POST['table'] ?? '';
        if ($table) {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="meitu_' . $table . '_' . date('Ymd_His') . '.json"');
            echo json_encode($pdo->query("SELECT * FROM \"{$table}\"")->fetchAll(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    if ($action === 'run_sql') {
        $sql = trim($_POST['sql'] ?? '');
        $first_word = strtoupper(strtok(ltrim($sql), " \t\r\n("));
        $allowed = array('SELECT', 'PRAGMA', 'EXPLAIN');
        if (!in_array($first_word, $allowed)) {
            $flash = '<div class="flash flash-error">⚠️ 仅允许 SELECT / PRAGMA / EXPLAIN</div>';
        } elseif ($sql) {
            try {
                $sql_result = $pdo->query($sql)->fetchAll();
                $sql_cols = !empty($sql_result) ? array_keys($sql_result[0]) : array();
                $flash = '<div class="flash flash-success">✅ 返回 ' . count($sql_result) . ' 行</div>';
            } catch (Exception $e) {
                $flash = '<div class="flash flash-error">❌ ' . htmlspecialchars($e->getMessage()) . '</div>';
            }
        }
    }

    // ========== 重置数据库：清所有表 + 清锁 + 清 session → 跳 install ==========
    if ($action === 'reset_db') {
        // 1. 先关掉全局 PDO 连接（db() 里 WAL 模式是活跃写连接，不关会自己锁自己）
        $pdo->exec('PRAGMA journal_mode = DELETE'); // 退回 DELETE 模式 → checkpoint
        $pdo = null;
        unset($pdo);

        // 2. 清辅助锁文件（可能有上一个 FPM worker 残留的 .wal / .shm）
        $db_file = $db_config['file'];
        foreach (array('-wal', '-shm', '-journal', '.wal', '.shm', '.journal') as $sfx) {
            @unlink($db_file . $sfx);
        }

        // 3. 重新开一个临时连接来 DROP（这时全局 $pdo 已释放）
        // 注意：必须先 fetchAll() 关闭 sqlite_master 的游标，再逐条 DROP；
        // 否则同一连接上"边遍历边 DROP"会触发 SQLITE_LOCKED（database table is locked）。
        try {
            $tmp = new PDO('sqlite:' . $db_file);
            $tmp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $tmp->exec('PRAGMA foreign_keys = OFF');
            $drop_tables = $tmp->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($drop_tables as $tbl_name) {
                $tmp->exec('DROP TABLE IF EXISTS "' . $tbl_name . '"');
            }
            $tmp = null;
        } catch (Exception $e) {
            // 锁还没释放 → 跳过 DROP，直接走 install（它会先 unlink 整个 database.db）
        }

        // 重置会改变全部公开内容；缓存必须在跳转安装前清空。
        cache_clear_public();

        // 4. 清 install.lock
        $lock_path = __DIR__ . '/../install.lock';
        if (file_exists($lock_path)) @unlink($lock_path);

        // 5. 清 session（用户之前已登录，重置后 user_id 对不上新库）
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = array();
            if (ini_get('session.use_cookies')) {
                $p = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
            }
            @session_write_close();
            @session_destroy();
        }

        // 6. 清 uploads/ 磁盘孤儿文件
        $upload_root = __DIR__ . '/../uploads';
        if (is_dir($upload_root)) {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($upload_root, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $f) {
                if ($f->isFile()) @unlink($f->getPathname());
                elseif ($f->isDir()) @rmdir($f->getPathname());
            }
        }

        // 7. 最后：直接 unlink database.db 主文件最干净
        @unlink($db_file);

        // 8. 跳 install 页
        header('Location: ../install/index.php?action=check');
        exit;
    }
}

// ========== 查看单表 ==========
$current_table = $_GET['table'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 20;
$table_data = array();
$table_cols = array();
$total_rows = 0;
$total_pages = 1;

if ($current_table && in_array($current_table, array_column($table_info, 'name'), true)) {
    $total_rows = (int)$pdo->query("SELECT COUNT(*) FROM \"{$current_table}\"")->fetchColumn();
    $total_pages = max(1, (int)ceil($total_rows / $per_page));
    $page = min($page, $total_pages);
    $offset = ($page - 1) * $per_page;
    $cols = $pdo->query("PRAGMA table_info(\"{$current_table}\")")->fetchAll();
    $table_cols = array_column($cols, 'name');
    $table_data = $pdo->query("SELECT * FROM \"{$current_table}\" LIMIT {$per_page} OFFSET {$offset}")->fetchAll();
}

$db_name = basename($db_config['file'] ?? (__DIR__ . '/../data/database.db'));
$recent_backups = mt_list_db_backups(5);

admin_header(array('title' => '数据库', 'slug' => 'db', 'css' => array('db')));
include __DIR__ . '/views/db.php';
admin_footer(array('js' => array('db')));
