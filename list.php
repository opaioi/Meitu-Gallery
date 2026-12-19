<?php
/**
 * 美图库 —— 图集列表页
 *
 * 职责：
 *   1. PHP 输出第 1 页（以及合法页码）的真实卡片、提示和分页，供首屏与搜索引擎读取
 *   2. js/list.js 随后可通过 api/list.php 刷新，并支持无刷新翻页
 *   3. 无 JavaScript 时，分页链接仍可正常访问
 */

require_once __DIR__ . '/func/db.php';
require_once __DIR__ . '/func/functions.php';
require_once __DIR__ . '/func/seo.php';

maintenance_guard();

// ==== 分页参数：规则与 api/list.php、sitemap.php 共用 ====
$per_page = meitu_page_size();

// ==== 分页参数与旧 URL 兼容 ====
// 新地址：/list（第 1 页）、/list/page/N；
// 旧地址：list.php?page=N，统一 301 到新地址。
// 原始路径优先，避免 /list/page/2?route_page=999 覆盖真实页码。
$request_path = current_route_path();
$route_page = 0;
$invalid_route_page = false;
if (preg_match('#^/list/page/([1-9][0-9]*)$#', $request_path, $page_match)) {
    $route_page = (int) $page_match[1];
} elseif (preg_match('#^/list/page/([^/]+)$#', $request_path)) {
    $invalid_route_page = true;
} elseif ($request_path === '/list.php' && isset($_GET['route_page'])) {
    $route_page = is_scalar($_GET['route_page']) ? (int) $_GET['route_page'] : 0;
}
$legacy_page = isset($_GET['page']) && is_scalar($_GET['page']) ? (int) $_GET['page'] : 0;

if ($route_page <= 0 && $legacy_page > 0 && $request_path === '/list.php') {
    header('Location: ' . list_url($legacy_page), true, 301);
    exit;
}

// /list/page/1 与旧 ?page=1 一样，统一 301 到 /list，避免重复内容。
if ($route_page === 1) {
    header('Location: ' . list_url(1), true, 301);
    exit;
}

// 明确出现 /list/page/0 等非法页码时按不存在处理，而不是悄悄显示第一页。
if ($request_path === '/list.php' && isset($_GET['route_page']) && $route_page <= 0) {
    $invalid_route_page = true;
}
$requested_page = $route_page > 0 ? $route_page : 1;

$total_row = db_fetch("SELECT COUNT(*) AS c FROM meitu_posts WHERE post_status = 1");
$total = $total_row ? (int) $total_row['c'] : 0;
$total_pages = max(1, (int) ceil($total / $per_page));

// 超出实际范围的页码不裁剪成最后一页返回 200，而是明确 404。
$page_not_found = $invalid_route_page || $requested_page > $total_pages;
if ($page_not_found) {
    http_response_code(404);
    $page = $total_pages;
} else {
    $page = $requested_page;
}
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
$post_rows = $stmt->fetchAll();

// 一次批量取出本页所有图片，每组第一张为封面，总数为该专辑图片数。
$images_by_post = array();
$post_ids = array();
foreach ($post_rows as $p) {
    $post_ids[] = (int) $p['id'];
}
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
        $pid = (int) $img['post_id'];
        if (!isset($images_by_post[$pid])) {
            $images_by_post[$pid] = array('count' => 0, 'cover' => null);
        }
        $images_by_post[$pid]['count']++;
        if ($images_by_post[$pid]['cover'] === null) {
            $images_by_post[$pid]['cover'] = $img['img_url'];
        }
    }
}

$posts = array();
foreach ($post_rows as $p) {
    $pid = (int) $p['id'];
    $meta = isset($images_by_post[$pid])
        ? $images_by_post[$pid]
        : array('count' => 0, 'cover' => null);
    $posts[] = array(
        'id'        => $pid,
        'title'     => (string) $p['post_title'],
        'date'      => substr((string) $p['post_date'], 0, 10),
        'img_count' => (int) $meta['count'],
        'cover'     => $meta['cover'] !== null ? media_url($meta['cover']) : '',
    );
}

// ==== SEO：每页自指 canonical；不存在的页码 noindex ====
$site_name = get_seo_title();
$base_description = get_seo_description();
if ($base_description === '') {
    $base_description = '浏览全部精选美图图集，发现更多高质量图片。';
}
$meta_title = $page > 1
    ? '全部图集（第 ' . $page . ' 页） - ' . $site_name
    : '全部图集 - ' . $site_name;
// 首页使用站点宣传语，列表页使用独立的导航型描述，避免两页完全重复。
$meta_desc = '浏览全部美图图集，共 ' . $total . ' 个；每页 ' . $per_page . ' 个图集，按发布日期更新。';
if ($page > 1) {
    $meta_desc = '全部图集第 ' . $page . ' / ' . $total_pages . ' 页，共 ' . $total . ' 个图集。'
        . '本页收录 ' . count($posts) . ' 个图集，可继续浏览前后分页。';
}
if ($base_description !== '' && $page === 1) {
    $meta_desc .= ' ' . $base_description;
}
$meta_desc = seo_excerpt_text($meta_desc, 155);
$meta_keys = get_seo_keywords();

$canonical = seo_absolute_url(list_url($page));
if ($page_not_found) {
    $meta_title = '页码不存在 - ' . $site_name;
    $meta_desc = '您访问的图集列表页码不存在，当前共有 ' . $total_pages . ' 页。';
    $canonical = seo_absolute_url(list_url($requested_page));
}
$first_cover = '';
$first_cover_alt = '';
foreach ($posts as $post) {
    if ($post['cover'] !== '') {
        $first_cover = $post['cover'];
        $first_cover_alt = $post['title'];
        break;
    }
}
if ($first_cover === '') {
    $first_cover = 'image/logo.png';
    $first_cover_alt = $site_name;
}

$item_list_elements = array();
foreach ($posts as $index => $post) {
    $detail_url = seo_absolute_url(post_url($post['id']));
    $element = array(
        '@type'    => 'ListItem',
        'position' => $offset + $index + 1,
        'url'      => $detail_url,
        'name'     => $post['title'],
    );
    if ($post['cover'] !== '') {
        $element['image'] = seo_absolute_url($post['cover']);
    }
    $item_list_elements[] = $element;
}

$collection_schema = array(
    '@type'       => 'CollectionPage',
    'name'        => $meta_title,
    'description' => $meta_desc,
    'url'         => $canonical,
);
if ($item_list_elements) {
    $collection_schema['mainEntity'] = array(
        '@type'           => 'ItemList',
        'name'            => '全部图集',
        'numberOfItems'   => count($item_list_elements),
        'itemListElement' => $item_list_elements,
    );
}

$seo_args = array(
    'canonical' => $canonical,
    'type'      => 'website',
    'image'     => $first_cover,
    'image_alt' => $first_cover_alt,
    'json_ld'   => $collection_schema,
);
if ($page_not_found) {
    $seo_args['robots'] = 'noindex,follow';
} else {
    // 第 1 页有 next、末页有 prev，中间页两者都有。
    $page_links = list_pagination_links($page, $total_pages);
    if ($page_links['prev'] !== '') {
        $seo_args['prev_url'] = seo_absolute_url($page_links['prev']);
    }
    if ($page_links['next'] !== '') {
        $seo_args['next_url'] = seo_absolute_url($page_links['next']);
    }
}

// ==== 分页页码窗口：与 js/list.js 完全一致 ====
$page_links = array();
if ($total_pages <= 11) {
    for ($i = 1; $i <= $total_pages; $i++) {
        $page_links[] = $i;
    }
} else {
    $end_size = 1;
    $mid_size = 1;
    for ($i = 1; $i <= $end_size; $i++) {
        $page_links[] = $i;
    }
    $left_window = max(1, $page - $mid_size);
    $right_window = min($total_pages, $page + $mid_size);
    if ($left_window > $end_size + 1) {
        $page_links[] = '...';
    }
    for ($i = $left_window; $i <= $right_window; $i++) {
        $page_links[] = $i;
    }
    if ($right_window < $total_pages - $end_size) {
        $page_links[] = '...';
    }
    for ($i = $total_pages - $end_size + 1; $i <= $total_pages; $i++) {
        $page_links[] = $i;
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<?php include __DIR__ . '/inc/site-meta.php'; ?>
</head>

<body data-site-base="<?php echo e(site_base_path()); ?>">

<?php include __DIR__ . '/inc/site-header.php'; ?>

<main class="container">

    <h1 class="screen-reader-text">
        <?php echo $page > 1 ? '全部图集 · 第 ' . (int) $page . ' 页' : '全部图集'; ?>
    </h1>

    <!-- 页码提示（共 N 篇 · 第 x/y 页） -->
    <div class="page-hint" id="pageHint">共 <?php echo (int) $total; ?> 篇 · 第 <?php echo (int) $page; ?>/<?php echo (int) $total_pages; ?> 页</div>

    <!-- 图集卡片网格（首屏真实内容，JS 可重新渲染） -->
    <div class="album-grid" id="albumGrid" data-page="<?php echo (int) $page; ?>" data-total-pages="<?php echo (int) $total_pages; ?>">
        <?php if (!$posts): ?>
        <div class="empty-list"><?php echo $page_not_found ? '这一页不存在，请返回图集列表。' : '暂无图集'; ?></div>
        <?php else: ?>
        <?php foreach ($posts as $post): ?>
        <a href="<?php echo e(post_url($post['id'])); ?>" class="album-card">
            <div class="album-cover">
                <?php if ($post['cover'] !== ''): ?>
                <img src="<?php echo e($post['cover']); ?>" alt="<?php echo e($post['title']); ?>" loading="lazy">
                <?php else: ?>
                <i class="iconfont icon-image"></i>
                <?php endif; ?>
            </div>
            <div class="album-info">
                <?php /* <h3 class="album-title"><?php echo e($post['title']); ?></h3> */ ?>
                <div class="album-meta">
                    <span><?php echo e($post['date']); ?></span>
                    <span class="count"><?php echo (int) $post['img_count']; ?> 张</span>
                </div>
            </div>
        </a>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- 分页器 -->
    <nav class="pagination" id="pagination">
        <?php if ($total_pages > 1): ?>
            <?php if ($page > 1): ?>
        <a href="<?php echo e(list_url($page - 1)); ?>" data-page="<?php echo (int) ($page - 1); ?>" class="prev">‹ 上一页</a>
            <?php else: ?>
        <span class="prev disabled">‹ 上一页</span>
            <?php endif; ?>

            <?php foreach ($page_links as $link): ?>
                <?php if ($link === '...'): ?>
        <span class="dots">…</span>
                <?php elseif ((int) $link === $page): ?>
        <span class="current"><?php echo (int) $link; ?></span>
                <?php else: ?>
        <a href="<?php echo e(list_url($link)); ?>" data-page="<?php echo (int) $link; ?>"><?php echo (int) $link; ?></a>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($page < $total_pages): ?>
        <a href="<?php echo e(list_url($page + 1)); ?>" data-page="<?php echo (int) ($page + 1); ?>" class="next">下一页 ›</a>
            <?php else: ?>
        <span class="next disabled">下一页 ›</span>
            <?php endif; ?>
        <?php endif; ?>
    </nav>

</main>

<?php include __DIR__ . '/inc/site-footer.php'; ?>

<!-- ========== 回到顶部 ========== -->
<?php include __DIR__ . '/inc/back-to-top.php'; ?>

<!-- ========== JS 引入 ========== -->
<script src="<?php echo e(asset_url('js/script.js')); ?>" defer></script>
<script src="<?php echo e(asset_url('js/api.js')); ?>" defer></script>
<script src="<?php echo e(asset_url('js/list.js')); ?>" defer></script>

</body>
</html>
