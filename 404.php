<?php
/**
 * 统一 404 页面。
 *
 * 两种用法：
 *   A) Nginx 触发 — error_page 404 /404.php;
 *      直接访问 /404.php 时也是这个路径。
 *   B) PHP 内部触发 — require __DIR__ . '/404.php'; exit;
 *      例如 detail.php 里 post 不存在时。
 *
 * 本文件会直接 exit，不需要调用方再写。
 */

http_response_code(404);
header('X-Robots-Tag: noindex, nofollow, noarchive');

// ---- 识别调用方式 ----
$is_direct = (PHP_SAPI !== 'cli'
    && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__);

$raw_uri  = $_SERVER['REQUEST_URI'] ?? '';
$path     = parse_url($raw_uri, PHP_URL_PATH);
$referer  = $_SERVER['HTTP_REFERER'] ?? '';
$host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';

// canonical 设为 /404（不会影响权重、让搜索引擎下次不会收录不存在的地址）
$canonical = "$scheme://$host/404";

$favicon  = '/image/favicon.png';
$img_src  = '/image/404.png';
?>
<?php if ($is_direct): /* 直接访问时才输出完整 head */ ?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<link rel="canonical" href="<?php echo htmlspecialchars($canonical, ENT_QUOTES, 'UTF-8'); ?>">
<link rel="icon" href="<?php echo htmlspecialchars($favicon, ENT_QUOTES, 'UTF-8'); ?>" type="image/png">
<title>404 · 页面不存在</title>
<?php endif; /* $is_direct */ ?>
<style>
* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; }
.mt404 {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif;
    background: linear-gradient(135deg, #f5f7fa 0%, #e4e8ec 100%);
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
    color: #1d2327;
}
.mt404 .wrap { width: 100%; max-width: 560px; text-align: center; }
.mt404 .hero-img {
    max-width: 100%; height: auto; margin-bottom: 28px;
    border-radius: 16px;
    box-shadow: 0 4px 24px rgba(0,0,0,.08);
}
.mt404 .code {
    font-size: 72px; font-weight: 700; line-height: 1; margin: 0 0 8px;
    background: linear-gradient(135deg, #3858e9, #667eea);
    -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;
}
.mt404 .title { font-size: 20px; font-weight: 600; margin: 0 0 6px; color: #1d2327; }
.mt404 .sub   { font-size: 14px; color: #86909c; margin: 0 0 24px; }
.mt404 .uri-bar {
    max-width: 100%; padding: 10px 14px;
    background: #fff; border-radius: 10px; border: 1px solid #e4e8ec;
    font-size: 12.5px; font-family: "SF Mono", Consolas, monospace;
    color: #5c6370; word-break: break-all; text-align: left; margin: 0 auto 24px;
}
.mt404 .actions { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; }
.mt404 .btn {
    display: inline-block; padding: 12px 24px; border-radius: 8px;
    font-size: 14px; font-weight: 600; text-decoration: none; cursor: pointer;
}
.mt404 .btn-primary {
    background: linear-gradient(135deg, #3858e9, #5a73f0); color: #fff;
}
.mt404 .btn-primary:hover { box-shadow: 0 6px 20px rgba(56,88,233,.3); transform: translateY(-1px); }
.mt404 .btn-ghost { background: #fff; color: #3858e9; border: 1px solid #dbe5ff; }
.mt404 .btn-ghost:hover { background: #f0f6ff; }
@media (max-width: 480px) { .mt404 .code { font-size: 54px; } .mt404 .title { font-size: 17px; } }
</style>
<?php if ($is_direct): /* 继续完整 body 开头 */ ?>
</head>
<body>
<?php endif; ?>
<div class="mt404">
<div class="wrap">
    <?php if (file_exists(__DIR__ . $img_src)): ?>
    <img class="hero-img" src="<?php echo htmlspecialchars($img_src, ENT_QUOTES, 'UTF-8'); ?>" alt="404">
    <?php endif; ?>
    <div class="code">404</div>
    <h1 class="title">哎呀，页面走丢了</h1>
    <p class="sub">你访问的地址不存在、已删除或链接有误。</p>
    <?php if (!empty($path) && strpos($path, '404.php') === false): ?>
    <div class="uri-bar">你访问的是：<?php echo htmlspecialchars($path, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>
    <div class="actions">
        <a class="btn btn-primary" href="/">回到首页</a>
        <a class="btn btn-ghost" href="/list">浏览全部图集</a>
        <?php if (!empty($referer) && stripos($referer, $host) !== false): ?>
        <a class="btn btn-ghost" onclick="history.back();return false;" href="<?php echo htmlspecialchars($referer, ENT_QUOTES, 'UTF-8'); ?>">返回上一页</a>
        <?php endif; ?>
    </div>
</div>
</div>
<?php if ($is_direct): /* 完整闭合 */ ?>
</body>
</html>
<?php endif; ?>
<?php exit; ?>
