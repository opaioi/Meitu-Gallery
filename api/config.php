<?php
/**
 * API 公共入口
 * —— 统一处理：PDO 连接、JSON 输出、错误格式
 *
 * 使用方式：每个 api/*.php 的开头都 require_once 本文件
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../func/db.php';
require_once __DIR__ . '/../func/functions.php';
require_once __DIR__ . '/../func/cache.php';

// 统一输出 JSON（禁止 HTML 输出）
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-cache, must-revalidate');

/**
 * 返回成功响应
 * @param mixed $data 业务数据
 * @param int $code 业务码（0=成功）
 * @param string $cache_key 可选：公开 GET 缓存键，传入时缓存 JSON 正文
 * @param int|null $cache_generation 请求开始时的缓存代际，防止旧响应回写
 */
function json_ok($data = null, $code = 0, $cache_key = '', $cache_generation = null) {
    $json = json_encode(array(
        'success' => true,
        'code'    => $code,
        'data'    => $data,
    ), JSON_UNESCAPED_UNICODE);

    if ($cache_key !== '') {
        cache_set($cache_key, $json, null, $cache_generation);
    }
    echo $json;
    exit;
}

/**
 * 返回错误响应
 * @param string $msg 错误消息
 * @param int $code 业务码（非 0 表示错误）
 */
function json_err($msg = '参数错误', $code = 1, $http_status = 400) {
    http_response_code($http_status);
    echo json_encode(array(
        'success' => false,
        'code'    => $code,
        'message' => $msg,
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * 比较 Origin / Referer 与当前请求的主机（含非默认端口）
 *
 * @param string $url
 * @return bool
 */
function api_url_matches_host($url) {
    $parts = parse_url($url);
    if (empty($parts['host'])) return false;

    $url_host = strtolower($parts['host']);
    $url_port = isset($parts['port']) ? (int) $parts['port'] : null;

    $request_host = strtolower($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? ''));
    $request_port = null;

    $request_port_explicit = false;
    // HTTP_HOST 可能是 example.com、example.com:8080 或 [::1]:8080
    if (preg_match('/^\[([^\]]+)\](?::(\d+))?$/', $request_host, $m)) {
        $request_host = $m[1];
        if (isset($m[2])) {
            $request_port = (int) $m[2];
            $request_port_explicit = true;
        }
    } elseif (substr_count($request_host, ':') === 1) {
        list($request_host, $port) = explode(':', $request_host, 2);
        $request_port = (int) $port;
        $request_port_explicit = true;
    }

    if ($url_host !== $request_host) return false;

    // Host 带明确端口时精确比较；未带端口时兼容 HTTPS 反向代理，
    // 接受 Origin/Referer 中的 http(80) 或 https(443) 默认端口。
    if (!$request_port_explicit) {
        return $url_port === null || in_array($url_port, array(80, 443), true);
    }

    if ($url_port === null) {
        $url_scheme = strtolower($parts['scheme'] ?? '');
        $url_port = $url_scheme === 'https' ? 443 : 80;
    }

    return $url_port === $request_port;
}

/**
 * 受限模式下判断是否为本站浏览器请求
 *
 * X-MT-API 是自定义头：跨站网页发起的预检请求无法通过本接口校验，
 * 且接口不输出 Access-Control-Allow-Origin。
 * Sec-Fetch-Site / Origin / Referer 用于进一步识别跨站来源。
 * 注意：非浏览器程序可以伪造这些头，因此这不是 API Key 式的强鉴权。
 *
 * @return bool
 */
function api_request_is_same_site() {
    $fetch_site = strtolower($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
    if ($fetch_site !== '') {
        return $fetch_site === 'same-origin';
    }

    if (!empty($_SERVER['HTTP_ORIGIN'])) {
        return api_url_matches_host($_SERVER['HTTP_ORIGIN']);
    }

    if (!empty($_SERVER['HTTP_REFERER'])) {
        return api_url_matches_host($_SERVER['HTTP_REFERER']);
    }

    // 隐私策略可能移除 Referer；自定义头仅作为旧版浏览器的兜底。
    return true;
}

// 维护模式：开启时 API 一律返回 503（即使前台页面有标识也无法取数）
if (function_exists('maintenance_is_on') && maintenance_is_on()) {
    json_err('站点维护中，暂不可用', 503, 503);
}

// 后台“功能扩展”可关闭外部直接调用；旧库无此配置时保持默认开放。
if (my_option('api_external_enabled', '1') === '0') {
    $request_header = $_SERVER['HTTP_X_MT_API'] ?? '';
    if ($request_header !== '1' || !api_request_is_same_site()) {
        json_err('API 仅限本站页面调用', 403, 403);
    }
}

// 公开 API 轻量限流：每 IP 每分钟 100 次（正常浏览远低于此）。
if (function_exists('mt_rate_limit')) {
    $api_limit = mt_rate_limit('api', mt_client_ip(), 100, 60);
    if (!$api_limit['allowed']) {
        if (!headers_sent()) header('Retry-After: ' . $api_limit['retry_after']);
        json_err('请求过于频繁，请稍后再试', 429, 429);
    }
}

// 运行时间：响应头输出本次请求 PHP 耗时（毫秒）—— 受总开关控制
if (function_exists('page_exec_ms') && my_option('exec_time_enabled', '0') === '1') {
    header('X-Response-Time: ' . number_format(page_exec_ms(), 1) . 'ms');
}
