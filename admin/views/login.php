<?php
/**
 * 登录页 —— 视图（独立全屏页，不走 admin_header）
 * 变量由控制器 admin/login.php 准备：$error $captcha_on
 */
if (!defined('MEITU_ADMIN')) exit;
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title>登录 - 美图库后台</title>
    <link rel="icon" href="../image/favicon.png">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/section.css">
    <link rel="stylesheet" href="css/login.css">
</head>
<body class="admin-login-body">
<div class="admin-login-wrap">
    <div class="admin-login-box">
        <h2>美图库后台</h2>
        <?php if ($error): ?>
        <div class="login-error"><?php echo e($error); ?></div>
        <?php endif; ?>
        <form method="post">
            <?php echo csrf_field(); ?>
            <label>用户名</label>
            <input type="text" name="username" autofocus autocomplete="username" required>
            <label>密码</label>
            <input type="password" name="password" autocomplete="current-password" required>
            <?php if ($captcha_on): ?>
            <label>验证码</label>
            <div class="login-captcha-row">
                <input type="text" name="captcha" inputmode="numeric" pattern="[0-9]{4}"
                       maxlength="4" autocomplete="off" placeholder="4 位数字" required>
                <img src="captcha.php?t=<?php echo time(); ?>" alt="点击刷新验证码"
                     class="login-captcha-img" id="loginCaptcha" title="看不清？点击更换">
            </div>
            <?php endif; ?>
            <button type="submit">登录</button>
        </form>
    </div>
</div>
<?php if ($captcha_on): ?>
<script src="js/login.js"></script>
<?php endif; ?>
</body>
</html>
