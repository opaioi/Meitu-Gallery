<?php
/**
 * /install/seed.php — 预设种子数据
 *
 * 只写两张表：users（admin 账号）+ options（12 项站点配置）
 * posts / images / ads 保持空表，让用户自己创建。
 *
 * 触发方式：
 *   - install/index.php?action=install → 先 schema.sql 建表，再 require 本文件
 *   - admin/db.php 重置按钮 → 清表后 require 本文件
 */

// 只能由安装向导或后台重置流程在已建立 $pdo 后包含；禁止 Web 直接访问。
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}
if (!isset($pdo)) {
    http_response_code(404);
    exit;
}

// 静默模式：只有 install/index.php 的 install action 才 echo 进度
$is_silent = ($_SERVER['SCRIPT_NAME'] ?? '') !== '/install/index.php';

$now = date('Y-m-d H:i:s');

// ========== meitu_users — 唯一 admin 账号 ==========
$pdo->exec("INSERT INTO meitu_users (username, password, nickname, email, created_at) VALUES
    ('admin', '" . password_hash('admin', PASSWORD_DEFAULT) . "', '管理员', 'admin@admin.com', '$now')");

// ========== meitu_options — 与 /admin/settings.php 字段完全对齐 ==========
$options = array(
    // 基础信息（SEO）
    array('seo_title',       '美图库',         'SEO 标题'),
    array('seo_description', '每天分享50张精选美图！', 'SEO 描述'),
    array('seo_keyword',     '美图,图库,壁纸',     'SEO 关键字'),
    // 社交链接
    array('opt_telegram',    'https://t.me/yoyonv', 'Telegram 链接'),
    array('opt_github',      'https://github.com/', 'GitHub 链接'),
    array('opt_email',       'hongyexs@gmail.com', 'Email 联系地址'),
    // 页脚
    array('footer_ending',   '不见不散～', '页脚结束语'),
    array('footer_copyright','COPYRIGHT © 2026. All Rights Reserved.', '页脚版权信息'),
    array('footer_note',     '本站所有图片均来源于网络，仅供欣赏，如有侵权请联系删除。', '页脚声明'),
    // 其他
    array('meitu_page_size', '10', '前台列表每页篇数'),
    array('site_statistical','',  '统计 JS URL 或代码；内联代码经 stats.js 外部输出'),
    // 后台安全
    array('admin_login_captcha', '1', '登录验证码开关：1 开启 / 0 关闭'),
    // 公开 API：默认允许外部直接调用，保持历史行为
    array('api_external_enabled', '0', '公开 API：1 允许外部调用 / 0 仅本站页面调用'),
    // 维护模式：默认关闭
    array('maintenance_mode', '0', '维护模式：1 开启（前台仅显示维护页）/ 0 关闭'),
    // 页面运行时间：默认关闭，按需开启
    array('exec_time_enabled', '0', '页面运行时间显示：1 开启 / 0 关闭'),
    // 图片水印（JSON，默认关闭）
    array('watermark_config', json_encode(array(
        'enabled' => 0, 'type' => 'text', 'text' => '', 'font' => 'arial.ttf',
        'size' => 20, 'color' => '#ffffff', 'opacity' => 80, 'position' => 9,
        'offset_x' => 10, 'offset_y' => 10, 'min_width' => 300, 'min_height' => 300,
        'jpeg_quality' => 90, 'image' => '', 'image_scale' => 20,
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '图片水印配置（JSON）'),
    // 运行时写入项（空值占位，login 时 UPDATE 填充）
    array('admin_last_login','',  '上次后台登录时间'),
);
$stmt = $pdo->prepare('INSERT INTO meitu_options (opt_key, opt_value, opt_desc) VALUES (?, ?, ?)');
foreach ($options as $o) {
    $stmt->execute($o);
}

// ========== 完成 ==========
if (!$is_silent) {
	
    echo "  │  安装完成   │\n";
}
