<?php
/**
 * 站点安全与审计基础函数
 *
 * - 安全响应头 / 安全 Session Cookie
 * - 登录与 API 的轻量文件限流
 * - 管理员操作、登录日志（JSON Lines，按天切分，自动清理）
 * - 生产环境异常日志与友好错误页
 *
 * 日志目录：data/logs/，已由 Apache/Nginx 配置禁止直接访问。
 */

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

/**
 * 当前请求是否 HTTPS（兼容常见反向代理的 X-Forwarded-Proto）
 */
function mt_is_https() {
    if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') return true;
    if (($_SERVER['SERVER_PORT'] ?? '') == 443) return true;
    $forwarded = strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '');
    return $forwarded === 'https';
}

/**
 * 安全响应头。已由 Web 服务器设置的同名头可能重复，
 * 因此这里只补 PHP 层最关键的几个；上线 HTTPS 后可在 vhost 开启 HSTS。
 */
function mt_security_headers() {
    if (headers_sent()) return;
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}

/**
 * 启动安全 Session（后台使用）
 */
function mt_start_session() {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    if (headers_sent()) return;

    $secure = mt_is_https();
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params(array(
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ));
    } else {
        session_set_cookie_params(0, '/; SameSite=Lax', '', $secure, true);
    }
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    @session_start();
}

/**
 * 客户端 IP。默认只信任 REMOTE_ADDR，避免伪造 X-Forwarded-For 绕过限流。
 * 如站点在 CDN/反代后，应在 config.php 配置可信代理后再解析转发头。
 */
function mt_client_ip() {
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 64);
}

/**
 * data 下的运行目录（自动创建并放空 index.html）
 */
function mt_data_dir($sub) {
    $base = dirname(__DIR__) . '/data';
    $dir = $base . DIRECTORY_SEPARATOR . trim($sub, '/\\');
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    if (is_dir($dir)) {
        $index = $dir . DIRECTORY_SEPARATOR . 'index.html';
        if (!is_file($index)) @file_put_contents($index, '<!DOCTYPE html><html><head><meta charset="utf-8"><title></title></head><body></body></html>');
        $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($htaccess)) @file_put_contents($htaccess, "Require all denied\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n");
    }
    return $dir;
}

/* ==================== 日志 ==================== */

/**
 * 写一条 JSON Lines 日志
 *
 * @param string $channel operation|login|error
 * @param string $event
 * @param array  $context
 */
function mt_log_event($channel, $event, $context = array()) {
    static $last_cleanup = 0;

    $channel = preg_replace('/[^a-z0-9_-]/i', '', (string)$channel);
    if ($channel === '') $channel = 'app';

    try {
        $dir = mt_data_dir('logs');
        $file = $dir . DIRECTORY_SEPARATOR . $channel . '-' . date('Y-m-d') . '.log';

        // 强制脱敏：即使调用方误传也不记录这些字段
        foreach (array('password', 'password_confirm', 'new_password', 'old_password', '_token', 'csrf_token', 'token', 'captcha') as $secret) {
            unset($context[$secret]);
        }
        $context = mt_log_scrub($context);

        $record = array(
            'time'    => date('Y-m-d H:i:s'),
            'ip'      => mt_client_ip(),
            'event'   => (string)$event,
            'user_id' => isset($_SESSION['admin_user_id']) ? (int)$_SESSION['admin_user_id'] : 0,
            'user'    => $_SESSION['admin_username'] ?? '',
            'context' => $context,
        );
        $line = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($line !== false) {
            @file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX);
        }

        // 每天最多清理一次过期日志
        if (time() - $last_cleanup > 86400) {
            $last_cleanup = time();
            mt_log_cleanup($dir, 30);
        }
    } catch (Throwable $e) {
        error_log('写入站点日志失败：' . $e->getMessage());
    }
}

/**
 * 递归清理上下文中的敏感键，并限制标量长度
 */
function mt_log_scrub($value, $depth = 0) {
    if ($depth > 3) return '[depth-limit]';
    if (is_array($value)) {
        $out = array();
        foreach ($value as $k => $v) {
            $key = strtolower((string)$k);
            if (strpos($key, 'password') !== false || strpos($key, 'token') !== false || $key === 'captcha') {
                continue;
            }
            $out[$k] = mt_log_scrub($v, $depth + 1);
        }
        return $out;
    }
    if (is_object($value)) return '[object]';
    if (is_string($value) && strlen($value) > 500) return substr($value, 0, 500) . '…';
    return $value;
}

/**
 * 删除 $days 天前的本站日志文件（只删符合命名规则的 .log）
 */
function mt_log_cleanup($dir, $days = 30) {
    $cutoff = time() - max(1, (int)$days) * 86400;
    $files = @glob($dir . DIRECTORY_SEPARATOR . '*-????-??-??.log');
    if (!$files) return;
    foreach ($files as $file) {
        if (is_file($file) && @filemtime($file) < $cutoff) @unlink($file);
    }
}

/**
 * 读取指定频道、日期的日志（支持分页）
 *
 * @param string $channel operation|login
 * @param string $date    YYYY-MM-DD
 * @param int    $limit   每页条数（0 表示不分页，返回全部）
 * @param int    $page    页码，从 1 开始
 * @return array {rows: [...], total: int, page: int, per_page: int, pages: int}
 */
function mt_read_logs($channel, $date, $limit = 0, $page = 1) {
    $channel = preg_replace('/[^a-z0-9_-]/i', '', (string)$channel);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return array('rows' => array(), 'total' => 0, 'page' => 1, 'per_page' => 0, 'pages' => 0);
    }
    $file = mt_data_dir('logs') . DIRECTORY_SEPARATOR . $channel . '-' . $date . '.log';
    if (!is_file($file)) {
        return array('rows' => array(), 'total' => 0, 'page' => 1, 'per_page' => 0, 'pages' => 0);
    }

    // 只读文件尾部最多 1MB，避免超大日志吃内存
    $size = @filesize($file);
    if ($size === false) $size = 0;
    $start = max(0, (int)$size - 1048576);
    $fp = @fopen($file, 'rb');
    if (!$fp) {
        return array('rows' => array(), 'total' => 0, 'page' => 1, 'per_page' => 0, 'pages' => 0);
    }
    fseek($fp, $start);
    if ($start > 0) fgets($fp); // 丢弃可能被截断的第一行
    $lines = array();
    while (($line = fgets($fp)) !== false) {
        $line = trim($line);
        if ($line !== '') $lines[] = $line;
    }
    fclose($fp);

    $records = array();
    foreach ($lines as $line) {
        $row = json_decode($line, true);
        if (is_array($row)) $records[] = $row;
    }

    // 最新的在前
    $records = array_reverse($records);
    $total = count($records);

    // 不分页 —— 全部返回（兼容健康检查页的调用方式）
    $limit = (int)$limit;
    if ($limit <= 0) {
        return array('rows' => $records, 'total' => $total, 'page' => 1, 'per_page' => 0, 'pages' => 1);
    }

    $page = max(1, (int)$page);
    $pages = max(1, (int)ceil($total / $limit));
    if ($page > $pages) $page = $pages;
    $offset = ($page - 1) * $limit;
    $rows = array_slice($records, $offset, $limit);

    return array(
        'rows'     => $rows,
        'total'    => $total,
        'page'     => $page,
        'per_page' => $limit,
        'pages'    => $pages,
    );
}

/* ==================== 文件限流 ==================== */

/**
 * 固定时间窗限流（文件 + 排他锁）
 *
 * @param string $bucket  限流名称（如 login_ip / api）
 * @param string $key     维度（IP / 用户名）
 * @param int    $max     窗口内最大次数
 * @param int    $window  窗口秒数
 * @return array {allowed, retry_after, count}
 */
function mt_rate_limit($bucket, $key, $max, $window) {
    $dir = mt_data_dir('security');
    $hash = hash('sha256', $bucket . '|' . $key);
    $file = $dir . DIRECTORY_SEPARATOR . preg_replace('/[^a-z0-9_-]/i', '', $bucket) . '-' . $hash . '.json';
    $now = time();
    $max = max(1, (int)$max);
    $window = max(1, (int)$window);

    $fp = @fopen($file, 'c+');
    if (!$fp) return array('allowed' => true, 'retry_after' => 0, 'count' => 0); // 文件不可写时不阻断业务
    @flock($fp, LOCK_EX);

    $raw = stream_get_contents($fp);
    $data = $raw ? json_decode($raw, true) : array();
    if (!is_array($data)) $data = array();
    $start = (int)($data['window_start'] ?? 0);
    $count = (int)($data['count'] ?? 0);
    if ($start <= 0 || $now - $start >= $window) {
        $start = $now;
        $count = 0;
    }

    $allowed = $count < $max;
    if ($allowed) $count++;
    $retry = $allowed ? 0 : max(1, $window - ($now - $start));

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode(array('window_start' => $start, 'count' => $count)));
    fflush($fp);
    @flock($fp, LOCK_UN);
    fclose($fp);

    // 低概率清理 2 天前的限流文件
    if (mt_rand_small_chance(1)) mt_cleanup_rate_files($dir);

    return array('allowed' => $allowed, 'retry_after' => $retry, 'count' => $count);
}

/**
 * 清除某个限流桶（登录成功后调用）
 */
function mt_rate_limit_reset($bucket, $key) {
    $dir = mt_data_dir('security');
    $hash = hash('sha256', $bucket . '|' . $key);
    $file = $dir . DIRECTORY_SEPARATOR . preg_replace('/[^a-z0-9_-]/i', '', $bucket) . '-' . $hash . '.json';
    if (is_file($file)) @unlink($file);
}

function mt_rand_small_chance($percent) {
    try {
        return random_int(1, 100) <= max(1, (int)$percent);
    } catch (Throwable $e) {
        return mt_rand(1, 100) <= max(1, (int)$percent);
    }
}

function mt_cleanup_rate_files($dir) {
    $files = @glob($dir . DIRECTORY_SEPARATOR . '*.json');
    if (!$files) return;
    $cutoff = time() - 172800;
    foreach ($files as $file) {
        if (is_file($file) && @filemtime($file) < $cutoff) @unlink($file);
    }
}

/* ==================== 错误处理 ==================== */

/**
 * 生产环境错误处理：详细错误进日志，不向访问者暴露路径/SQL。
 * CLI 测试仍保留 display_errors，便于发现问题。
 */
function mt_register_error_handling() {
    if (PHP_SAPI === 'cli') return;

    @ini_set('display_errors', '0');
    @ini_set('log_errors', '1');
    $log_dir = mt_data_dir('logs');
    if (is_dir($log_dir) && is_writable($log_dir)) {
        @ini_set('error_log', $log_dir . DIRECTORY_SEPARATOR . 'php-error.log');
    }

    set_exception_handler(function ($e) {
        error_log('未捕获异常：' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        if (!headers_sent()) {
            http_response_code(500);
            $is_api = strpos($_SERVER['SCRIPT_NAME'] ?? '', '/api/') !== false
                || strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
            if ($is_api) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(array('success' => false, 'message' => '服务器内部错误'));
            } else {
                header('Content-Type: text/html; charset=utf-8');
                echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8"><title>服务暂时不可用</title></head>'
                   . '<body><main><h1>服务暂时不可用</h1><p>请稍后刷新重试；如持续出现，请联系管理员查看日志。</p></main></body></html>';
            }
        }
    });
}
