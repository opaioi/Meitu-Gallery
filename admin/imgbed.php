<?php
/**
 * 图床管理 —— 后台配置 + 连通性测试 + 存量迁移
 *
 * 配置存 meitu_options.picbed_config（JSON），敏感凭据留 config.php。
 */
require_once __DIR__ . '/inc/admin-core.php';
admin_require_login();

$flash = '';
$testResult = null;
$migrateResult = null;

// ========== 保存运营级配置 ==========
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'save_picbed_config') {
    csrf_check();
    picbed_save_admin_config($_POST);
    mt_log_event('operation', 'picbed_config_saved');
    $flash = '<div class="flash flash-success">图床配置已保存</div>';
}

// ========== 连通性测试 ==========
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'test_picbed') {
    csrf_check();
    $testResult = picbed_test();
}

// ========== 存量迁移 ==========
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'migrate_picbed') {
    csrf_check();
    $limit = max(1, min(500, (int)($_POST['limit'] ?? 50)));
    $migrateResult = picbed_migrate($limit);
    if ($migrateResult['ok'] > 0) {
        mt_log_event('operation', 'picbed_migrate', array(
            'ok' => $migrateResult['ok'],
            'fail' => $migrateResult['fail'],
            'remaining' => $migrateResult['remaining'],
        ));
    }
}

// ========== 当前配置 ==========
$cfg = picbed_config();

// ========== 统计 ==========
$totalImages = (int)(db_fetch('SELECT COUNT(*) AS c FROM meitu_images')['c'] ?? 0);
$cdnImages   = (int)(db_fetch("SELECT COUNT(*) AS c FROM meitu_images WHERE img_url LIKE 'http%'")['c'] ?? 0);
$localImages = (int)(db_fetch("SELECT COUNT(*) AS c FROM meitu_images WHERE img_url LIKE 'uploads/%'")['c'] ?? 0);

// Basic Auth 状态（config.php 才有，后台不展示明文）
$hasBasic = !empty($cfg['http_basic_user']);

admin_header(array('title' => '图床对接', 'slug' => 'extend', 'css' => array('imgbed')));
include __DIR__ . '/views/imgbed.php';
admin_footer();
