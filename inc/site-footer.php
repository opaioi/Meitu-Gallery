<?php
/**
 * 前台通用底部组件
 * 自动包含 footer 上方的渐变分割线
 */
require_once __DIR__ . '/_guard.php';

if (!isset($footer_ending))    $footer_ending    = my_option('footer_ending', '不见不散');
if (!isset($footer_copyright)) $footer_copyright = my_option('footer_copyright', '© 2026 All Rights Reserved.');
if (!isset($footer_note))      $footer_note      = my_option('footer_note', '本站所有图片均来源于网络，仅供欣赏，如有侵权请联系删除');
if (!isset($site_statistical)) $site_statistical = my_option('site_statistical', '');
$analytics = analytics_script_config($site_statistical);
?>
<!-- 渐变分割线（footer 上方） -->
<div class="fullwidth-gradient-line"></div>

<footer class="site-footer">
    <div class="container">
        <div class="footer-ending"><?php echo e($footer_ending); ?></div>
        <div class="footer-copyright"><?php echo e($footer_copyright); ?></div>
        <?php if (!empty($footer_note)): ?>
        <div class="footer-note"><?php echo e($footer_note); ?></div>
        <?php endif; ?>
        <?php echo page_exec_html(); ?>
    </div>
</footer>
<?php foreach ($analytics['external_urls'] as $analytics_url): ?>
<script src="<?php echo e($analytics_url); ?>" defer></script>
<?php endforeach; ?>
<?php if ($analytics['inline'] !== ''): ?>
<script src="<?php echo e(site_url('/stats.js')); ?>" defer></script>
<?php endif; ?>
