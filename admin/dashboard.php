<?php
/**
 * 仪表盘 - 简洁欢迎页
 *
 * 结构：欢迎卡 → 三栏功能入口 → 服务器信息
 * 零 DB 查询
 */
require_once __DIR__ . '/inc/admin-core.php';
admin_require_login();

$page_slug = 'dashboard';
$user = admin_current_user();

// ==== 时间问候 ====
$hour = intval(date('G'));
$greeting = '你好';
if ($hour >= 6 && $hour < 11)       $greeting = '早上好';
elseif ($hour >= 11 && $hour < 13)  $greeting = '中午好';
elseif ($hour >= 13 && $hour < 18)  $greeting = '下午好';
elseif ($hour >= 18 && $hour < 23)  $greeting = '晚上好';
else                                 $greeting = '夜深了';
$nickname = $user ? ($user['nickname'] ?: $user['username']) : '';

// ==== 服务器信息（零 DB 查询）====
$os_name     = PHP_OS;
$server_soft = $_SERVER['SERVER_SOFTWARE'] ?? '';
$php_ver     = PHP_VERSION;
$db_driver   = 'SQLite 3';
$post_max    = ini_get('post_max_size');
$upload_max  = ini_get('upload_max_filesize');
$allow_url_fopen = ini_get('allow_url_fopen') ? '是' : '否';
$safe_mode   = ini_get('safe_mode') ? '是' : '否';
$max_exec    = ini_get('max_execution_time') . ' 秒';
$memory_limit= ini_get('memory_limit');
$client_ip   = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

// ==== 上次登录时间（1 次 DB 查询）====
$last_login  = my_option('admin_last_login', '');

// ==== 环境告警 ====
$missing_fileinfo = !extension_loaded('fileinfo');

admin_header(array('title' => '仪表盘', 'slug' => 'dashboard', 'css' => array('dashboard')));

// 视图所需变量：$greeting $nickname $last_login 及服务器信息变量
include __DIR__ . '/views/dashboard.php';

admin_footer();
