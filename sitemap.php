<?php
/**
 * 动态 Sitemap XML。
 *
 * 包含：首页、图集列表分页、全部已发布详情页及首图/图集图片。
 * 数据实时读取 SQLite；文章量很大时可后续改为缓存或分批 sitemap index。
 */

require_once __DIR__ . '/func/db.php';
require_once __DIR__ . '/func/functions.php';
require_once __DIR__ . '/func/seo.php';

header('Content-Type: application/xml; charset=UTF-8');
header('Cache-Control: public, max-age=3600');

$now = date('Y-m-d');

/** 输出一个 <url> 节点，所有文本都经过 XML 转义。 */
function sitemap_url_node($loc, $lastmod, $priority, $changefreq, $images = array()) {
    echo "  <url>\n";
    echo '    <loc>' . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
    if ($lastmod !== '') {
        echo '    <lastmod>' . htmlspecialchars(substr($lastmod, 0, 10), ENT_XML1, 'UTF-8') . "</lastmod>\n";
    }
    echo '    <changefreq>' . $changefreq . "</changefreq>\n";
    echo '    <priority>' . $priority . "</priority>\n";
    foreach ($images as $image) {
        if (empty($image['loc'])) {
            continue;
        }
        echo "    <image:image>\n";
        echo '      <image:loc>' . htmlspecialchars($image['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</image:loc>\n";
        if (!empty($image['title'])) {
            echo '      <image:title>' . htmlspecialchars($image['title'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</image:title>\n";
        }
        echo "    </image:image>\n";
    }
    echo "  </url>\n";
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
echo '        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

sitemap_url_node(seo_absolute_url('/'), $now, '1.0', 'daily');

$per_page = meitu_page_size();
$total_posts = (int) db_fetch("SELECT COUNT(*) AS c FROM meitu_posts WHERE post_status = 1")['c'];
$total_pages = max(1, (int) ceil($total_posts / $per_page));
for ($page = 1; $page <= $total_pages; $page++) {
    sitemap_url_node(seo_absolute_url(list_url($page)), $now, '0.8', 'daily');
}

// 每篇文章一次聚合查询取图片，避免逐篇查询形成 N+1。
$posts = db_query(
    "SELECT p.id, p.post_title, p.post_date, p.created_at
     FROM meitu_posts p
     WHERE p.post_status = 1
     ORDER BY p.post_date DESC, p.id DESC"
);

// 一次 JOIN 查询取全部详情图片并按文章分组，避免逐篇查询形成 N+1。
$images_by_post = array();
$image_rows = db_query(
    "SELECT i.post_id, i.img_url, i.img_title, p.post_title
     FROM meitu_images i
     INNER JOIN meitu_posts p ON p.id = i.post_id AND p.post_status = 1
     ORDER BY i.post_id DESC, i.img_sort ASC, i.id ASC"
);
foreach ($image_rows as $row) {
    $image_url = seo_absolute_url(media_url($row['img_url']));
    $images_by_post[(int) $row['post_id']][] = array(
        'loc'   => $image_url,
        'title' => $row['img_title'] !== '' ? $row['img_title'] : $row['post_title'],
    );
}

foreach ($posts as $post) {
    $images = isset($images_by_post[(int) $post['id']]) ? $images_by_post[(int) $post['id']] : array();

    $lastmod = !empty($post['post_date']) ? $post['post_date'] : $post['created_at'];
    sitemap_url_node(
        seo_absolute_url(post_url($post['id'])),
        $lastmod,
        '0.7',
        'weekly',
        $images
    );
}

echo '</urlset>';
