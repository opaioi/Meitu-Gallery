<?php
/**
 * 后台安全辅助
 *
 * CSRF 防护：
 * - 所有 POST 表单输出 csrf_field()
 * - 所有 AJAX 在 FormData / 请求头中携带 X-CSRF-Token
 * - admin-core 会对已登录用户的 POST 统一调用 csrf_check()
 */

if (!defined('MEITU_ADMIN')) {
    define('MEITU_ADMIN', true);
}

/**
 * 获取当前 session 的 CSRF token（不存在则生成）
 */
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * 输出表单隐藏域
 */
function csrf_field() {
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

/**
 * 读取本次请求携带的 token（POST 或请求头）
 */
function csrf_request_token() {
    if (!empty($_POST['_token'])) {
        return (string) $_POST['_token'];
    }
    if (!empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        return (string) $_SERVER['HTTP_X_CSRF_TOKEN'];
    }
    return '';
}

/**
 * 校验 POST 请求，失败时按 AJAX / 普通表单分别响应并退出
 *
 * @param bool $json_only 强制 JSON 输出（upload.php 等纯接口使用）
 */
function csrf_check($json_only = false) {
    $sent = csrf_request_token();
    $known = $_SESSION['csrf_token'] ?? '';

    if ($known !== '' && $sent !== '' && hash_equals($known, $sent)) {
        return true;
    }

    $is_ajax = $json_only
        || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (!empty($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

    if ($is_ajax) {
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(array('success' => false, 'error' => '页面已过期，请刷新后重试（CSRF 校验失败）'));
        exit;
    }

    http_response_code(403);
    exit('<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>403 · 请求已失效</title>'
        . '<link rel="stylesheet" href="css/error.css"></head>'
        . '<body><div class="error-page">'
        . '<h2>403 · 请求已失效</h2>'
        . '<p>表单可能已过期，请返回上一页刷新后重新提交。</p>'
        . '<p><a href="login.php">返回登录页</a></p>'
        . '</div></body></html>');
}
