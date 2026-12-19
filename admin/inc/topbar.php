<?php
/**
 * 顶部栏 topbar.php
 * 组件级样式：admin/css/topbar.css
 */
if (basename($_SERVER['PHP_SELF']) === basename(__FILE__)) { exit; }

$user = admin_current_user();
$page_title = admin_page_title(isset($page_slug) ? $page_slug : 'dashboard');
$nickname = $user ? ($user['nickname'] ?: $user['username']) : '';
?>
<header class="admin-topbar">
    <!-- 左：汉堡按钮（仅移动端显示） + 页面标题 -->
    <div class="topbar-left">
        <button class="menu-toggle" id="menuToggle" type="button" aria-label="切换菜单">
            <i class="iconfont icon-caidan"></i>
        </button>
        <h1 class="page-title">
            <span><?php echo e($page_title); ?></span>
			<i class="iconfont icon-Welcome"></i>
        </h1>
    </div>

    <!-- 右：用户区 -->
    <div class="topbar-right">
        <div class="admin-user">
            <span class="user-label">
                <i class="iconfont icon-user"></i>
                <span><?php echo e($nickname); ?></span>
            </span>

            <a href="logout.php" class="logout-btn">
                <i class="iconfont icon-logout"></i>
                <span>退出登录</span>
            </a>
        </div>
    </div>
</header>

<!-- 移动端 sidebar 打开时的半透明遮罩 —— 点击遮罩收回 sidebar -->
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
