<?php
/**
 * API —— 首页数据
 *
 * 返回：最新一篇已发布文章的图片列表 + 顶部横幅广告 + 瀑布流内置广告
 *
 * 请求：GET /api/index.php
 * 响应：{
 *   success: true,
 *   data: {
 *     post:        { id, title }
 *     images:      [ { url, title, alt } ... ]
 *     banner_ads:  [ { ad_id, ad_img, ad_url } ... ]
 *     insert_ads:  [ { ad_id, ad_img, ad_url } ... ]
 *     latest_date: "2026-12-08 12:00:00"
 *   }
 * }
 */

require_once __DIR__ . '/config.php';

// 该接口不读取查询参数，因此使用固定键，避免伪造随机 query 制造大量缓存文件。
$cache_key = 'api_index_v2';
$cache_generation = null;
if (!cache_request_is_public() || cache_ttl() === 0) {
    header('X-Cache: BYPASS');
} else {
    $cached = cache_get($cache_key);
    if ($cached !== null) {
        header('X-Cache: HIT');
        echo $cached;
        exit;
    }
    $cache_generation = cache_snapshot_generation();
    header('X-Cache: MISS');
}

// 取最新一篇已发布文章
$post = db_fetch(
    "SELECT id, post_title FROM meitu_posts WHERE post_status = 1 ORDER BY post_date DESC, id DESC LIMIT 1"
);

$images = array();
if ($post) {
    $rows = db_query(
        "SELECT img_url as url, img_title as title, img_alt as alt FROM meitu_images WHERE post_id = ? ORDER BY img_sort ASC, id ASC",
        array($post['id'])
    );
    foreach ($rows as $r) {
        $images[] = array(
            'url'   => media_url($r['url']),
            'title' => $r['title'] ?: '',
            'alt'   => $r['alt'] ?: '',
        );
    }
}

// 广告
$banner = meitu_get_advertisements();
$insert = meitu_get_waterfall_ads();

// 最近更新时间
$latest_date = get_latest_post_date();

json_ok(array(
    'post'        => $post ? array(
        'id'    => intval($post['id']),
        'title' => $post['post_title'],
    ) : null,
    'images'      => $images,
    'banner_ads'  => $banner,
    'insert_ads'  => $insert,
    'latest_date' => $latest_date,
), 0, $cache_key, $cache_generation);
