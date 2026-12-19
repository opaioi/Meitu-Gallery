<?php
/**
 * 侧边栏菜单（纯 PHP include）
 */
if (basename($_SERVER['PHP_SELF']) === basename(__FILE__)) { exit; }

$user = admin_current_user();
$current_page = basename($_SERVER['PHP_SELF']);
$menu = admin_menu();
?>
<aside class="admin-sidebar">
    <div class="admin-logo">
        <a href="dashboard.php">
            <img src="../image/favicon.png" alt="logo">
            <span>美图库后台</span>
        </a>
    </div>

    <nav class="admin-menu">
        <?php foreach ($menu as $item): ?>
        <a href="<?php echo e($item['file']); ?>"
           class="menu-item <?php echo $current_page === $item['file'] ? 'active' : ''; ?>">
            <span class="menu-icon"><i class="iconfont <?php echo e($item['icon']); ?>"></i></span>
            <span class="menu-title"><?php echo e($item['title']); ?></span>
        </a>
        <?php endforeach; ?>
    </nav>

    <div class="admin-sidebar-footer">
        <a href="../" target="_blank" class="front-link">
            <i class="iconfont icon-link"></i> 访问前台
        </a>
    </div>
</aside>
<?php include __DIR__ . '/modal.php'; ?>
