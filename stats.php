<?php
/**
 * 统计脚本出口（/stats.js 由伪静态规则转发到这里）。
 *
 * 后台允许粘贴历史统计代码，但前台模板不直接输出内联 <script>。
 * 本文件只输出管理员配置的 JS，并禁止 MIME 嗅探与公开缓存：
 * 统计配置修改后无需等待旧 CDN 缓存失效。
 */

require_once __DIR__ . '/func/db.php';
require_once __DIR__ . '/func/functions.php';

$analytics = analytics_script_config();
if ($analytics['inline'] === '') {
    http_response_code(404);
    exit;
}

header('Content-Type: application/javascript; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');

// 只输出内联代码；外部 src 已由页脚单独生成 <script src>，避免重复加载。
echo "/* Administrator-configured analytics. Do not edit generated output. */\n";
echo $analytics['inline'];
