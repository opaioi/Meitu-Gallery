<?php
/**
 * 用户管理 —— 控制器
 * 职责：登录校验、POST 处理（资料 / 密码）、准备视图数据。
 * 视图：admin/views/users.php
 */
require_once __DIR__ . '/inc/admin-core.php';
admin_require_login();

$flash = '';
$current_user = admin_current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        db_exec("UPDATE meitu_users SET nickname = ?, email = ? WHERE id = ?", array(
            trim($_POST['nickname'] ?? ''),
            trim($_POST['email'] ?? ''),
            $current_user['id'],
        ));
        $flash = '<div class="flash flash-success">资料已更新</div>';
        $current_user = db_fetch("SELECT * FROM meitu_users WHERE id = ?", array($current_user['id']));
    } elseif ($action === 'change_password') {
        $new = trim($_POST['new_password'] ?? '');
        if (strlen($new) < 6) {
            $flash = '<div class="flash flash-error">密码至少 6 位</div>';
        } else {
            $new_hash = password_hash($new, PASSWORD_DEFAULT);
            db_exec("UPDATE meitu_users SET password = ? WHERE id = ?",
                array($new_hash, $current_user['id']));
            // 更新当前会话指纹；其他已登录会话因指纹不一致而失效。
            $_SESSION['admin_pwd_tag'] = admin_password_tag($new_hash);
            mt_log_event('operation', 'password_changed', array('user_id' => $current_user['id']));
            $flash = '<div class="flash flash-success">密码已修改</div>';
        }
    }
}

admin_header(array('title' => '用户管理', 'slug' => 'extend'));
include __DIR__ . '/views/users.php';
admin_footer(array('js' => array('user')));
