<?php
/**
 * 后台登录页
 */

require_once __DIR__ . '/inc/admin-core.php';
require_once __DIR__ . '/captcha.php';

// 已登录直接跳仪表盘
if (!empty($_SESSION['admin_user_id'])) {
    header("Location: dashboard.php");
    exit;
}

$captcha_on = captcha_enabled() && captcha_available();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 未登录状态下 admin-core 不会自动校验，这里单独校验
    csrf_check();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $captcha  = trim($_POST['captcha'] ?? '');

    // 失败限流：同一 IP + 账号 10 分钟最多 15 次，同一 IP 最多 30 次。
    // 先检查 IP 桶，再检查账号桶；成功后清除对应计数。
    $ip_limit = mt_rate_limit('login_ip', mt_client_ip(), 30, 900);
    $account_key = mt_client_ip() . '|' . strtolower($username);
    $account_limit = mt_rate_limit('login_account', $account_key, 15, 600);
    if (!$ip_limit['allowed'] || !$account_limit['allowed']) {
        $retry = max($ip_limit['retry_after'], $account_limit['retry_after']);
        $error = '尝试次数过多，请 ' . ceil($retry / 60) . ' 分钟后再试';
        mt_log_event('login', 'rate_limited', array('username' => $username));
    // 验证码先于账号密码校验，避免被用来枚举用户名/爆破密码
    } elseif ($captcha_on && !captcha_verify($captcha)) {
        $error = '验证码错误，请重新输入';
        mt_log_event('login', 'captcha_failed', array('username' => $username));
    } elseif ($username && $password) {
        $user = db_fetch("SELECT * FROM meitu_users WHERE username = ?", array($username));
        if ($user && password_verify($password, $user['password'])) {
            mt_rate_limit_reset('login_ip', mt_client_ip());
            mt_rate_limit_reset('login_account', $account_key);

            session_regenerate_id(true);
            $_SESSION['admin_user_id'] = $user['id'];
            $_SESSION['admin_username'] = $user['username'];
            $_SESSION['admin_pwd_tag'] = admin_password_tag($user['password']);
            $_SESSION['admin_login_at'] = time();
            $_SESSION['admin_login_ip'] = mt_client_ip();

            mt_log_event('login', 'success', array('username' => $username));

            // 记录上次登录时间 → 存入 option 表，dashboard 欢迎卡显示
            // 先查再 UPDATE / INSERT，兼容 opt_key 无唯一索引的旧库
            $now = local_now();
            $exists = db_fetch("SELECT id FROM meitu_options WHERE opt_key = ?", array('admin_last_login'));
            if ($exists) {
                db_exec("UPDATE meitu_options SET opt_value = ? WHERE id = ?", array($now, $exists['id']));
            } else {
                db_exec(
                    "INSERT INTO meitu_options (opt_key, opt_value, opt_desc) VALUES (?, ?, ?)",
                    array('admin_last_login', $now, '上次后台登录时间')
                );
            }

            // 只允许跳转到本站 admin 目录内的相对路径，防止开放重定向
            $redirect = $_GET['redirect'] ?? 'dashboard.php';
            if (!is_string($redirect) || $redirect === '' || strpos($redirect, '://') !== false
                || $redirect[0] === '/' || strpos($redirect, '..') !== false) {
                $redirect = 'dashboard.php';
            }
            header("Location: " . $redirect);
            exit;
        }
        $error = '用户名或密码错误';
        mt_log_event('login', 'failed', array('username' => $username));
    } else {
        $error = '请填写完整';
    }
}

// 视图所需变量：$error $captcha_on
include __DIR__ . '/views/login.php';
