<?php
/**
 * 功能扩展 —— 扩展功能入口
 *
 * 统一卡片网格，每个扩展模块一张卡片：
 *   - 跳转型（如"完整设置"按钮 → 对应设置页）
 *   - 开关型（csf_switch + 状态文字 + 保存按钮，直接生效）
 * 新增扩展只需追加一张 ext-card。
 */
require_once __DIR__ . '/inc/admin-core.php';
admin_require_login();

$page_slug = 'extend';
$flash = '';

// ========== POST 处理 ==========

// 维护模式开关
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_maintenance') {
    $maint = (($_POST['maintenance_mode'] ?? '0') === '1') ? '1' : '0';
    $exists = db_fetch("SELECT id FROM meitu_options WHERE opt_key = ?", array('maintenance_mode'));
    if ($exists) {
        db_exec("UPDATE meitu_options SET opt_value = ? WHERE id = ?", array($maint, $exists['id']));
    } else {
        db_exec("INSERT INTO meitu_options (opt_key, opt_value, opt_desc) VALUES (?, ?, ?)",
            array('maintenance_mode', $maint, '维护模式：1 开启 / 0 关闭'));
    }
    header('Location: extend.php?saved=maintenance');
    exit;
}

// 公开 API 开关
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_api') {
    $api_ext = (($_POST['api_external_enabled'] ?? '0') === '1') ? '1' : '0';
    $exists = db_fetch("SELECT id FROM meitu_options WHERE opt_key = ?", array('api_external_enabled'));
    if ($exists) {
        db_exec("UPDATE meitu_options SET opt_value = ? WHERE id = ?", array($api_ext, $exists['id']));
    } else {
        db_exec("INSERT INTO meitu_options (opt_key, opt_value, opt_desc) VALUES (?, ?, ?)",
            array('api_external_enabled', $api_ext, '公开 API：1 允许外部调用 / 0 仅本站页面调用'));
    }
    header('Location: extend.php?saved=api');
    exit;
}

// 页面运行时间开关
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_exec_time') {
    $val = (($_POST['exec_time_enabled'] ?? '0') === '1') ? '1' : '0';
    $exists = db_fetch("SELECT id FROM meitu_options WHERE opt_key = ?", array('exec_time_enabled'));
    if ($exists) {
        db_exec("UPDATE meitu_options SET opt_value = ? WHERE id = ?", array($val, $exists['id']));
    } else {
        db_exec("INSERT INTO meitu_options (opt_key, opt_value, opt_desc) VALUES (?, ?, ?)",
            array('exec_time_enabled', $val, '页面运行时间显示：1 开启 / 0 关闭'));
    }
    header('Location: extend.php?saved=exec_time');
    exit;
}

// ========== Flash 回显 ==========
$saved = $_GET['saved'] ?? '';
if ($saved === 'maintenance')   $flash = '维护模式设置已保存';
if ($saved === 'api')           $flash = 'API 访问设置已保存';
if ($saved === 'exec_time')     $flash = '页面运行时间设置已保存';

// ========== 读取各开关当前状态 ==========
$api_external    = my_option('api_external_enabled', '1') !== '0';
$maintenance_on  = my_option('maintenance_mode', '0') === '1';
$exec_time_on    = my_option('exec_time_enabled', '0') === '1';

// 站点健康为独立只读页面，这里仅准备入口卡片文案。
$health_card_description = '检查运行环境、目录权限、数据库完整性。';

admin_header(array('title' => '功能扩展', 'slug' => 'extend'));

// 视图所需变量：$flash $api_external $maintenance_on $exec_time_on $health_card_description
include __DIR__ . '/views/extend.php';

admin_footer();
