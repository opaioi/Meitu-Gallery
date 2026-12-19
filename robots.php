<?php
/**
 * 动态 robots.txt。
 *
 * 为什么不用静态 robots.txt：
 * 站点可能绑定多个域名，或从 HTTP 切换到 HTTPS；动态输出能让 Sitemap
 * 地址始终使用当前访问的协议和主机，避免写死域名。
 */

require __DIR__ . '/func/functions.php';
require_once __DIR__ . '/func/seo.php';

header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: public, max-age=3600');

$sitemap = seo_absolute_url('/sitemap.xml');
$base_path = site_base_path();

echo "User-agent: *\n";
echo "Allow: {$base_path}/\n";
echo "Allow: {$base_path}/list\n";
echo "Allow: {$base_path}/detail/\n\n";

foreach (array('/admin/', '/api/', '/func/', '/inc/', '/install/', '/data/', '/tests/', '/uploads/tmp/') as $path) {
    echo 'Disallow: ' . $base_path . $path . "\n";
}
echo "\n";

echo "Sitemap: {$sitemap}\n";
