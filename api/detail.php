<?php
/**
 * API —— 图集详情
 *
 * 请求：GET /api/detail.php?post=84
 *
 * 响应：{
 *   success: true,
 *   data: {
 *     post:  { id, title, date, img_count }
 *     images: [ { url, title, alt } ... ]
 *     prev:  { id, title } | null
 *     next:  { id, title } | null
 *   }
 * }
 */

require_once __DIR__ . '/config.php';

// ==== 取当前文章 ====
$post_id = intval($_GET['post'] ?? 0);
if ($post_id <= 0) json_err('缺少 post 参数', 400);

$post = db_fetch(
    "SELECT id, post_title, post_date FROM meitu_posts WHERE id = ? AND post_status = 1",
    array($post_id)
);
if (!$post) json_err('图集不存在', 404);

// ==== 图片 ====
$img_rows = db_query(
    "SELECT img_url as url, img_title as title, img_alt as alt FROM meitu_images WHERE post_id = ? ORDER BY img_sort ASC, id ASC",
    array($post['id'])
);
$images = array();
foreach ($img_rows as $r) {
    $images[] = array(
        'url'   => media_url($r['url']),
        'title' => $r['title'] ?: '',
        'alt'   => $r['alt'] ?: '',
    );
}

// ==== 上一篇 / 下一篇 ====
// 按 post_date 排序（和 list.php 一致：最新在前）
// "上一篇" = list 里排在当前前面的（post_date 更新 OR 同日 id 更大）
// "下一篇" = list 里排在当前后面的（post_date 更旧 OR 同日 id 更小）
$cur_date = $post['post_date'];

$prev = db_fetch(
    "SELECT id, post_title FROM meitu_posts WHERE post_status = 1 AND (post_date > ? OR (post_date = ? AND id > ?)) ORDER BY post_date ASC, id ASC LIMIT 1",
    array($cur_date, $cur_date, $post_id)
);
$next = db_fetch(
    "SELECT id, post_title FROM meitu_posts WHERE post_status = 1 AND (post_date < ? OR (post_date = ? AND id < ?)) ORDER BY post_date DESC, id DESC LIMIT 1",
    array($cur_date, $cur_date, $post_id)
);

json_ok(array(
    'post' => array(
        'id'        => intval($post['id']),
        'title'     => $post['post_title'],
        'date'      => substr($post['post_date'], 0, 10),
        'img_count' => count($images),
    ),
    'images' => $images,
    'prev'   => $prev ? array(
        'id'    => intval($prev['id']),
        'title' => $prev['post_title'],
    ) : null,
    'next'   => $next ? array(
        'id'    => intval($next['id']),
        'title' => $next['post_title'],
    ) : null,
));
