<?php
/**
 * 核心业务函数
 * 替代原 WordPress 的各种主题函数
 */

// 防止直接访问：仅限通过入口文件引入（按真实入口文件判断，兼容伪静态）。
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/db.php';

// ========================================
// 1. 网站基础配置
// ========================================

/**
 * 获取站点根 URL（自动检测协议、域名和安装子目录）。
 *
 * 不能简单使用 dirname(SCRIPT_NAME)：
 * - /api/index.php、/admin/xxx.php 会被误判为站点根；
 * - /detail/2 这类伪静态路径会得到 /detail。
 * 因此优先使用配置中的 site_url；未配置时，用项目根目录与入口文件的
 * 物理路径反推子目录（例如 /50tu），根目录部署返回空字符串。
 *
 * @param string $path 追加在根 URL 后的路径，需以 / 开头
 * @return string
 */
function site_url($path = '') {
    global $site_config;
    if (!empty($site_config['site_url'])) {
        return rtrim($site_config['site_url'], '/') . $path;
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? $_SERVER['HTTP_HOST']
        : (isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'localhost');

    $base_path = '';
    $script_name = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $script_file = isset($_SERVER['SCRIPT_FILENAME']) ? str_replace('\\', '/', (string) $_SERVER['SCRIPT_FILENAME']) : '';
    $project_root = str_replace('\\', '/', dirname(__DIR__));

    if ($script_file !== '' && $script_name !== '' && strpos($script_file, $project_root) === 0) {
        // 入口文件相对项目根的路径，例如 api/index.php；
        // 再从 SCRIPT_NAME 末尾去掉它，剩下的就是安装子目录。
        $relative_script = ltrim(substr($script_file, strlen($project_root)), '/');
        $suffix = '/' . $relative_script;
        if (substr($script_name, -strlen($suffix)) === $suffix) {
            $base_path = substr($script_name, 0, -strlen($suffix));
        }
        $base_path = rtrim($base_path, '/');
    }

    return $scheme . '://' . $host . $base_path . $path;
}

/**
 * 详情页地址：/detail/84（子目录部署时自动带前缀）。
 *
 * @param int $post_id 文章 ID
 * @return string 含安装子目录的站内绝对路径，例如 /detail/84 或 /50tu/detail/84
 */
function post_url($post_id) {
    return site_base_path() . '/detail/' . max(0, (int) $post_id);
}

/**
 * 图集列表分页地址：第 1 页 /list，第 N 页 /list/page/N。
 *
 * @param int $page 页码，小于 1 时按第 1 页处理
 * @return string
 */
function list_url($page = 1) {
    $page = max(1, (int) $page);
    return site_base_path() . ($page === 1 ? '/list' : '/list/page/' . $page);
}

/**
 * 给前台 JS 生成站点根路径，避免子目录部署时把 /api 指向域名根。
 *
 * @return string 例如 '' 或 '/50tu'
 */
function site_base_path() {
    $absolute = site_url();
    $path = parse_url($absolute, PHP_URL_PATH);
    return $path === null || $path === false ? '' : rtrim($path, '/');
}

/**
 * 把数据库中的图片地址转换成“当前域名下可直接访问”的根相对地址。
 *
 * 为什么不能直接输出 uploads/a.jpg：
 * 在 /detail/2、/list/page/2 这样的伪静态 URL 下，浏览器会把相对地址
 * 解析成 /detail/uploads/a.jpg。统一经过本函数后，无论当前页面层级如何，
 * 都会得到 /uploads/a.jpg（子目录部署时为 /50tu/uploads/a.jpg）。
 *
 * 外部图床的 http(s) 地址保持不变；危险协议返回空字符串。
 *
 * @param string $path 数据库中的图片地址
 * @return string
 */
function media_url($path) {
    $path = trim((string) $path);
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path) || strpos($path, '//') === 0) {
        return $path;
    }
    if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $path)) {
        return '';
    }

    return site_root_path($path);
}

/**
 * 给站内路径补一次安装子目录（幂等）。
 *
 * PHP、API 和测试共用同一判断：/50tu/uploads/a.jpg 再次传入时仍只保留
 * 一个 /50tu；根目录部署时 base 为空，结果就是 /uploads/a.jpg。
 *
 * @param string $path 站内相对路径或根相对路径
 * @return string
 */
function site_root_path($path) {
    $path = (string) $path;
    $base = site_base_path();

    if ($path === '') {
        return $base . '/';
    }
    if ($path[0] !== '/') {
        $path = '/' . $path;
    }
    if ($base !== '' && ($path === $base || strpos($path, $base . '/') === 0)) {
        return $path;
    }
    return $base . $path;
}

/**
 * 读取原始请求的路径（不含 query），用于识别 /detail/2、/list/page/3。
 *
 * 不能直接信任 $_GET['route_id']：Nginx/Apache rewrite 时使用 QSA，
 * 访客追加的 ?route_id=999 可能覆盖内部路由参数。原始 REQUEST_URI
 * 始终是浏览器真正请求的地址，因此外部 query 无法改变资源 ID。
 *
 * @return string 已去掉安装子目录的路径，例如 /detail/2
 */
function current_route_path() {
    $request_uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    $path = parse_url($request_uri, PHP_URL_PATH);
    if ($path === false || $path === null || $path === '') {
        $path = isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '';
    }
    $path = rawurldecode($path);
    $base = site_base_path();
    if ($base !== '' && strpos($path, $base . '/') === 0) {
        $path = substr($path, strlen($base));
    }
    $path = '/' . ltrim(str_replace('\\', '/', $path), '/');
    return rtrim($path, '/') === '' ? '/' : rtrim($path, '/');
}

/**
 * 列表分页的 prev/next 关系。
 * 第 1 页有下一页，末页有上一页，中间页两者都有；不存在页不输出。
 */
function list_pagination_links($page, $total_pages) {
    $page = (int) $page;
    $total_pages = max(1, (int) $total_pages);
    $links = array('prev' => '', 'next' => '');
    if ($page <= 0 || $page > $total_pages) {
        return $links;
    }
    if ($page > 1) {
        $links['prev'] = list_url($page - 1);
    }
    if ($page < $total_pages) {
        $links['next'] = list_url($page + 1);
    }
    return $links;
}

/**
 * 生成纯文本 SEO 摘要：去标签、压缩空白、按 UTF-8 安全截断。
 * 不虚构正文；调用方应只传入真实标题、图片描述或已有摘要。
 */
function seo_excerpt_text($text, $limit = 155) {
    $text = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $text)));
    if ($text === '') {
        return '';
    }
    if (function_exists('mb_strlen') && mb_strlen($text, 'UTF-8') > $limit) {
        return rtrim(mb_substr($text, 0, $limit, 'UTF-8'), " \t\n\r\0\x0B，。；、,.;:") . '…';
    }
    if (!function_exists('mb_strlen') && strlen($text) > $limit * 3) {
        return substr($text, 0, $limit * 3) . '…';
    }
    return $text;
}

/**
 * HTML 转义输出
 */
function e($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

/**
 * 静态资源版本号：文件修改时间，文件变化后自动破缓存。
 * 文件不存在时回退到固定版本，避免产生 0 版本。
 */
function asset_url($relative_path) {
    $relative_path = ltrim((string)$relative_path, '/');
    // 根相对路径，确保 /detail/2 等路由不会请求 /detail/css/style.css。
    return site_base_path() . '/' . $relative_path;
}

// ========================================
// 2. 主题选项函数（替代 my_option）
// ========================================

/**
 * 获取主题选项（从 meitu_options 表）
 * @param string $key 选项键名
 * @param mixed $default 默认值
 * @return mixed
 */
function my_option($key, $default = '') {
    if (!isset($GLOBALS['_my_option_cache'])) {
        $GLOBALS['_my_option_cache'] = array();
        try {
            $rows = db_query("SELECT opt_key, opt_value FROM meitu_options");
            foreach ($rows as $row) {
                $GLOBALS['_my_option_cache'][$row['opt_key']] = $row['opt_value'];
            }
        } catch (Exception $e) {
            // 表不存在时静默返回默认值
        }
    }

    if (!isset($GLOBALS['_my_option_cache'][$key])
        || $GLOBALS['_my_option_cache'][$key] === null
        || $GLOBALS['_my_option_cache'][$key] === '') {
        return $default;
    }

    $val = $GLOBALS['_my_option_cache'][$key];
    $decoded = json_decode($val, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        return $decoded;
    }
    return $val;
}

/**
 * 清除 my_option 的静态缓存（保存 meitu_options 后调用，确保同请求内后续读取能拿到最新值）。
 */
function my_option_flush_cache() {
    $GLOBALS['_my_option_cache'] = null;
}

// ========================================
// 3. SEO 函数
// ========================================

function get_seo_title() {
    $t = my_option('seo_title', '美图库');
    return $t ?: '美图库';
}

function get_seo_description() {
    return my_option('seo_description', '');
}

function get_seo_keywords() {
    return my_option('seo_keyword', '');
}

/**
 * 图集列表每页数量。
 * 页面、API 和 sitemap 共用，避免后台改了分页设置后站点地图仍按 12 条计算。
 */
function meitu_page_size() {
    $per_page = (int) my_option('meitu_page_size', 12);
    if ($per_page < 6 || $per_page > 50) {
        return 12;
    }
    return $per_page;
}

function get_latest_post_date() {
    try {
        $row = db_fetch("SELECT created_at FROM meitu_images ORDER BY created_at DESC LIMIT 1");
        if ($row && !empty($row['created_at'])) {
            return $row['created_at'];
        }
    } catch (Exception $e) {}
    return date('Y-m-d H:i:s');
}

// ========================================
// 4. 图片获取函数（替代 meitu_get_image）
// ========================================

/**
 * 获取瀑布流图片列表
 * @param int $limit 数量（默认 50，0 或 null 表示全部）
 * @return array
 */
function meitu_get_image($limit = 50) {
    try {
        $sql = "SELECT img_url, img_title, img_alt FROM meitu_images WHERE post_id IN (SELECT id FROM meitu_posts WHERE post_status = 1) ORDER BY img_sort ASC, id DESC";
        if ($limit && $limit > 0) $sql .= " LIMIT " . (int)$limit;
        $rows = db_query($sql);
    } catch (Exception $e) {
        return array();
    }

    $images = array();
    foreach ($rows as $row) {
        $images[] = array(
            'url'   => $row['img_url'],
            'title' => $row['img_title'] ?: '',
            'alt'   => $row['img_alt'] ?: '',
        );
    }
    return $images;
}

// ========================================
// 5. 维护模式
// ========================================

/**
 * 维护模式是否开启（后台「功能扩展」控制）
 */
function maintenance_is_on() {
    return my_option('maintenance_mode', '0') === '1';
}

/**
 * 前台维护模式守卫：开启时输出 503 维护页并终止
 * —— 仅在前台入口页（index/list/detail）调用，后台与 API 各自处理
 */
function maintenance_guard() {
    if (!maintenance_is_on()) return;
    http_response_code(503);
    header('Retry-After: 3600');
    header('Content-Type: text/html; charset=UTF-8');
    include __DIR__ . '/../maintenance.php';
    exit;
}

// ========================================
// 6. 页面运行时间组件
// ========================================

/**
 * 当前请求 PHP 执行耗时（毫秒）
 */
function page_exec_ms() {
    $start = $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true);
    return max(0, (microtime(true) - $start) * 1000);
}

/**
 * 运行时间输出片段
 * @param string $extra_class 额外 CSS 类（如后台 admin-exec-time）
 */
function page_exec_html($extra_class = '') {
    // 总开关关闭时直接返回空字符串
    if (my_option('exec_time_enabled', '0') !== '1') return '';
    $class = 'page-exec-time' . ($extra_class !== '' ? ' ' . $extra_class : '');
    return '<div class="' . e($class) . '">本页生成耗时 ' . number_format(page_exec_ms(), 1) . ' 毫秒</div>';
}

/**
 * 解析后台填写的“统计代码”。
 *
 * 兼容三种常见历史格式：
 *   1. 第三方 JS URL；
 *   2. <script src="https://..."></script>；
 *   3. 内联 JS 或包含内联代码的 script 标签。
 *
 * 为了遵守“页面无内联脚本”的约定，第 3 种由 /stats.php 输出为外部 JS。
 * 返回数组：type=none|external|inline，url 为已转义前的安全地址。
 *
 * @param string $raw 数据库中的原始配置
 * @return array
 */
function analytics_script_config($raw = null) {
    if ($raw === null) {
        $raw = my_option('site_statistical', '');
    }
    $raw = trim((string) $raw);
    $result = array(
        'type' => 'none',       // none | external | inline
        'url' => '',            // 第一个外部 URL，或 stats.js 地址
        'external_urls' => array(),
        'inline' => '',         // 需要由 stats.php 输出的 JS
    );
    if ($raw === '') {
        return $result;
    }

    // 纯 URL：只允许 http(s)，防止 javascript: 等危险协议。
    if (preg_match('#^https?://[^\s<>"\']+$#i', $raw)) {
        $result['type'] = 'external';
        $result['url'] = $raw;
        $result['external_urls'][] = $raw;
        return $result;
    }

    // 逐个解析 script 标签。常见统计代码可能是：
    //   <script src="loader.js"></script>
    //   <script>window._config = {...};</script>
    // 两者必须分别保留，不能在剥离标签时丢掉外部 loader。
    if (preg_match_all('/<script\b([^>]*)>(.*?)<\/script\s*>/is', $raw, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $attributes = $match[1];
            $code = trim($match[2]);
            if (preg_match('/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $attributes, $src_match)) {
                $src = html_entity_decode($src_match[1], ENT_QUOTES, 'UTF-8');
                if (preg_match('#^https?://[^\s<>"\']+$#i', $src)) {
                    $result['external_urls'][] = $src;
                }
            }
            if ($code !== '') {
                $result['inline'] .= $code . "\n";
            }
        }
    } else {
        // 没有 script 标签时，把内容当作历史“纯 JS 片段”。
        $result['inline'] = $raw;
    }

    if ($result['inline'] === '' && !empty($result['external_urls'])) {
        $result['type'] = 'external';
        $result['url'] = $result['external_urls'][0];
    } elseif ($result['inline'] !== '') {
        $result['type'] = 'inline';
        $result['url'] = site_url('/stats.js');
    }

    return $result;
}

// ========================================
// 7. 广告获取函数
// ========================================

/**
 * 获取顶部横幅广告
 * @return array
 */
function meitu_get_advertisements() {
    try {
        return db_query("SELECT ad_img, ad_url FROM meitu_ads WHERE ad_position = 'banner' AND ad_status = 1 ORDER BY ad_sort ASC, id ASC LIMIT 3");
    } catch (Exception $e) {
        return array();
    }
}

/**
 * 获取瀑布流内置广告
 * @return array
 */
function meitu_get_waterfall_ads() {
    try {
        return db_query("SELECT ad_img, ad_url FROM meitu_ads WHERE ad_position = 'insert' AND ad_status = 1 ORDER BY ad_sort ASC, id ASC LIMIT 5");
    } catch (Exception $e) {
        return array();
    }
}
