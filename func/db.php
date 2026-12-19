<?php
/**
 * 数据库连接与基础操作 - SQLite
 *
 * 时间统一策略：
 * - local_now() → date('Y-m-d H:i:s') PHP 原生生成（根据 config.php 的 Asia/Shanghai）
 * - 存进 SQLite 就是正确的本地时间字符串
 * - 读出来原样返回，不做补偿
 * - 禁止直接用 SQLite 的 datetime('now')（它永远返回 UTC！）
 *
 * SQLite 锁处理：
 * - WAL 模式下 PHP-FPM worker 超时/崩溃、服务重启会留下 .wal / .shm / -journal 文件
 *   导致 SQLSTATE HY000 code 6 "database table is locked"
 * - 连接前自动清理"陈旧锁文件"（mtime > 60s 的辅助文件）
 * - 连接失败则重试 3 次（每次 400ms）
 * - 最终仍失败 → 输出友好的维护页，引导用户手动清锁
 */

// 禁止通过 Web 直接访问本文件；返回 404，避免暴露目录结构。
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config.php';

// 仅供 tests/pagination.php 在 CLI 下使用隔离数据库副本。
// Web 入口无法定义该常量，因此不存在通过请求切换数据库的风险。
if (PHP_SAPI === 'cli' && defined('MT_TEST_DB_FILE')) {
    $db_config['file'] = MT_TEST_DB_FILE;
}

$pdo = null;

/**
 * 清理陈旧的 -shm 共享内存索引文件
 *
 * 安全边界：只删 -shm，绝不自动删 -wal / -journal！
 * WAL 里可能还有未 checkpoint 的已提交数据，删掉会丢数据；
 * SQLite 下次打开时会依据 -wal 自动恢复。
 * Windows 下若仍有进程占用 -shm，unlink 会失败（安全）。
 *
 * @param string $db_file 数据库主文件绝对路径
 * @param int $stale_seconds 判定为"陈旧"的秒数
 * @return array 删除成功的文件列表
 */
function _sql_clean_stale_locks($db_file, $stale_seconds = 60) {
    $removed = array();
    $dir = dirname($db_file);
    $base = basename($db_file);
    $candidates = array($base . '-shm', $base . '.shm');
    foreach ($candidates as $name) {
        $path = $dir . DIRECTORY_SEPARATOR . $name;
        if (!file_exists($path)) continue;
        $mtime = @filemtime($path);
        if ($mtime === false) continue;
        if ((time() - $mtime) > $stale_seconds) {
            if (@unlink($path)) $removed[] = $name;
        }
    }
    return $removed;
}

/**
 * 友好的"数据库锁死"页面（替代裸 Fatal error）
 */
function _sql_locked_page($db_file, $removed) {
    http_response_code(503);
    $lock_dir = dirname($db_file);
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">';
    echo '<title>数据库暂时不可用</title>';
    echo '<link rel="stylesheet" href="/css/dberror.css"></head><body>';
    echo '<div class="card">';
    echo '<div class="icon">⚠️</div>';
    echo '<h1>数据库暂时不可用</h1>';
    echo '<p>SQLite 文件被占用（PHP worker 超时或服务重启后遗留了锁文件）。</p>';
    if (!empty($removed)) {
        echo '<p class="removed">已尝试自动清理：' . count($removed) . ' 个陈旧锁文件</p>';
    }
    echo '<div class="hint">';
    echo '<p><b>建议先重启 phpstudy 的 PHP / Nginx 服务</b>，释放被占用的数据库文件。</p>';
    echo '<p>若重启后仍提示锁死，可删除同目录下的 <code>-shm</code> 共享内存文件；<b>不要删除 <code>-wal</code> 与 <code>-journal</code></b>（可能含尚未写入主库的数据）。</p>';
    echo '<code>' . htmlspecialchars($lock_dir, ENT_QUOTES, 'UTF-8') . '</code>';
    echo '<p>主数据库文件 <code>' . htmlspecialchars(basename($db_file), ENT_QUOTES, 'UTF-8') . '</code> <b>切勿删除</b>。</p>';
    echo '</div>';
    echo '</div></body></html>';
    exit;
}

/**
 * 数据库尚未安装时的检查页地址。
 * 优先复用 site_url()；在 functions.php 尚未加载时，也能根据真实入口
 * 反推出 /50tu 这样的安装子目录，避免跳转到域名根目录。
 */
function mt_install_check_url() {
    if (function_exists('site_url')) {
        return site_url('/install/index.php?action=check');
    }

    $project_root = str_replace('\\', '/', dirname(__DIR__));
    $script_filename = str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? '');
    $script_name = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $base_path = '';

    if ($script_filename !== '' && strpos($script_filename, $project_root) === 0) {
        $relative = ltrim(substr($script_filename, strlen($project_root)), '/');
        if ($relative !== '' && substr($script_name, -strlen($relative)) === $relative) {
            $base_path = rtrim(substr($script_name, 0, -strlen($relative)), '/');
        }
    }
    return $base_path . '/install/index.php?action=check';
}

function db() {
    global $pdo, $db_config;
    if ($pdo !== null) return $pdo;

    // ========== 前置守卫：DB 未就绪 → 跳 install ==========
    $is_install = PHP_SAPI !== 'cli' && strpos($_SERVER['SCRIPT_NAME'] ?? '', '/install/') !== false;
    if (!$is_install) {
        $file = $db_config['file'];
        if (!file_exists($file)) {
            http_response_code(302);
            header('Location: ' . mt_install_check_url());
            exit;
        }
        // 自动清理陈旧锁文件（前置守卫阶段先尝试一次）
        _sql_clean_stale_locks($file, 60);
        // probe 连接：如果这里锁了，重试一次后再决定跳 install 还是报错
        try {
            $probe = new PDO("sqlite:" . $file);
            $probe->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $probe->query("SELECT 1"); // 实际验证能不能读
            $has_table = $probe->query("SELECT name FROM sqlite_master WHERE type='table' AND name='meitu_users'")->fetchColumn();
            if (!$has_table) {
                http_response_code(302);
                header('Location: ' . mt_install_check_url());
                exit;
            }
        } catch (PDOException $e) {
            // probe 也锁了 → 再清一次 + 给用户提示
            $removed = _sql_clean_stale_locks($file, 10); // mtime > 10s 都删（可能是秒级锁）
            _sql_locked_page($file, $removed);
        }
    }
    // ========================================================

    // 主 PDO 连接：重试 3 次，每次 400ms 间隔
    $last_err = null;
    $removed_any = array();
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        try {
            $dir = dirname($db_config['file']);
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $pdo = new PDO("sqlite:" . $db_config['file'], null, null, array(
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 5, // 5 秒 busy timeout
            ));
            $pdo->exec("PRAGMA journal_mode = WAL");
            $pdo->exec("PRAGMA synchronous = NORMAL");
            $pdo->exec("PRAGMA foreign_keys = ON");
            mt_ensure_indexes($pdo);
            return $pdo; // 成功
        } catch (PDOException $e) {
            $last_err = $e;
            // 如果是 "database locked" 错误 → 清陈旧锁文件
            if (strpos($e->getMessage(), 'locked') !== false) {
                $removed_any = array_merge($removed_any, _sql_clean_stale_locks($db_config['file'], 1));
            }
            // 最后一次失败 → 输出友好提示
            if ($attempt === 3) {
                _sql_locked_page($db_config['file'], $removed_any);
            }
            // 等 400ms 再试
            usleep(400000);
        }
    }
    error_log('数据库连接失败：' . ($last_err ? $last_err->getMessage() : '未知错误'));
    if (!headers_sent()) {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
    }
    if (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/api/') !== false) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('success' => false, 'message' => '数据库暂时不可用，请稍后重试'));
    } else {
        echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8"><title>数据库暂时不可用</title></head>'
           . '<body><main><h1>数据库暂时不可用</h1><p>请稍后刷新重试；如持续出现，请联系管理员查看日志。</p></main></body></html>';
    }
    exit;
}

/**
 * 获取当前本地时间字符串（写入 DB 用这个，不要用 SQLite 的 datetime('now')）
 */
function local_now() { return date('Y-m-d H:i:s'); }

function db_query($sql, $params = array()) {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}
function db_fetch($sql, $params = array()) {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row ?: null;
}
function db_exec($sql, $params = array()) {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $row_count = $stmt->rowCount();

    // 任何 INSERT/UPDATE/DELETE 成功后统一清空公开内容缓存。
    // 缓存都可重建，宁可多清一次，也不要让访客看到已删除/下架的数据。
    if (function_exists('cache_clear_public')) {
        cache_clear_public();
    }
    return $row_count;
}
function db_last_id() { return db()->lastInsertId(); }

/**
 * 旧库增量补齐查询索引。
 * 使用静态标记，保证每个请求最多检查一次；IF NOT EXISTS 不重建表、不改数据。
 */
function mt_ensure_indexes($pdo = null) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo = $pdo ?: db();
        $expected = array('idx_images_post_sort', 'idx_posts_status_date', 'idx_ads_position_status_sort');
        $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'index' AND name IN ('idx_images_post_sort','idx_posts_status_date','idx_ads_position_status_sort')");
        $existing = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $stmt->closeCursor();
        if (count($existing) === count($expected)) return;

        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_images_post_sort ON meitu_images(post_id, img_sort, id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_posts_status_date ON meitu_posts(post_status, post_date DESC, id DESC)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ads_position_status_sort ON meitu_ads(ad_position, ad_status, ad_sort)");
    } catch (Throwable $e) {
        error_log('创建数据库索引失败：' . $e->getMessage());
    }
}
