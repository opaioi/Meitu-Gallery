<?php
/**
 * 后台页面布局
 *
 * 用法（每个页面）：
 *   admin_header(array(
 *       'title' => '文章管理',      // 浏览器标题（可省略，默认取菜单名）
 *       'slug'  => 'posts',        // 菜单高亮
 *       'css'   => array('posts'), // 额外页面 CSS（不含扩展名）
 *   ));
 *   ... 页面主体 ...
 *   admin_footer(array('js' => array('posts')));
 *
 * 公共资源：layout.css（含 sidebar/topbar/modal）、section.css、core.js
 */

function admin_head($opts = array()) {
    $title = isset($opts['title']) ? $opts['title'] : '后台';
    $css   = isset($opts['css']) ? (array) $opts['css'] : array();
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title><?php echo e($title); ?> - 美图库后台</title>
    <link rel="icon" href="../image/favicon.png">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/section.css">
    <link rel="stylesheet" href="css/csf-switcher.css">
    <?php foreach ($css as $name): ?>
    <link rel="stylesheet" href="css/<?php echo e($name); ?>.css">
    <?php endforeach; ?>
</head>
    <?php
}

/**
 * 后台页头：DOCTYPE/head + body + layout + sidebar + topbar + main 开标签
 *
 * @param array $opts title / slug / css / body_class
 */
function admin_header($opts = array()) {
    $slug = isset($opts['slug']) ? $opts['slug'] : '';
    if (empty($opts['title'])) {
        $opts['title'] = $slug ? admin_page_title($slug) : '后台';
    }
    $body_class = isset($opts['body_class']) ? $opts['body_class'] : '';

    admin_head($opts);
    ?>
<body<?php echo $body_class !== '' ? ' class="' . e($body_class) . '"' : ''; ?>>
<div class="admin-layout">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <div class="admin-main">
        <?php include __DIR__ . '/topbar.php'; ?>
        <main class="admin-content">
    <?php
}

/**
 * 后台页脚：闭合标签 + 公共 JS + 页面 JS
 *
 * @param array $opts js（不含扩展名）
 */
function admin_footer($opts = array()) {
    $js  = isset($opts['js']) ? (array) $opts['js'] : array();
    ?>
        <?php if (function_exists('page_exec_html')): ?>
        <?php echo page_exec_html('admin-exec-time'); ?>
        <?php endif; ?>
        </main>
    </div>
</div>
<script src="js/core.js"></script>
    <?php foreach ($js as $name): ?>
<script src="js/<?php echo e($name); ?>.js"></script>
    <?php endforeach; ?>
</body>
</html>
    <?php
}
