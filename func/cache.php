<?php
/**
 * 公开内容文件缓存（短 TTL）。
 *
 * 设计边界：
 *   - 只缓存匿名访客的公开 GET 数据，不缓存后台、POST、登录态内容；
 *   - 默认 TTL 60 秒，可通过 $site_config['public_cache_ttl'] 调整；
 *   - 任何 db_exec() 写操作成功后调用 cache_clear_public()，保证发布/设置
 *     修改后立即失效，不依赖每个控制器记得手动清理；
 *   - 每次清空递增“代际版本”，旧请求即使在失效后才结束，也不能把旧响应
 *     写回并继续命中；写文件采用“临时文件 + rename”，避免读到半截内容。
 *
 * 用法：
 *   $hit = cache_get('api_index');
 *   if ($hit !== null) { header('X-Cache: HIT'); echo $hit; exit; }
 *   cache_set('api_index', $json);
 */

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

/** 缓存目录（不存在时自动创建）。 */
function cache_dir() {
    $dir = dirname(__DIR__) . '/data/cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

/** 公开缓存 TTL（秒）；0 表示关闭，非法值回退 60。 */
function cache_ttl() {
    global $site_config;
    if (!is_array($site_config) || !array_key_exists('public_cache_ttl', $site_config)) {
        return 60;
    }
    $ttl = (int) $site_config['public_cache_ttl'];
    return $ttl < 0 || $ttl > 86400 ? 60 : $ttl;
}

/** 缓存代际文件：内容只有一个单调递增整数，可随时重建。 */
function cache_generation_file() {
    return cache_dir() . '/generation';
}

/** 读取当前代际；文件不存在或损坏时按 0 处理。 */
function cache_generation() {
    $file = cache_generation_file();
    if (!is_file($file)) {
        return 0;
    }
    $raw = @file_get_contents($file);
    return $raw === false ? 0 : max(0, (int) trim($raw));
}

/**
 * 当前请求开始生成响应时的代际。
 * API 应把它传给 cache_set()；未传时读取当前值（兼容旧调用）。
 */
function cache_snapshot_generation() {
    return cache_generation();
}

/**
 * 当前请求是否允许读写公开缓存。
 * 后台、CLI、POST、带管理员会话的请求一律绕过。
 */
function cache_request_is_public() {
    // tests/units.php 仅在 CLI 显式定义该常量来验证缓存；Web 无法定义它。
    if (PHP_SAPI === 'cli' && !(defined('MT_CACHE_TEST_PUBLIC') && MT_CACHE_TEST_PUBLIC)) {
        return false;
    }
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
    if ($method !== 'GET' && $method !== 'HEAD') {
        return false;
    }
    // 后台使用 admin_user_id；只要会话已启动且是管理员就绕过。
    if (session_status() === PHP_SESSION_ACTIVE
        && (!empty($_SESSION['admin_user_id']) || !empty($_SESSION['admin_id']))) {
        return false;
    }
    // 公开页面通常不会启动 Session。请求只要携带会话 Cookie，就保守地
    // 绕过文件缓存，避免把某个访客的会话状态写入匿名缓存。
    if (isset($_COOKIE[session_name()])) {
        return false;
    }
    $script = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '';
    if (strpos($script, '/admin/') !== false) {
        return false;
    }
    return true;
}

/** 把缓存键转成安全文件名（只保留哈希，不暴露原始路径）。 */
function cache_file($key) {
    return cache_dir() . '/' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $key) . '.cache';
}

/**
 * 读取缓存。
 *
 * @param string $key 缓存键
 * @return string|null 命中返回原始内容；未命中/过期/损坏返回 null
 */
function cache_get($key) {
    if (!cache_request_is_public() || cache_ttl() === 0) {
        return null;
    }
    $file = cache_file($key);
    if (!is_file($file)) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false) {
        return null;
    }
    // 文件头：expires|generation\n，正文可以包含任意二进制/JSON。
    $newline = strpos($raw, "\n");
    $header = $newline === false ? '' : substr($raw, 0, $newline);
    $parts = explode('|', $header);
    $expires = isset($parts[0]) ? (int) $parts[0] : 0;
    $generation = isset($parts[1]) ? (int) $parts[1] : -1;
    $data = $newline === false ? '' : substr($raw, $newline + 1);

    if ($newline === false || $expires <= 0 || $expires < time()
        || $generation !== cache_generation()) {
        @unlink($file);
        return null;
    }
    return $data;
}

/**
 * 写入缓存。
 *
 * @param string $key 缓存键
 * @param string $content 已序列化/JSON 的响应正文
 * @param int|null $ttl 有效期，默认读取配置；0 关闭
 * @param int|null $generation 响应开始时的代际，过期则拒绝回写
 * @return bool
 */
function cache_set($key, $content, $ttl = null, $generation = null) {
    if (!cache_request_is_public()) {
        return false;
    }
    $ttl = $ttl === null ? cache_ttl() : (int) $ttl;
    if ($ttl === 0) {
        return false;
    }
    $dir = cache_dir();
    if (!is_dir($dir) || !is_writable($dir)) {
        return false;
    }
    $generation = $generation === null ? cache_generation() : (int) $generation;
    // 查询数据库前后台可能刚写入；代际已变化时丢弃这次旧响应。
    if ($generation !== cache_generation()) {
        return false;
    }
    $ttl = max(1, $ttl);
    $file = cache_file($key);
    $tmp = $file . '.' . getmypid() . '.' . mt_rand(1000, 9999) . '.tmp';
    // 首行：过期时间|代际；正文从第一个换行后开始。
    $header = (time() + $ttl) . '|' . $generation . "\n";
    $written = @file_put_contents($tmp, $header . $content, LOCK_EX);
    if ($written === false) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    // rename 与代际检查之间仍可能发生失效，再检查一次并删除本代旧文件。
    if ($generation !== cache_generation()) {
        @unlink($file);
        return false;
    }
    return true;
}

/** 删除单个缓存键。 */
function cache_delete($key) {
    $file = cache_file($key);
    return is_file($file) ? @unlink($file) : true;
}

/**
 * 在排他锁内递增代际，避免两个并发写请求都从 N 写成 N+1。
 *
 * @return int 新代际；无法写入时返回 0
 */
function cache_bump_generation() {
    $file = cache_generation_file();
    $handle = @fopen($file, 'c+');
    if (!$handle) {
        return 0;
    }
    $generation = 0;
    if (flock($handle, LOCK_EX)) {
        $raw = stream_get_contents($handle);
        $generation = $raw === false ? 0 : (int) trim($raw);
        $generation = max(0, $generation) + 1;
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, (string) $generation);
        fflush($handle);
        flock($handle, LOCK_UN);
    }
    fclose($handle);
    clearstatcache(true, $file);
    return $generation;
}

/**
 * 清空全部公开内容缓存。
 * 数据库写操作后调用；缓存文件均可重建，不影响真实数据。
 */
function cache_clear_public() {
    $dir = cache_dir();
    if (!is_dir($dir)) {
        return;
    }

    // 先在锁内递增代际，再删除缓存文件。即使旧请求正在读取或准备 rename，
    // 其携带的旧代际也无法通过 cache_get() 的校验。
    cache_bump_generation();

    $files = glob($dir . '/*.cache');
    if ($files === false) {
        return;
    }
    foreach ($files as $file) {
        @unlink($file);
    }
}
