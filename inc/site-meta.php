<?php
/**
 * 前台通用 <head> 组件（所有页面统一引入）
 * 放在 <head> 标签最前面
 *
 * 可选变量（引入前设置）：
 *   $meta_title   - 自定义标题（不传则读站点标题 + 描述）
 *   $meta_desc    - 自定义 description（不传则读站点描述）
 *   $meta_keys    - 自定义 keywords（不传则读站点关键词）
 */
require_once __DIR__ . '/_guard.php';

if (!isset($meta_title) || $meta_title === '') {
    $meta_title = get_seo_title();
}
if (!isset($meta_desc) || $meta_desc === '') {
    $meta_desc = get_seo_description();
}
if (!isset($meta_keys) || $meta_keys === '') {
    $meta_keys = get_seo_keywords();
}
?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php if (isset($seo_args) && is_array($seo_args)): ?>
<?php
if (!function_exists('seo_render_head')) {
    require_once __DIR__ . '/../func/seo.php';
}
$seo_head_args = array_merge(array(
    'title'       => $meta_title,
    'description' => $meta_desc,
    'keywords'    => $meta_keys,
), $seo_args);
seo_render_head($seo_head_args);
?>
<?php else: ?>
    <title><?php echo e($meta_title); ?></title>
    <?php if (!empty($meta_keys)): ?>
    <meta name="keywords" content="<?php echo e($meta_keys); ?>">
    <?php endif; ?>
    <?php if (!empty($meta_desc)): ?>
    <meta name="description" content="<?php echo e($meta_desc); ?>">
    <?php endif; ?>
<?php endif; ?>
    <link rel="icon" href="<?php echo e(site_url('/image/favicon.png')); ?>" type="image/png">
    <link rel="stylesheet" href="<?php echo e(asset_url('iconfont/iconfont.css')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset_url('css/style.css')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset_url('css/states.css')); ?>">
