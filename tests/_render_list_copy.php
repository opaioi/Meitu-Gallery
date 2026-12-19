<?php
/**
 * pagination.php 的子进程渲染器（不是独立 Web 入口）。
 * 在隔离数据库副本上捕获 list.php 的输出并提取 SEO 字段。
 */

if (PHP_SAPI !== 'cli' || empty($argv[1]) || empty($argv[2])) {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
define('MT_TEST_DB_FILE', $argv[1]);

$_SERVER['HTTP_HOST'] = 'pagination.test';
$_SERVER['HTTPS'] = '';
$_SERVER['SCRIPT_FILENAME'] = $root . '/list.php';
$_SERVER['SCRIPT_NAME'] = '/list.php';
$_SERVER['REQUEST_URI'] = $argv[2];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = array();
if (preg_match('#^/list/page/([0-9]+)$#', $argv[2], $m)) {
    $_GET['route_page'] = $m[1];
}

ob_start();
require $root . '/list.php';
$html = ob_get_clean();

/** 提取指定 rel 的 href。 */
function render_link_href($html, $rel) {
    if (!preg_match_all('/<link\b[^>]*>/i', $html, $tags)) {
        return '';
    }
    foreach ($tags[0] as $tag) {
        if (preg_match('/\brel=["\']' . preg_quote($rel, '/') . '["\']/i', $tag)
            && preg_match('/\bhref=["\']([^"\']+)["\']/i', $tag, $m)) {
            $path = parse_url(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'), PHP_URL_PATH);
            if ($path === '/list') {
                return '/list';
            }
            return $path ? rtrim($path, '/') : '';
        }
    }
    return '';
}

$title = '';
if (preg_match('/<title>(.*?)<\/title>/is', $html, $m)) {
    $title = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
}

$status = http_response_code();
if ($status === false) {
    $status = 200; // CLI SAPI 未显式调用 http_response_code() 时返回 false。
}

echo json_encode(array(
    'status' => $status,
    'title' => $title,
    'canonical' => render_link_href($html, 'canonical'),
    'prev' => render_link_href($html, 'prev'),
    'next' => render_link_href($html, 'next'),
    'noindex' => stripos($html, 'name="robots" content="noindex') !== false,
    'h1' => preg_match_all('/<h1\b/i', $html),
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
