<?php
/**
 * 设置页面 - 网站基础配置（WP 风格）—— 控制器
 * 职责：登录校验、选项读写、POST 保存与 PRG 跳转。
 * 视图：admin/views/settings.php
 */
require_once __DIR__ . '/inc/admin-core.php';
admin_require_login();

$flash = '';

// 设置字段分组（label + hint 分开 — hint 显示在输入框下方）
$setting_groups = array(
    array(
        'title' => '基础信息',
        'desc'  => '站点 SEO 相关标签配置',
        'fields' => array(
            'seo_title'       => array('label' => 'SEO 标题',          'hint' => 'Logo 文字 /title 标签会用到此值'),
            'seo_description' => array('label' => 'SEO 描述',          'hint' => 'meta description / 中间栏摘要文字'),
            'seo_keyword'     => array('label' => 'SEO 关键字',        'hint' => 'meta keywords，多个用英文逗号分隔'),
        ),
    ),
    array(
        'title' => '社交链接',
        'desc'  => '页脚或侧边栏展示的社交账号链接',
        'fields' => array(
            'opt_telegram' => array('label' => 'Telegram 链接',   'hint' => '完整 URL，如 https://t.me/xxx'),
            'opt_github'   => array('label' => 'GitHub 链接',     'hint' => '完整 URL'),
            'opt_email'    => array('label' => 'Email 地址',      'hint' => '联系邮箱'),
        ),
        'social' => true,
    ),
    array(
        'title' => '页脚',
        'desc'  => '前台页脚显示的结束语、版权和声明',
        'fields' => array(
            'footer_ending'    => array('label' => '结束语',       'hint' => ''),
            'footer_copyright' => array('label' => '版权信息',     'hint' => ''),
            'footer_note'      => array('label' => '声明',         'hint' => ''),
        ),
    ),
    array(
        'title' => '其他',
        'desc'  => '列表分页和统计代码等杂项配置',
        'fields' => array(
            'meitu_page_size'  => array('label' => '列表每页篇数',   'hint' => '前台图集列表，6-50，默认 12'),
            'site_statistical' => array('label' => '统计代码',      'hint' => '可填 JS URL、外部 script 标签或原有内联统计代码；内联代码将由 stats.js 外部输出，页面不内嵌 script'),
        ),
    ),
    array(
        'title' => '后台安全',
        'desc'  => '后台登录相关的安全选项',
        'fields' => array(
            'admin_login_captcha' => array(
                'label' => '登录验证码',
                'hint'  => '开启后，后台登录需输入 4 位数字验证码',
                'type'  => 'checkbox',
            ),
        ),
    ),
);

// 加载当前值
$settings = array();
try {
    $rows = db_query("SELECT opt_key, opt_value FROM meitu_options");
    foreach ($rows as $r) {
        $settings[$r['opt_key']] = $r['opt_value'];
    }
} catch (Exception $e) {}

// 处理提交 + PRG 防重提交
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $all_keys = array();
    foreach ($setting_groups as $g) {
        foreach (array_keys($g['fields']) as $k) $all_keys[] = $k;
    }

    foreach ($all_keys as $key) {
        // 开关始终提交 1/0；显式保存 '0'，避免 my_option() 将空值视为未设置
        $field_cfg = null;
        foreach ($setting_groups as $g) {
            if (isset($g['fields'][$key])) { $field_cfg = $g['fields'][$key]; break; }
        }
        $is_checkbox = is_array($field_cfg) && ($field_cfg['type'] ?? '') === 'checkbox';

        if ($is_checkbox) {
            // csf_switch 始终提交 1/0；兼容原生 checkbox（勾选才提交）
            $val = (($_POST[$key] ?? '0') === '1') ? '1' : '0';
        } else {
            $val = $_POST[$key] ?? '';
        }

        if ($key === 'meitu_page_size') {
            $val = intval($val);
            if ($val < 6 || $val > 50) $val = 12;
        }
        // 兼容旧库：opt_key 可能没有 UNIQUE 索引，不能用 ON CONFLICT
        // 先查是否存在，再 UPDATE / INSERT（不依赖 rowCount，值未变时也正确）
        $exists = db_fetch("SELECT id FROM meitu_options WHERE opt_key = ?", array($key));
        if ($exists) {
            db_exec("UPDATE meitu_options SET opt_value = ? WHERE id = ?", array($val, $exists['id']));
        } else {
            db_exec(
                "INSERT INTO meitu_options (opt_key, opt_value, opt_desc) VALUES (?, ?, ?)",
                array($key, $val, '')
            );
        }
    }

    header('Location: settings.php?saved=1');
    exit;
}

if (isset($_GET['saved'])) {
    $flash = '<div class="flash flash-success">设置已保存，<a href="../index.php" target="_blank">查看前台</a></div>';
}

$page_slug = 'settings';
admin_header(array('title' => '基本设置', 'slug' => 'settings', 'css' => array('settings')));

// 视图所需变量：$flash $setting_groups $settings
include __DIR__ . '/views/settings.php';

admin_footer();
