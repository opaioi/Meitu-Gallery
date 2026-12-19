<?php
/**
 * func/picbed.php — 图床对接核心
 *
 * 配置层次（优先级从高到低）：
 *   1. DB meitu_options.picbed_config （后台可改，运营级配置）
 *   2. config.php 的 $picbed_config （敏感凭据 + 默认值，安全兜底）
 *
 *   → API Key / Basic Auth 凭据永远留 config.php（不走 DB、不会被静态下载）
 *   → 开关 / URL / 超时 / 本地保留 走 DB（后台可视化管理）
 *
 * Provider：任意 multipart 图片上传 endpoint（Telegraph / SM.MS / 七牛云 / OSS 等）。
 * 所有失败静默降级返回 false，调用方保持本地路径。
 */

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

/**
 * 默认配置（config.php 没写、DB 也没值时的兜底）
 */
function picbed_defaults() {
    return array(
        'enabled'      => false,
        'provider'     => 'telegraph',
        'upload_url'   => 'https://blog.javmm.eu.org/upload',
        'timeout'      => 30,
        'keep_local'   => true,
        // 敏感凭据（config.php 覆盖才生效；DB 永远不存这些）
        'http_basic_user' => '',
        'http_basic_pass' => '',
    );
}

/**
 * 读取图床配置（合并三层：defaults → DB → config.php 覆盖敏感字段）
 */
function picbed_config() {
    global $picbed_config;

    // 1) 默认
    $cfg = picbed_defaults();

    // 2) DB（后台存的运营配置）
    $saved = my_option('picbed_config', array());
    if (is_array($saved) && !empty($saved)) {
        $cfg = array_merge($cfg, $saved);
    }

    // 3) config.php 覆盖敏感凭据 + 允许 config.php 强制 override 任何字段
    //    只覆盖用户在 config.php 里显式填写的值（非空）
    if (is_array($picbed_config ?? null)) {
        foreach ($picbed_config as $k => $v) {
            if ($v !== '' && $v !== null) {
                $cfg[$k] = $v;
            }
        }
    }

    return $cfg;
}

/**
 * 后台保存运营级配置（写 meitu_options.picbed_config）。
 * 运营级字段（enabled/provider/url/timeout/keep_local/http_basic_user/pass）都从后台表单接收。
 * config.php 里的值作为强制覆盖（非空即覆盖 DB），用于紧急兜底。
 */
function picbed_save_admin_config($post) {
    $cfg = picbed_config();  // 先拿现有合并值

    // 运营字段（后台可改）
    $cfg['enabled']    = !empty($post['enabled']) ? 1 : 0;
    $cfg['provider']   = trim((string)($post['provider'] ?? ''));
    $cfg['upload_url'] = trim((string)($post['upload_url'] ?? ''));
    $cfg['timeout']    = max(5, min(120, (int)($post['timeout'] ?? 30)));
    $cfg['keep_local'] = !empty($post['keep_local']) ? 1 : 0;
    $cfg['http_basic_user'] = trim((string)($post['http_basic_user'] ?? ''));
    $cfg['http_basic_pass'] = trim((string)($post['http_basic_pass'] ?? ''));

    // config.php 强制覆盖（非空即覆盖 DB 值，用于紧急兜底）
    global $picbed_config;
    foreach (array('http_basic_user', 'http_basic_pass') as $k) {
        if (!empty($picbed_config[$k])) $cfg[$k] = (string)$picbed_config[$k];
    }

    $json = json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $exists = db_fetch("SELECT id FROM meitu_options WHERE opt_key = ?", array('picbed_config'));
    if ($exists) {
        db_exec("UPDATE meitu_options SET opt_value = ? WHERE id = ?", array($json, $exists['id']));
    } else {
        db_exec(
            "INSERT INTO meitu_options (opt_key, opt_value, opt_desc) VALUES (?, ?, ?)",
            array('picbed_config', $json, '图床对接配置（JSON）')
        );
    }
    my_option_flush_cache();
    return $cfg;
}

function picbed_enabled() {
    $cfg = picbed_config();
    return !empty($cfg['enabled']);
}

/**
 * 上传一张图片到图床。
 *
 * @param string $localPath 本地绝对路径（rename / move_uploaded_file 之后）
 * @return string|false 成功返回 CDN URL，失败返回 false（调用方保持本地路径）
 */
function picbed_upload($localPath) {
    $cfg = picbed_config();
    if (empty($cfg['enabled'])) return false;
    if (!is_file($localPath) || !is_readable($localPath)) return false;

    $uploadUrl = trim($cfg['upload_url'] ?? '');
    if ($uploadUrl === '') return false;

    $ch = curl_init($uploadUrl);
    if (!$ch) return false;

    $timeout = max(5, (int)($cfg['timeout'] ?? 30));

    $mime = mime_content_type($localPath);
    if (!$mime) $mime = 'application/octet-stream';
    $postFields = array(
        'file' => new CURLFile($localPath, $mime, basename($localPath)),
    );

    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(10, $timeout));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_USERAGENT, 'MeituPicbed/1.0 (+50tu)');

    // Basic Auth（config.php 敏感凭据）
    if (!empty($cfg['http_basic_user'])) {
        curl_setopt($ch, CURLOPT_USERPWD, $cfg['http_basic_user'] . ':' . ($cfg['http_basic_pass'] ?? ''));
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
    }

    $resp = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($resp === false || $httpCode < 200 || $httpCode >= 300) {
        error_log("[picbed] upload failed: local=" . basename($localPath)
            . " http=$httpCode err=$curlErr body=" . substr((string)$resp, 0, 200));
        return false;
    }

    // 解析返回 JSON（兼容 Telegraph / SM.MS / 多种 Provider）
    $data = json_decode((string)$resp, true);
    $url = null;
    if (is_array($data)) {
        if (isset($data['data']) && is_string($data['data']))            $url = $data['data'];
        elseif (isset($data['data']['url']) && is_string($data['data']['url'])) $url = $data['data']['url'];
        elseif (isset($data['url']) && is_string($data['url']))          $url = $data['url'];
    }
    if (!$url && preg_match('#https?://[^\s"<>]+#i', (string)$resp, $m)) {
        $url = $m[0];
    }

    if (!$url) {
        error_log("[picbed] upload OK but no URL in response: " . substr((string)$resp, 0, 300));
        return false;
    }

    error_log("[picbed] upload OK: " . basename($localPath) . " → $url");
    return $url;
}

/**
 * 测试图床接口连通性（后台设置页用）。
 */
function picbed_test() {
    $cfg = picbed_config();
    if (empty($cfg['enabled'])) {
        return array('ok' => false, 'message' => '图床未启用（请先在后台开启开关）', 'url' => null);
    }
    if (empty($cfg['upload_url'])) {
        return array('ok' => false, 'message' => '未配置上传接口 URL', 'url' => null);
    }

    // 用有合法扩展名的临时文件（Telegraph 拒绝 .tmp）
    $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'picbed_test_' . time() . '.png';
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==');
    file_put_contents($tmp, $png);

    $url = picbed_upload($tmp);
    @unlink($tmp);

    if ($url) {
        return array('ok' => true, 'message' => '连通成功 ✓', 'url' => $url);
    }
    return array('ok' => false, 'message' => '上传失败，详见 data/logs/php-error.log', 'url' => null);
}

/**
 * 批量迁移存量图片到图床（分批，避免 PHP 超时）。
 */
function picbed_migrate($limit = 50) {
    $cfg = picbed_config();
    if (empty($cfg['enabled'])) {
        return array('ok' => 0, 'skip' => 0, 'fail' => 0, 'done' => false);
    }

    $rows = db_query(
        "SELECT id, img_url FROM meitu_images WHERE img_url LIKE 'uploads/%' LIMIT " . (int)$limit
    );

    $ok = 0; $skip = 0; $fail = 0;
    $root = dirname(__DIR__);

    foreach ($rows as $row) {
        $local = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $row['img_url']);
        if (!is_file($local)) { $skip++; continue; }

        $cdnUrl = picbed_upload($local);
        if ($cdnUrl) {
            db_exec('UPDATE meitu_images SET img_url = ? WHERE id = ?', array($cdnUrl, $row['id']));
            $ok++;
        } else {
            $fail++;
        }
    }

    $remaining = db_fetch("SELECT COUNT(*) AS c FROM meitu_images WHERE img_url LIKE 'uploads/%'");
    return array(
        'ok' => $ok, 'skip' => $skip, 'fail' => $fail,
        'done' => ((int)$remaining['c'] === 0),
        'remaining' => (int)$remaining['c'],
    );
}

function picbed_is_cdn($imgUrl) {
    return is_string($imgUrl) && preg_match('#^https?://#i', $imgUrl) === 1;
}
