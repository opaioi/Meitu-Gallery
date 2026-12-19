<?php
/**
 * 维护模式页面（503）
 * 由 func/functions.php 的 maintenance_guard() 在维护开启时 include
 * 纯展示页：不依赖数据库；CSS 使用绝对 URL，保证子目录/异常路径下也能加载。
 */
if (!defined('MAINTENANCE_PAGE')) {
    define('MAINTENANCE_PAGE', true);
}
$site_name = '美图库';
if (function_exists('get_seo_title')) {
    $site_name = get_seo_title() ?: $site_name;
}
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>维护中 - <?php echo htmlspecialchars($site_name, ENT_QUOTES, 'UTF-8'); ?></title>
<link rel="stylesheet" href="<?php echo htmlspecialchars(site_url('/css/maintenance.css'), ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
    <div class="maint-card">
        <div class="maint-icon"><span>···</span></div>
        <div class="maint-title">网站维护中</div>
        <hr class="maint-divider">
        <p class="maint-desc">
            「<?php echo htmlspecialchars($site_name, ENT_QUOTES, 'UTF-8'); ?>」正在进行系统维护与升级，<br>
            请稍候再访问，给您带来不便敬请谅解。
        </p>
        <p class="maint-foot">Service Unavailable · 503</p>
    </div>
</body>
</html>
