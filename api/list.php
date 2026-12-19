<?php
/**
 * API —— 图集列表（分页）
 *
 * 请求：GET /api/list.php?page=2
 * 可选参数：
 *   page     — 当前页码，默认 1
 *   per_page — 每页数量，默认读取后台配置（meitu_page_size）
 *
 * 响应：{
 *   success: true,
 *   data: {
 *     posts:       [ { id, title, date, img_count, cover } ... ]
 *     page:        2
 *     per_page:    12
 *     total:       198
 *     total_pages: 17
 *   }
 * }
 */

require_once __DIR__ . '/config.php';

// ==== 解析参数（与 PHP 列表页共用每页数量规则） ====
$per_page = meitu_page_size();

$page = max(1, intval($_GET['page'] ?? 1));

// ==== 总数 ====
$total_row = db_fetch("SELECT COUNT(*) as c FROM meitu_posts WHERE post_status = 1");
$total = intval($total_row['c']);
$total_pages = max(1, ceil($total / $per_page));
if ($page > $total_pages) $page = $total_pages;

// ==== 本页数据（只查文章，避免 N+1 个关联子查询）====
$offset = ($page - 1) * $per_page;
$stmt = db()->prepare("
    SELECT p.id, p.post_title, p.post_date
    FROM meitu_posts p
    WHERE p.post_status = 1
    ORDER BY p.post_date DESC, p.id DESC
    LIMIT ? OFFSET ?
");
$stmt->bindValue(1, $per_page, PDO::PARAM_INT);
$stmt->bindValue(2, $offset, PDO::PARAM_INT);
$stmt->execute();
$posts = $stmt->fetchAll();

// 一次批量取出本页所有图片，按 post_id 分组；
// 每组第一张为封面，count 为图片总数（按 img_sort,id 排序）。
$images_by_post = array();
$post_ids = array();
foreach ($posts as $p) $post_ids[] = (int)$p['id'];
if ($post_ids) {
    $placeholders = implode(',', array_fill(0, count($post_ids), '?'));
    $img_stmt = db()->prepare("
        SELECT post_id, img_url
        FROM meitu_images
        WHERE post_id IN ($placeholders)
        ORDER BY post_id ASC, img_sort ASC, id ASC
    ");
    $img_stmt->execute($post_ids);
    foreach ($img_stmt->fetchAll() as $img) {
        $pid = (int)$img['post_id'];
        if (!isset($images_by_post[$pid])) $images_by_post[$pid] = array('count' => 0, 'cover' => null);
        $images_by_post[$pid]['count']++;
        if ($images_by_post[$pid]['cover'] === null) $images_by_post[$pid]['cover'] = $img['img_url'];
    }
}

// 格式化输出
$result = array();
foreach ($posts as $p) {
    $pid = (int)$p['id'];
    $meta = $images_by_post[$pid] ?? array('count' => 0, 'cover' => null);
    $result[] = array(
        'id'        => $pid,
        'title'     => $p['post_title'],
        'date'      => substr($p['post_date'], 0, 10),
        'img_count' => (int)$meta['count'],
        'cover'     => $meta['cover'] ? media_url($meta['cover']) : null,
    );
}

json_ok(array(
    'posts'       => $result,
    'page'        => $page,
    'per_page'    => $per_page,
    'total'       => $total,
    'total_pages' => $total_pages,
));
