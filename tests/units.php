<?php
/**
 * 不依赖 Web 服务器的纯逻辑回归（CLI only）。
 *
 * 覆盖：
 *   - 子目录 URL / 媒体地址 / canonical 幂等；
 *   - 原始请求路径识别与分页 prev/next；
 *   - 缓存代际拒绝旧请求回写；
 *   - 统计代码解析。
 *
 * 缓存测试只写 data/cache 下的独立测试键，不触碰数据库。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('404 Not Found');
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__);
define('MT_CACHE_TEST_PUBLIC', true);
$failures = 0;
$checks = 0;

function unit_check($condition, $label, $detail = '') {
    global $checks, $failures;
    $checks++;
    if ($condition) {
        echo "[PASS] {$label}\n";
    } else {
        $failures++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

// 模拟 /50tu 子目录下的详情入口。必须在加载 functions.php 前设置。
$_SERVER['HTTP_HOST'] = 'example.test';
$_SERVER['HTTPS'] = 'on';
$_SERVER['SCRIPT_FILENAME'] = $root . '/detail.php';
$_SERVER['SCRIPT_NAME'] = '/50tu/detail.php';
$_SERVER['REQUEST_URI'] = '/50tu/detail/2?utm_source=test';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once $root . '/func/db.php';
require_once $root . '/func/functions.php';
require_once $root . '/func/seo.php';
require_once $root . '/func/cache.php';

unit_check(site_base_path() === '/50tu', 'site_base_path 识别子目录', site_base_path());
unit_check(post_url(2) === '/50tu/detail/2', 'post_url 只含一次子目录', post_url(2));
unit_check(list_url(2) === '/50tu/list/page/2', 'list_url 子目录正确', list_url(2));
unit_check(media_url('uploads/a.jpg') === '/50tu/uploads/a.jpg', '相对图片路径补子目录');
unit_check(media_url('/50tu/uploads/a.jpg') === '/50tu/uploads/a.jpg', '已带前缀的图片路径不重复');
unit_check(media_url('/uploads/a.jpg') === '/50tu/uploads/a.jpg', '根相对图片路径补子目录');
unit_check(seo_absolute_url(post_url(2)) === 'https://example.test/50tu/detail/2', 'canonical 不出现双前缀', seo_absolute_url(post_url(2)));
unit_check(seo_absolute_url(media_url('uploads/a.jpg')) === 'https://example.test/50tu/uploads/a.jpg', '图片绝对 URL 不出现双前缀');
unit_check(current_route_path() === '/detail/2', 'current_route_path 去掉子目录和 query', current_route_path());

$links = list_pagination_links(1, 3);
unit_check($links['prev'] === '' && $links['next'] === '/50tu/list/page/2', '第 1 页只有 next');
$links = list_pagination_links(2, 3);
unit_check($links['prev'] === '/50tu/list' && $links['next'] === '/50tu/list/page/3', '中间页 prev/next 都有');
$links = list_pagination_links(3, 3);
unit_check($links['prev'] === '/50tu/list/page/2' && $links['next'] === '', '末页只有 prev');
$links = list_pagination_links(9, 3);
unit_check($links['prev'] === '' && $links['next'] === '', '不存在页不输出 prev/next');

$analytics = analytics_script_config('<script src="https://cdn.example.com/a.js"></script><script>window_x=1;</script>');
unit_check(count($analytics['external_urls']) === 1 && strpos($analytics['inline'], 'window_x=1') !== false, '统计 loader 与内联配置同时保留');
unit_check(analytics_script_config('')['type'] === 'none', '空统计配置为 none');

// 缓存代际：CLI 默认 BYPASS，因此在测试内模拟公开 GET 并启动无 Cookie 环境。
$_SERVER['SCRIPT_NAME'] = '/api/index.php';
unset($_COOKIE[session_name()]);
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$test_key = 'unit_generation_probe';
$file = cache_file($test_key);
@unlink($file);
$snapshot = cache_generation();
$old_generation = $snapshot;

// 先写入一个“旧请求”快照，再模拟后台写操作递增代际。
$wrote = cache_set($test_key, 'old-response', 60, $snapshot);
unit_check($wrote === true, '测试代际缓存可写入');
cache_clear_public();
unit_check(cache_generation() === $old_generation + 1, '清空缓存递增代际');
$late_write = cache_set($test_key, 'stale-response', 60, $old_generation);
unit_check($late_write === false && !is_file($file), '旧请求在失效后不能回写');
$new_write = cache_set($test_key, 'fresh-response', 60, cache_generation());
unit_check($new_write === true && cache_get($test_key) === 'fresh-response', '当前代际响应可写入并命中');

@unlink($file);
cache_clear_public();

// TTL=0 时应绕过；测试结束恢复配置，不影响后续断言。
$site_config['public_cache_ttl'] = 0;
unit_check(cache_ttl() === 0 && cache_set($test_key, 'disabled') === false, 'public_cache_ttl=0 关闭写入');
unset($site_config['public_cache_ttl']);

echo "\n{$checks} checks, {$failures} failed\n";
exit($failures ? 1 : 0);
