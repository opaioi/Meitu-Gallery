<?php
/**
 * 后台公共引导文件
 * 所有 admin/*.php 页面第一行引入此文件
 */

// 防止直接访问
if (basename($_SERVER['PHP_SELF']) === basename(__FILE__)) { exit; }

// 引入前台公共函数（admin-core.php 在 admin/inc/ 下，需回 2 层）
require_once __DIR__ . '/../../func/db.php';
require_once __DIR__ . '/../../func/functions.php';
require_once __DIR__ . '/../../func/cache.php';

// 启动安全 session（HttpOnly / SameSite，HTTPS 下自动加 Secure）
mt_start_session();

// 公共组件：CSRF 防护 + 后台布局
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/../../func/backup.php';

/**
 * 会话密码指纹：修改密码后，其他旧会话会立即失效。
 * 首次升级到该机制时需要重新登录一次。
 */
function admin_password_tag($password_hash) {
    return substr(hash('sha256', (string)$password_hash), 0, 24);
}

function admin_session_is_valid() {
    if (empty($_SESSION['admin_user_id'])) return false;
    if (empty($_SESSION['admin_pwd_tag'])) return false;
    $user = db_fetch("SELECT id, password FROM meitu_users WHERE id = ?", array((int)$_SESSION['admin_user_id']));
    return $user && hash_equals(admin_password_tag($user['password']), $_SESSION['admin_pwd_tag']);
}

// 已携带登录态的请求先校验密码指纹（每请求一次轻量主键查询）
if (!empty($_SESSION['admin_user_id']) && !admin_session_is_valid()) {
    $_SESSION = array();
    @session_destroy();

    $is_login_page = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'login.php';
    if (!$is_login_page) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(array('success' => false, 'error' => '登录状态已失效，请重新登录'));
        } else {
            header('Location: login.php');
        }
        exit;
    }
}

// 已登录用户的所有 POST 统一做 CSRF 校验
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !empty($_SESSION['admin_user_id'])) {
    csrf_check();

    // 审计：记录“已通过 CSRF 的后台写请求”，不记录密码、Token、SQL 正文等敏感/冗长字段。
    $audit_action = substr((string)($_POST['action'] ?? 'post'), 0, 80);
    $audit_context = array('page' => basename($_SERVER['SCRIPT_NAME'] ?? ''), 'action' => $audit_action);
    foreach (array('id', 'post_id', 'table', 'ad_id', 'user_id', 'status') as $audit_key) {
        if (isset($_POST[$audit_key]) && is_scalar($_POST[$audit_key])) {
            $audit_context[$audit_key] = substr((string)$_POST[$audit_key], 0, 100);
        }
    }
    mt_log_event('operation', 'admin_post', $audit_context);
}

// 每周首次进入后台时尝试创建一份自动备份；函数内部按 ISO 周去重，
// 异常只写日志，不影响任何后台页面。冒烟测试显式跳过。
if (!empty($_SESSION['admin_user_id']) && !defined('SMOKE_TEST') && function_exists('maybe_weekly_backup')) {
    maybe_weekly_backup();
}

/**
 * 检查是否已登录，未登录跳转 login
 */
function admin_require_login() {
    if (empty($_SESSION['admin_user_id'])) {
        $redirect = urlencode($_SERVER['REQUEST_URI']);
        header("Location: login.php?redirect={$redirect}");
        exit;
    }
}

/**
 * 获取当前登录管理员信息
 */
function admin_current_user() {
    if (empty($_SESSION['admin_user_id'])) return null;
    static $user = null;
    if ($user !== null) return $user;
    $user = db_fetch("SELECT id, username, nickname, email FROM meitu_users WHERE id = ?", array($_SESSION['admin_user_id']));
    return $user;
}

/**
 * 后台菜单配置
 * icon 字段存 iconfont 类名（不带 iconfont 根类，sidebar 会自动加）
 */
function admin_menu() {
    return array(
        array('slug' => 'dashboard', 'title' => '仪表盘',   'icon' => 'icon-dashboard',   'file' => 'dashboard.php'),
        array('slug' => 'posts',     'title' => '所有文章', 'icon' => 'icon-article',     'file' => 'posts.php'),
        array('slug' => 'post-new',  'title' => '写文章',   'icon' => 'icon-edit',       'file' => 'post-edit.php'),
        array('slug' => 'media',     'title' => '媒体库',   'icon' => 'icon-image-phone', 'file' => 'media.php'),
        array('slug' => 'ads',       'title' => '广告管理', 'icon' => 'icon-guangbo',     'file' => 'ad.php'),
        array('slug' => 'settings',  'title' => '基本设置', 'icon' => 'icon-setting',     'file' => 'settings.php'),
        array('slug' => 'extend',    'title' => '功能扩展', 'icon' => 'icon-extend',      'file' => 'extend.php'),
        array('slug' => 'optimize',  'title' => '清理优化', 'icon' => 'icon-broom',       'file' => 'optimize.php'),
        array('slug' => 'db',        'title' => '数据库',   'icon' => 'icon-database',    'file' => 'db.php'),
    );
}

/**
 * 后台页面标题
 */
function admin_page_title($current) {
    foreach (admin_menu() as $m) {
        if ($m['slug'] === $current) return $m['title'];
    }
    return '后台';
}
