<?php
/**
 * 前台通用头部组件（所有页面统一）
 */
require_once __DIR__ . '/_guard.php';

if (!isset($site_title) || empty($site_title)) {
    $site_title = get_seo_title();
}

// social 链接（从 meitu_options 独立 key 读）
$opt_telegram = my_option('opt_telegram', '');
$opt_github   = my_option('opt_github', '');
$opt_email    = my_option('opt_email', '');
?>
<header class="site-header">
    <a href="<?php echo e(site_url('/')); ?>" class="logo"><?php echo e($site_title); ?></a>
    <div class="nav-center"><span><?php echo e(my_option('seo_description', '每天分享精选美图！')); ?></span></div>
    <div class="nav-right">
        <?php if (!empty($opt_telegram)): ?>
        <a href="<?php echo e($opt_telegram); ?>" class="social-link" title="Telegram" target="_blank" rel="noopener noreferrer"><i class="iconfont icon-telegram"></i> <span>Telegram</span></a>
        <?php endif; ?>
        <?php if (!empty($opt_github)): ?>
        <a href="<?php echo e($opt_github); ?>" class="social-link" title="Github" target="_blank" rel="noopener noreferrer"><i class="iconfont icon-github"></i> <span>GitHub</span></a>
        <?php endif; ?>
        <?php if (!empty($opt_email)): ?>
        <a href="mailto:<?php echo e($opt_email); ?>" class="social-link" title="Email"><i class="iconfont icon-mail"></i> <span>Email</span></a>
        <?php endif; ?>
        <a href="<?php echo e(list_url()); ?>" class="social-link" title="全部图集"><i class="iconfont icon-list"></i> <span>全部图集</span></a>
    </div>
</header>
