<?php
/**
 * 前台 SEO 输出辅助函数。
 *
 * 页面只负责准备数据；本文件统一处理 HTML 属性转义、绝对 URL 和
 * JSON-LD 的危险字符转义，不输出任何可执行 JavaScript。
 */

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

if (!function_exists('seo_base_url')) {
    /**
     * 站点根 URL（自动适配域名、协议和子目录）。
     *
     * @return string 不带末尾斜杠，例如 https://example.com/50tu
     */
    function seo_base_url() {
        global $site_config;

        if (!empty($site_config['site_url'])) {
            return rtrim((string) $site_config['site_url'], '/');
        }

        if (!isset($_SERVER['HTTP_HOST']) || $_SERVER['HTTP_HOST'] === '') {
            $_SERVER['HTTP_HOST'] = isset($_SERVER['SERVER_NAME']) && $_SERVER['SERVER_NAME'] !== ''
                ? $_SERVER['SERVER_NAME']
                : 'localhost';
        }
        if (!isset($_SERVER['SCRIPT_NAME']) || $_SERVER['SCRIPT_NAME'] === '') {
            $_SERVER['SCRIPT_NAME'] = isset($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : '/';
        }

        if (function_exists('site_url')) {
            return rtrim(site_url(), '/');
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $script = str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']);
        $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
        if ($dir === '.' || $dir === '/') {
            $dir = '';
        }
        return $scheme . '://' . $_SERVER['HTTP_HOST'] . $dir;
    }
}

if (!function_exists('seo_absolute_url')) {
    /**
     * 将站内相对地址转换为绝对 http(s) URL。
     *
     * 兼容：
     *   uploads/a.jpg
     *   /uploads/a.jpg
     *   /50tu/uploads/a.jpg（站点本身位于 /50tu 时不会重复前缀）
     *   https://cdn.example.com/a.jpg
     *
     * @param string $path
     * @return string 无法安全转换时返回空字符串
     */
    function seo_absolute_url($path) {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        if (strpos($path, '//') === 0) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            return $scheme . ':' . $path;
        }
        // 拒绝 javascript:、data: 等非 HTTP 协议进入 canonical/OG/JSON-LD。
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $path)) {
            return '';
        }

        $base = seo_base_url();
        $base_path = (string) parse_url($base, PHP_URL_PATH);
        $base_path = rtrim($base_path, '/');

        if ($path[0] !== '/') {
            return $base . '/' . ltrim($path, '/');
        }

        $origin = preg_replace('#^(https?://[^/]+).*$#i', '$1', $base);

        // 已带安装子目录时只补协议和域名，不能再次拼接 base_path。
        // 例如 /50tu/detail/2 在 /50tu 安装下应得到
        // https://example.com/50tu/detail/2，而不是 /50tu/50tu/detail/2。
        if ($base_path !== '' && ($path === $base_path || strpos($path, $base_path . '/') === 0)) {
            return $origin . $path;
        }
        return $origin . $base_path . $path;
    }
}

if (!function_exists('seo_page_url')) {
    /**
     * 生成站内页面的绝对 URL，仅拼接调用方明确提供的查询参数。
     *
     * @param string $script
     * @param array  $params
     * @return string
     */
    function seo_page_url($script, $params = array()) {
        $url = seo_absolute_url($script);
        if ($url === '' || empty($params)) {
            return $url;
        }

        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        if ($query === '') {
            return $url;
        }
        return $url . (strpos($url, '?') === false ? '?' : '&') . $query;
    }
}

if (!function_exists('seo_iso_date')) {
    /**
     * 将数据库中的本地发布时间转为 ISO 8601；无效值不输出。
     *
     * @param string $value
     * @return string
     */
    function seo_iso_date($value) {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        $timestamp = strtotime($value);
        return $timestamp === false ? '' : date('c', $timestamp);
    }
}

if (!function_exists('seo_render_head')) {
    /**
     * 输出 title/description/keywords/canonical/robots/OG/Twitter。
     *
     * 支持参数：
     *   title, description, keywords, canonical, robots, image, image_alt,
     *   type, site_name, published_time, json_ld
     *
     * @param array $args
     * @return void
     */
    function seo_render_head($args = array()) {
        $site_name = function_exists('get_seo_title') ? get_seo_title() : '美图库';
        $default_description = function_exists('get_seo_description') ? get_seo_description() : '';
        $default_keywords = function_exists('get_seo_keywords') ? get_seo_keywords() : '';

        $defaults = array(
            'title'          => $site_name,
            'description'    => $default_description,
            'keywords'       => $default_keywords,
            'canonical'      => '',
            'robots'         => '',
            'image'          => '',
            'image_alt'      => '',
            'type'           => 'website',
            'site_name'      => $site_name,
            'published_time' => '',
            'prev_url'       => '',
            'next_url'       => '',
            'json_ld'        => null,
        );
        $args = array_merge($defaults, is_array($args) ? $args : array());

        $title = (string) $args['title'];
        $description = (string) $args['description'];
        $keywords = (string) $args['keywords'];
        $canonical = $args['canonical'] !== '' ? seo_absolute_url($args['canonical']) : '';
        $image = $args['image'] !== '' ? seo_absolute_url($args['image']) : '';
        $image_alt = (string) $args['image_alt'];
        $type = in_array($args['type'], array('website', 'article'), true) ? $args['type'] : 'website';
        $robots = preg_replace('/[^a-z, ]/i', '', (string) $args['robots']);

        echo '    <title>' . e($title) . "</title>\n";
        if ($keywords !== '') {
            echo '    <meta name="keywords" content="' . e($keywords) . "\">\n";
        }
        if ($description !== '') {
            echo '    <meta name="description" content="' . e($description) . "\">\n";
        }
        if ($robots !== '') {
            echo '    <meta name="robots" content="' . e($robots) . "\">\n";
        }
        if ($canonical !== '') {
            echo '    <link rel="canonical" href="' . e($canonical) . "\">\n";
        }
        // 分页规范：上一页/下一页只提示关系，不替代每页自指 canonical。
        foreach (array('prev' => 'prev_url', 'next' => 'next_url') as $rel => $key) {
            if ($args[$key] !== '') {
                echo '    <link rel="' . $rel . '" href="' . e(seo_absolute_url($args[$key])) . "\">\n";
            }
        }

        echo '    <meta property="og:title" content="' . e($title) . "\">\n";
        if ($description !== '') {
            echo '    <meta property="og:description" content="' . e($description) . "\">\n";
        }
        echo '    <meta property="og:type" content="' . e($type) . "\">\n";
        if ($canonical !== '') {
            echo '    <meta property="og:url" content="' . e($canonical) . "\">\n";
        }
        if ($args['site_name'] !== '') {
            echo '    <meta property="og:site_name" content="' . e($args['site_name']) . "\">\n";
        }
        echo "    <meta property=\"og:locale\" content=\"zh_CN\">\n";
        if ($image !== '') {
            echo '    <meta property="og:image" content="' . e($image) . "\">\n";
            if ($image_alt !== '') {
                echo '    <meta property="og:image:alt" content="' . e($image_alt) . "\">\n";
            }
        }
        if ($type === 'article' && $args['published_time'] !== '') {
            echo '    <meta property="article:published_time" content="' . e($args['published_time']) . "\">\n";
        }

        echo '    <meta name="twitter:card" content="' . ($image !== '' ? 'summary_large_image' : 'summary') . "\">\n";
        echo '    <meta name="twitter:title" content="' . e($title) . "\">\n";
        if ($description !== '') {
            echo '    <meta name="twitter:description" content="' . e($description) . "\">\n";
        }
        if ($image !== '') {
            echo '    <meta name="twitter:image" content="' . e($image) . "\">\n";
            if ($image_alt !== '') {
                echo '    <meta name="twitter:image:alt" content="' . e($image_alt) . "\">\n";
            }
        }

        if (!empty($args['json_ld'])) {
            seo_render_json_ld($args['json_ld']);
        }
    }
}

if (!function_exists('seo_render_json_ld')) {
    /**
     * 输出 application/ld+json。JSON_HEX_TAG 会将 <、> 编码为 JSON
     * 转义序列，因此内容中的 </script>、<!-- 等无法提前闭合 script。
     *
     * @param array $data 单个节点、节点列表或包含 @graph 的文档
     * @return void
     */
    function seo_render_json_ld($data) {
        if (!is_array($data) || $data === array()) {
            return;
        }

        $is_list = array_keys($data) === range(0, count($data) - 1);
        if ($is_list) {
            $data = array('@graph' => $data);
        }
        if (!isset($data['@context'])) {
            $data = array('@context' => 'https://schema.org') + $data;
        }

        $json = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
        );
        if ($json === false) {
            return;
        }

        // U+2028/U+2029 在旧版 JavaScript 中可能终止脚本解析。
        $json = str_replace(array("\xE2\x80\xA8", "\xE2\x80\xA9"), array('\\u2028', '\\u2029'), $json);

        echo '    <script type="application/ld+json">' . $json . "</script>\n";
    }
}
