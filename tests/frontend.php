<?php
/**
 * 前台 HTTP 只读回归测试。
 *
 * 用法（PowerShell，替换 <你的域名>）：
 *   php tests/frontend.php
 *   php tests/frontend.php --base=http://<你的域名>
 *
 * 说明：
 *   - 全部请求都是匿名 GET / HEAD，不提交表单、不写数据库；
 *   - 缓存检查只会删除可重建的 api_index_v1.cache，不会修改业务数据；
 *   - 与 tests/smoke.php 互补：smoke 验证后台页面渲染，本脚本验证真实
 *     Web 服务器下的状态码、跳转、TDK、canonical、JSON-LD、sitemap/robots；
 *   - 需要站点已在本机 Web 服务器运行。
 */

if (PHP_SAPI === 'cli') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    http_response_code(404);
    exit('404 Not Found');
}

$root = dirname(__DIR__);
$base = 'http://127.0.0.1';

foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--base=') === 0) {
        $base = rtrim(substr($arg, strlen('--base=')), '/');
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Usage: php tests/frontend.php [--base=http://127.0.0.1]\n";
        exit(0);
    }
}

$failures = 0;
$checks = 0;

/** 输出一条检查结果 */
function check($condition, $label, $detail = '') {
    global $failures, $checks;
    $checks++;
    if ($condition) {
        echo "[PASS] {$label}\n";
        return true;
    }
    $failures++;
    echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    return false;
}

/**
 * 发起 HTTP 请求；默认不自动跟随跳转，便于验证 301。
 * 返回 status / headers / body / error。
 */
function http_request($url, $follow = false, $extra_headers = array(), $method = 'GET') {
    $result = array('status' => 0, 'headers' => array(), 'body' => '', 'error' => '');
    if (!function_exists('curl_init')) {
        $result['error'] = 'curl 扩展不可用';
        return $result;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => $follow,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_USERAGENT => 'MeituFrontendTest/1.0',
        CURLOPT_HTTPHEADER => array_merge(array(
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'X-MT-API: 1',
        ), $extra_headers),
    ));
    $response = curl_exec($ch);
    if ($response === false) {
        $result['error'] = curl_error($ch);
        curl_close($ch);
        return $result;
    }

    $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $result['status'] = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $raw_headers = substr($response, 0, $header_size);
    $result['body'] = (string) substr($response, $header_size);
    curl_close($ch);

    foreach (preg_split('/\r?\n/', $raw_headers) as $line) {
        if (strpos($line, ':') === false) {
            continue;
        }
        list($name, $value) = explode(':', $line, 2);
        $result['headers'][strtolower(trim($name))] = trim($value);
    }
    return $result;
}

/** 从 HTML head 中提取 meta / link / JSON-LD */
function parse_head($html) {
    $head = array('title' => '', 'metas' => array(), 'links' => array(), 'jsonld' => array(), 'h1_count' => 0);
    if (preg_match('/<head\b[^>]*>(.*?)<\/head>/is', $html, $m)) {
        $head_html = $m[1];
    } else {
        $head_html = $html;
    }
    if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $head_html, $m)) {
        $head['title'] = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
    }
    if (preg_match_all('/<meta\b[^>]*>/i', $head_html, $tags)) {
        foreach ($tags[0] as $tag) {
            $attrs = array();
            if (preg_match_all('/([a-zA-Z_:.-]+)\s*=\s*"([^"]*)"/', $tag, $pairs, PREG_SET_ORDER)) {
                foreach ($pairs as $pair) {
                    $attrs[strtolower($pair[1])] = html_entity_decode($pair[2], ENT_QUOTES, 'UTF-8');
                }
            }
            $key = isset($attrs['property']) ? strtolower($attrs['property']) : (isset($attrs['name']) ? strtolower($attrs['name']) : '');
            if ($key !== '') {
                $head['metas'][$key] = $attrs;
            }
        }
    }
    if (preg_match_all('/<link\b[^>]*>/i', $head_html, $tags)) {
        foreach ($tags[0] as $tag) {
            $attrs = array();
            if (preg_match_all('/([a-zA-Z_:.-]+)\s*=\s*"([^"]*)"/', $tag, $pairs, PREG_SET_ORDER)) {
                foreach ($pairs as $pair) {
                    $attrs[strtolower($pair[1])] = html_entity_decode($pair[2], ENT_QUOTES, 'UTF-8');
                }
            }
            $head['links'][] = $attrs;
        }
    }
    if (preg_match_all('/<script\b[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $head_html, $blocks)) {
        foreach ($blocks[1] as $json) {
            $decoded = json_decode(trim($json), true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $head['jsonld'][] = $decoded;
            }
        }
    }
    $head['h1_count'] = preg_match_all('/<h1\b/i', $html);
    return $head;
}

function find_link($head, $rel) {
    foreach ($head['links'] as $link) {
        if (isset($link['rel']) && strtolower($link['rel']) === $rel) {
            return $link;
        }
    }
    return null;
}

/** 判断 URL 是否为绝对 HTTP(S) 地址。 */
function is_absolute_http_url($url) {
    return preg_match('#^https?://[^/]+#i', (string) $url) === 1;
}

/** 取 Location 的路径部分，兼容绝对 URL 和 /detail/2 两种写法。 */
function location_path($location) {
    $path = parse_url((string) $location, PHP_URL_PATH);
    return $path === false || $path === null ? '' : rtrim($path, '/');
}

// 从数据库取一篇已发布文章，仅用于构造真实 URL；只读。
$config_file = $root . '/config.php';
$post_id = 0;
$image_count = 0;
$has_second_page = false;
if (is_file($config_file)) {
    require $config_file;
    if (isset($db_config['file']) && is_file($db_config['file'])) {
        try {
            $pdo = new PDO('sqlite:' . $db_config['file'], null, null, array(
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
            ));
            $post_id = (int) $pdo->query("SELECT id FROM meitu_posts WHERE post_status = 1 ORDER BY post_date DESC, id DESC LIMIT 1")->fetchColumn();
            if ($post_id > 0) {
                $image_count = (int) $pdo->query("SELECT COUNT(*) FROM meitu_images WHERE post_id = {$post_id}")->fetchColumn();
            }
            $per_page = 12;
            $option = $pdo->query("SELECT opt_value FROM meitu_options WHERE opt_key = 'meitu_page_size'")->fetchColumn();
            $decoded = json_decode((string) $option, true);
            $configured = (int) (is_array($decoded) && isset($decoded['value']) ? $decoded['value'] : $option);
            if ($configured >= 6 && $configured <= 50) {
                $per_page = $configured;
            }
            $total = (int) $pdo->query("SELECT COUNT(*) FROM meitu_posts WHERE post_status = 1")->fetchColumn();
            $has_second_page = $total > $per_page;
        } catch (Throwable $e) {
            echo "[WARN] 无法只读读取数据库：" . $e->getMessage() . "\n";
        }
    }
}

$base_path = parse_url($base, PHP_URL_PATH);
$base_path = $base_path === false || $base_path === null ? '' : rtrim($base_path, '/');

echo "Base: {$base}\n\n";

// ---------- 首页 ----------
$home = http_request($base . '/');
check($home['status'] === 200, '首页返回 200', 'status=' . $home['status'] . ' ' . $home['error']);
$home_head = parse_head($home['body']);
check($home_head['title'] !== '', '首页有 title');
check(!empty($home_head['metas']['description']['content']), '首页有 description');
$home_description = $home_head['metas']['description']['content'];
$canonical = find_link($home_head, 'canonical');
check($canonical && !empty($canonical['href']), '首页有 canonical');
check(!empty($home_head['metas']['og:title']['content']), '首页有 og:title');
check(!empty($home_head['metas']['twitter:card']['content']), '首页有 twitter:card');
check($home_head['h1_count'] === 1, '首页恰好一个 h1', 'count=' . $home_head['h1_count']);
check(strpos($home['body'], 'rel="canonical"') !== false, '首页输出 canonical 链接');

if ($post_id > 0) {
    $home_link = $base_path . '/detail/' . $post_id;
    check(strpos($home['body'], 'href="' . $home_link . '"') !== false, '首页 HTML 含真实详情链接', $home_link);
    $home_cards = preg_match_all('/class="waterfall-item"/', $home['body']);
    // 首页 SSR 数量由 index.php 顶部 $home_limit 控制，当前 50。
    $expected_cards = min(50, $image_count);
    check($home_cards >= 1 && $home_cards === $expected_cards, '首页 SSR 卡片数量正确', "actual={$home_cards}, expected={$expected_cards}");
} else {
    echo "[SKIP] 首页 SSR 卡片检查：数据库没有已发布文章\n";
}

// 伪静态层级变深后，本地 CSS/JS/图片仍必须从站点根解析。
$relative_asset_count = preg_match_all('/(?:src|href)="(?!https?:|\/\/|\/|#|mailto:|data:)([^"]+)"/i', $home['body'], $asset_matches);
check($relative_asset_count === 0, '首页没有相对当前目录的资源/链接', implode(',', array_slice($asset_matches[1], 0, 5)));

// ---------- 列表新路由与旧 URL ----------
$list = http_request($base . '/list');
check($list['status'] === 200, '/list 返回 200', 'status=' . $list['status'] . ' ' . $list['error']);
$list_head = parse_head($list['body']);
check($list_head['title'] !== '', '列表页有 title');
check(!empty($list_head['metas']['description']['content']), '列表页有 description');
check($list_head['metas']['description']['content'] !== $home_description, '首页与列表 description 不重复');
$list_canonical = find_link($list_head, 'canonical');
check($list_canonical && location_path($list_canonical['href']) === $base_path . '/list', '列表 canonical 指向 /list');
check($list_head['h1_count'] === 1, '列表页恰好一个 h1', 'count=' . $list_head['h1_count']);
$relative_asset_count = preg_match_all('/(?:src|href)="(?!https?:|\/\/|\/|#|mailto:|data:)([^"]+)"/i', $list['body'], $asset_matches);
check($relative_asset_count === 0, '/list 没有相对当前目录的资源/链接', implode(',', array_slice($asset_matches[1], 0, 5)));

$legacy_list = http_request($base . '/list.php?page=1');
check($legacy_list['status'] === 301, '旧 list.php?page=1 返回 301', 'status=' . $legacy_list['status']);
check(location_path($legacy_list['headers']['location'] ?? '') === $base_path . '/list', '旧列表第 1 页跳到 /list');

$legacy_list_page = http_request($base . '/list.php?page=2');
check($legacy_list_page['status'] === 301, '旧 list.php?page=2 返回 301', 'status=' . $legacy_list_page['status']);
check(location_path($legacy_list_page['headers']['location'] ?? '') === $base_path . '/list/page/2', '旧列表第 2 页跳到新地址');

$list_page_one = http_request($base . '/list/page/1');
check($list_page_one['status'] === 301, '/list/page/1 统一 301 到 /list');
$list_missing = http_request($base . '/list/page/999999');
check($list_missing['status'] === 404, '超出范围的列表页码返回 404', 'status=' . $list_missing['status']);
check(strpos($list_missing['body'], 'noindex') !== false, '不存在的列表页使用 noindex');
$list_invalid = http_request($base . '/list/page/abc');
check($list_invalid['status'] === 404, '非数字列表路由返回 404', 'status=' . $list_invalid['status']);
$override_list = http_request($base . '/list?route_page=999999');
check($override_list['status'] === 200, 'query 中的 route_page 不能把 /list 变成越界页', 'status=' . $override_list['status']);

if ($has_second_page) {
    $second = http_request($base . '/list/page/2');
    check($second['status'] === 200, '列表第 2 页返回 200');
    $second_head = parse_head($second['body']);
    $second_canonical = find_link($second_head, 'canonical');
    check($second_canonical && location_path($second_canonical['href']) === $base_path . '/list/page/2', '第 2 页 canonical 自指');
    check(find_link($second_head, 'prev') !== null, '第 2 页输出 rel=prev');
}

// ---------- 详情新路由、旧 URL、JSON-LD ----------
if ($post_id > 0) {
    $detail_route = '/detail/' . $post_id;
    $detail = http_request($base . $detail_route);
    check($detail['status'] === 200, '新详情 URL 返回 200', 'status=' . $detail['status'] . ' ' . $detail['error']);
    $detail_head = parse_head($detail['body']);
    check($detail_head['title'] !== '', '详情页有 title');
    check(!empty($detail_head['metas']['description']['content']), '详情页有 description');
    $detail_canonical = find_link($detail_head, 'canonical');
    check($detail_canonical && location_path($detail_canonical['href']) === $base_path . $detail_route, '详情 canonical 指向新 URL');
    check(!empty($detail_head['metas']['og:image']['content']), '详情页有 og:image');
    check(!empty($detail_head['metas']['twitter:image']['content']), '详情页有 twitter:image');
    check(count($detail_head['jsonld']) > 0, '详情页有可解析的 JSON-LD');
    check($detail_head['h1_count'] === 1, '详情页恰好一个 h1', 'count=' . $detail_head['h1_count']);

    $types = array();
    array_walk_recursive($detail_head['jsonld'], function($value, $key) use (&$types) {
        if ($key === '@type') $types[] = $value;
    });
    check(in_array('Article', $types, true), '详情 JSON-LD 含 Article');
    check(in_array('BreadcrumbList', $types, true), '详情 JSON-LD 含 BreadcrumbList');

    $detail_cards = preg_match_all('/class="waterfall-item"/', $detail['body']);
    check($image_count === 0 || $detail_cards === $image_count, '详情 SSR 图片数与数据库一致', "actual={$detail_cards}, expected={$image_count}");
    $relative_asset_count = preg_match_all('/(?:src|href)="(?!https?:|\/\/|\/|#|mailto:|data:)([^"]+)"/i', $detail['body'], $asset_matches);
    check($relative_asset_count === 0, '详情页没有相对 /detail 目录的资源/链接', implode(',', array_slice($asset_matches[1], 0, 5)));

    $legacy_detail = http_request($base . '/detail.php?post=' . $post_id);
    check($legacy_detail['status'] === 301, '旧 detail.php?post=ID 返回 301', 'status=' . $legacy_detail['status']);
    check(location_path($legacy_detail['headers']['location'] ?? '') === $base_path . $detail_route, '旧详情 URL 跳到 /detail/ID');

    $override_detail = http_request($base . $detail_route . '?route_id=999999');
    check($override_detail['status'] === 200, 'query 中的 route_id 不能覆盖真实详情 ID', 'status=' . $override_detail['status']);

    $legacy_detail_id = http_request($base . '/detail.php?id=' . $post_id);
    check($legacy_detail_id['status'] === 301, '旧 detail.php?id=ID 返回 301');
} else {
    echo "[SKIP] 详情页检查：数据库没有已发布文章\n";
}

$missing = http_request($base . '/detail/99999999');
check($missing['status'] === 404, '不存在详情新 URL 返回 404', 'status=' . $missing['status']);
check(strpos($missing['body'], 'noindex') !== false, '不存在详情使用 noindex');
$legacy_missing = http_request($base . '/detail.php?post=99999999');
check($legacy_missing['status'] === 301, '不存在的旧详情先 301 到规范 URL');
$invalid_detail = http_request($base . '/detail/abc');
check($invalid_detail['status'] === 404, '非数字详情路由返回 404', 'status=' . $invalid_detail['status']);

// ---------- sitemap / robots ----------
$sitemap = http_request($base . '/sitemap.xml');
check($sitemap['status'] === 200, 'sitemap.xml 返回 200', 'status=' . $sitemap['status']);
check(stripos($sitemap['headers']['content-type'] ?? '', 'xml') !== false, 'sitemap Content-Type 为 XML');
if ($sitemap['status'] === 200) {
    libxml_use_internal_errors(true);
    $xml = simplexml_load_string($sitemap['body']);
    check($xml !== false, 'sitemap.xml 是有效 XML', implode('; ', array_map(function($e) { return trim($e->message); }, libxml_get_errors())));
    libxml_clear_errors();
    check(strpos($sitemap['body'], '<loc>') !== false, 'sitemap 包含 URL');
    check(strpos($sitemap['body'], '<lastmod>') !== false, 'sitemap 包含 lastmod');
    if ($post_id > 0) {
        check(strpos($sitemap['body'], '/detail/' . $post_id) !== false, 'sitemap 包含新详情 URL');
        check($image_count === 0 || strpos($sitemap['body'], '<image:image>') !== false, 'sitemap 包含图片扩展');
    }
}
$robots = http_request($base . '/robots.txt');
check($robots['status'] === 200, 'robots.txt 返回 200', 'status=' . $robots['status']);
check(stripos($robots['body'], 'Sitemap: ' . $base . '/sitemap.xml') !== false, 'robots Sitemap 使用当前协议/主机/子目录');
check(stripos($robots['body'], 'Disallow: ' . $base_path . '/admin/') !== false, 'robots 禁止后台');

// ---------- 敏感路径 ----------
$sensitive_paths = array(
    '/data/database.db' => '数据库文件不可下载',
    '/func/db.php' => 'func 目录不可直接访问',
    '/inc/site-header.php' => 'inc 组件不可直接访问',
    '/data/cache/' => '缓存目录不可列目录',
    '/tests/frontend.php' => '测试脚本不可通过 Web 执行',
    '/install/index.php?action=check' => '安装后安装入口返回 404',
    '/install/seed.php' => '安装种子脚本不可直接访问',
    '/nginx.htaccess' => 'Nginx 规则片段不可下载',
);
foreach ($sensitive_paths as $path => $label) {
    $response = http_request($base . $path);
    check(in_array($response['status'], array(403, 404), true), $label, $path . ' status=' . $response['status']);
}

// ---------- 公开 API 缓存 ----------
$cache_file = $root . '/data/cache/api_index_v2.cache';
@unlink($cache_file);
$api_first = http_request($base . '/api/index.php');
check($api_first['status'] === 200, '公开首页 API 返回 200');
check(strtoupper($api_first['headers']['x-cache'] ?? '') === 'MISS', '首次公开 API 请求为 MISS', $api_first['headers']['x-cache'] ?? '');
$api_second = http_request($base . '/api/index.php');
check(strtoupper($api_second['headers']['x-cache'] ?? '') === 'HIT', '第二次公开 API 请求命中文件缓存', $api_second['headers']['x-cache'] ?? '');
check(is_file($cache_file), '缓存文件已生成且可重建');
if (is_file($cache_file)) {
    $cache_url = $base . '/data/cache/' . basename($cache_file);
    $cache_response = http_request($cache_url);
    check(in_array($cache_response['status'], array(403, 404), true), '缓存文件不可直接下载', 'status=' . $cache_response['status']);
}
$api_post = http_request($base . '/api/index.php', false, array(), 'POST');
check(strtoupper($api_post['headers']['x-cache'] ?? '') === 'BYPASS', 'POST 请求绕过缓存', $api_post['headers']['x-cache'] ?? '');
$api_cookie = http_request($base . '/api/index.php', false, array('Cookie: ' . session_name() . '=frontend-test-no-session'));
check(strtoupper($api_cookie['headers']['x-cache'] ?? '') === 'BYPASS', '带会话 Cookie 的请求绕过缓存', $api_cookie['headers']['x-cache'] ?? '');
$generation_response = http_request($base . '/data/cache/generation');
check(in_array($generation_response['status'], array(403, 404), true), '缓存代际文件不可下载', 'status=' . $generation_response['status']);

echo "\n{$checks} checks, {$failures} failed\n";
exit($failures === 0 ? 0 : 1);
