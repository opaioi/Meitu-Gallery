<?php
/**
 * 美图库 —— 图集详情页
 *
 * 职责：
 *   1. PHP 首屏输出标题、图片瀑布流、上下篇及文章 SEO 数据
 *   2. js/detail.js 随后通过 api/detail.php 刷新同一容器并初始化灯箱
 *   3. 对外统一链接 /detail/ID；同时兼容 detail.php?post=ID 与 ?id=ID（301）
 */

require_once __DIR__ . '/func/db.php';
require_once __DIR__ . '/func/functions.php';
require_once __DIR__ . '/func/seo.php';

maintenance_guard();

// 路由参数：
// - 新地址 /detail/2 由 Nginx/Apache rewrite 成 detail.php?route_id=2；
// - 旧地址 detail.php?post=2 / ?id=2 保留兼容并 301 到新地址。
// 优先信任原始路径，防止 ?route_id=999 覆盖 rewrite 写入的内部参数。
$request_path = current_route_path();
$route_id = 0;
if (preg_match('#^/detail/([1-9][0-9]*)$#', $request_path, $route_match)) {
    $route_id = (int) $route_match[1];
} elseif ($request_path === '/detail.php' && isset($_GET['route_id'])) {
    // 仅直接请求 detail.php（含 CLI 模拟）时接受内部参数；规范路由的
    // 其他路径即使带 ?route_id=... 也不能覆盖路径中的 ID。
    $route_id = is_scalar($_GET['route_id']) ? (int) $_GET['route_id'] : 0;
}
$raw_post_param = array_key_exists('post', $_GET) ? $_GET['post'] : (isset($_GET['id']) ? $_GET['id'] : null);
$legacy_id = is_scalar($raw_post_param) ? (int) $raw_post_param : 0;

if ($route_id <= 0 && $legacy_id > 0 && $request_path === '/detail.php') {
    header('Location: ' . post_url($legacy_id), true, 301);
    exit;
}

$post_id = $route_id > 0 ? $route_id : $legacy_id;
$post = null;
$images = array();
$prev_post = null;
$next_post = null;
$not_found_message = '图集不存在或已删除';

if ($post_id > 0) {
    $post = db_fetch(
        "SELECT id, post_title, post_date FROM meitu_posts WHERE id = ? AND post_status = 1",
        array($post_id)
    );
}

if ($post) {
    $post_id = (int) $post['id'];
    $img_rows = db_query(
        "SELECT img_url AS url, img_title AS title, img_alt AS alt
         FROM meitu_images
         WHERE post_id = ?
         ORDER BY img_sort ASC, id ASC",
        array($post_id)
    );
    foreach ($img_rows as $row) {
        $images[] = array(
            'url'   => media_url($row['url']),
            'title' => (string) ($row['title'] ?: ''),
            'alt'   => (string) ($row['alt'] ?: ''),
        );
    }

    // 排序与 api/detail.php、列表页完全一致：最新在前。
    $cur_date = $post['post_date'];
    $prev_post = db_fetch(
        "SELECT id, post_title FROM meitu_posts
         WHERE post_status = 1 AND (post_date > ? OR (post_date = ? AND id > ?))
         ORDER BY post_date ASC, id ASC LIMIT 1",
        array($cur_date, $cur_date, $post_id)
    );
    $next_post = db_fetch(
        "SELECT id, post_title FROM meitu_posts
         WHERE post_status = 1 AND (post_date < ? OR (post_date = ? AND id < ?))
         ORDER BY post_date DESC, id DESC LIMIT 1",
        array($cur_date, $cur_date, $post_id)
    );

    $post_title = (string) $post['post_title'];
    $post_date = substr((string) $post['post_date'], 0, 10);
    if ($post_title === '') {
        $post_title = $post_date;
    }
    $published_iso = seo_iso_date($post['post_date']);
    $canonical = seo_absolute_url(post_url($post_id));
    $cover_url = isset($images[0]) ? $images[0]['url'] : 'image/logo.png';
    $cover_alt = $post_title;
    if (isset($images[0]) && $images[0]['alt'] !== '') {
        $cover_alt = $images[0]['alt'];
    } elseif (isset($images[0]) && $images[0]['title'] !== '') {
        $cover_alt = $images[0]['title'];
    } elseif (!isset($images[0])) {
        $cover_alt = get_seo_title();
    }

    // 当前 meitu_posts 没有正文/摘要字段，因此只使用真实标题和图片描述，
    // 不把关键词堆砌伪装成文章内容。未来新增 excerpt 列时可优先读取。
    $image_descriptions = array();
    foreach ($images as $image) {
        $description = $image['alt'] !== '' ? $image['alt'] : $image['title'];
        if ($description !== '') {
            $image_descriptions[] = $description;
        }
    }
    $image_descriptions = array_values(array_unique($image_descriptions));
    $description_parts = array($post_title . '图集，共 ' . count($images) . ' 张图片。');
    if ($image_descriptions) {
        $description_parts[] = '图片包括：' . implode('、', array_slice($image_descriptions, 0, 6)) . '。';
    } else {
        $description_parts[] = '发布于 ' . $post_date . '，可在线浏览完整图集。';
    }
    $meta_desc = seo_excerpt_text(implode('', $description_parts), 155);

    $meta_title = $post_title . ' - ' . get_seo_title();
    $meta_keys = get_seo_keywords();

    // Article + 每个实际存在的 ImageObject；不虚构作者、修改时间或图片尺寸。
    $image_nodes = array();
    $image_refs = array();
    foreach ($images as $index => $image) {
        $absolute_image = seo_absolute_url($image['url']);
        if ($absolute_image === '') {
            continue;
        }
        $image_id = $canonical . '#image-' . ($index + 1);
        $image_refs[] = array('@id' => $image_id);
        $image_node = array(
            '@type'      => 'ImageObject',
            '@id'        => $image_id,
            'url'        => $absolute_image,
            'contentUrl' => $absolute_image,
        );
        $caption = $image['title'] !== '' ? $image['title'] : $image['alt'];
        if ($caption !== '') {
            $image_node['name'] = $caption;
            $image_node['caption'] = $caption;
        }
        if ($image['alt'] !== '') {
            $image_node['description'] = $image['alt'];
        }
        if ($index === 0) {
            $image_node['representativeOfPage'] = true;
        }
        $image_nodes[] = $image_node;
    }

    $article = array(
        '@type'            => 'Article',
        'headline'         => $post_title,
        'name'             => $post_title,
        'description'      => $meta_desc,
        'inLanguage'       => 'zh-CN',
        'url'              => $canonical,
        'mainEntityOfPage' => array(
            '@type' => 'WebPage',
            '@id'   => $canonical,
        ),
    );
    if ($published_iso !== '') {
        $article['datePublished'] = $published_iso;
    }
    if ($image_refs) {
        $article['image'] = $image_refs;
    }

    // 面包屑：首页 → 全部图集 → 当前文章。
    $breadcrumb = array(
        '@type'           => 'BreadcrumbList',
        'itemListElement' => array(
            array(
                '@type'    => 'ListItem',
                'position' => 1,
                'name'     => '首页',
                'item'     => seo_absolute_url('/'),
            ),
            array(
                '@type'    => 'ListItem',
                'position' => 2,
                'name'     => '全部图集',
                'item'     => seo_absolute_url(list_url()),
            ),
            array(
                '@type'    => 'ListItem',
                'position' => 3,
                'name'     => $post_title,
                'item'     => $canonical,
            ),
        ),
    );

    $structured_data = array_merge(array($article, $breadcrumb), $image_nodes);
    $seo_args = array(
        'canonical'       => $canonical,
        'type'            => 'article',
        'image'           => $cover_url,
        'image_alt'       => $cover_alt,
        'published_time'  => $published_iso,
        'json_ld'         => $structured_data,
    );
} else {
    // 图集不存在：直接复用统一 404 模板（含 noindex + canonical，且样式与 Nginx 层一致）
    http_response_code(404);
    require __DIR__ . '/404.php'; // 内部会 exit
    // 下面这行永远走不到；保留是为了防止未来 404.php 不再 exit 导致 PHP 告警
    exit;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<?php include __DIR__ . '/inc/site-meta.php'; ?>
</head>

<body data-site-base="<?php echo e(site_base_path()); ?>" data-post-id="<?php echo (int) $post_id; ?>">

<?php include __DIR__ . '/inc/site-header.php'; ?>

<main class="container">

    <!-- ========== 标题区 ========== -->
    <section class="detail-header" id="detailHeader">
        <?php if ($post): ?>
        <h1><?php echo e($post_title); ?></h1>
        <div class="meta"><?php echo e($post_date); ?> · 共 <?php echo count($images); ?> 张</div>
        <?php endif; ?>
    </section>

    <!-- ========== 瀑布流 ========== -->
    <div class="detail-waterfall" id="detailWaterfall">
        <?php if ($post && !$images): ?>
        <div class="not-found">暂无图片</div>
        <?php elseif ($post): ?>
            <?php foreach ($images as $index => $image): ?>
                <?php $display_alt = $image['alt'] !== '' ? $image['alt'] : ($image['title'] !== '' ? $image['title'] : $post_title); ?>
        <a href="<?php echo e($image['url']); ?>" class="waterfall-item" data-full="<?php echo e($image['url']); ?>" data-index="<?php echo (int) $index; ?>" title="<?php echo e($image['title']); ?>">
            <img src="<?php echo e($image['url']); ?>" alt="<?php echo e($display_alt); ?>" loading="lazy">
        </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- ========== 上一篇 / 下一篇 ========== -->
    <nav class="detail-nav" id="detailNav">
        <?php if ($post): ?>
            <?php if ($prev_post): ?>
        <a href="<?php echo e(post_url($prev_post['id'])); ?>" class="prev">
            <i class="iconfont icon-arrow-left nav-arrow"></i>
            <span class="nav-text"><span class="label">上一篇</span><span class="nav-title"><?php echo e($prev_post['post_title']); ?></span></span>
        </a>
            <?php else: ?>
        <div class="placeholder">‹ 已是第一篇</div>
            <?php endif; ?>

            <?php if ($next_post): ?>
        <a href="<?php echo e(post_url($next_post['id'])); ?>" class="next">
            <span class="nav-text"><span class="label">下一篇</span><span class="nav-title"><?php echo e($next_post['post_title']); ?></span></span>
            <i class="iconfont icon-arrow-right nav-arrow"></i>
        </a>
            <?php else: ?>
        <div class="placeholder">已是最后一篇 ›</div>
            <?php endif; ?>
        <?php endif; ?>
    </nav>

    <!-- ========== 错误提示容器 ========== -->
    <?php if (!$post): ?>
    <div class="not-found" id="notFound">
        <p><?php echo e($not_found_message); ?></p>
        <a href="<?php echo e(list_url()); ?>">← 去全部图集</a>
    </div>
    <?php else: ?>
    <div class="not-found" id="notFound" hidden></div>
    <?php endif; ?>

</main>

<!-- ========== 灯箱 DOM（和首页结构完全一致） ========== -->
<div class="lightbox-overlay" id="lightbox">
    <div class="lightbox-card">
        <div class="lightbox-toolbar">
            <button id="btnPrev" title="上一页">
                <i class="iconfont icon-chevron-left"></i>
            </button>
            <button id="btnAutoplay" title="自动播放">
                <i id="playIcon" class="iconfont icon-play"></i>
                <i id="pauseIcon" class="iconfont icon-pause" hidden></i>
            </button>
            <button id="btnNext" title="下一页">
                <i class="iconfont icon-chevronright"></i>
            </button>
            <span class="separator"></span>
            <button id="btnFullscreen" title="全屏">
                <i class="iconfont icon-fullscreen"></i>
            </button>
            <button class="btn-close" id="btnClose" title="关闭">
                <i class="iconfont icon-close"></i>
            </button>
        </div>

        <div class="lightbox-body">
            <div class="lightbox-image-area">
                <div class="lightbox-loading" id="lightboxLoading"></div>
                <img id="lightboxImg" src="" alt="">
                <div class="lightbox-hover-arrow left" id="hoverLeft">
                    <div class="arrow-btn"><i class="iconfont icon-chevron-left"></i></div>
                </div>
                <div class="lightbox-hover-arrow right" id="hoverRight">
                    <div class="arrow-btn"><i class="iconfont icon-chevronright"></i></div>
                </div>
            </div>
            <div class="lightbox-footer">
                <span class="lightbox-page-info" id="pageInfo"></span>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/inc/site-footer.php'; ?>

<!-- ========== 回到顶部 ========== -->
<?php include __DIR__ . '/inc/back-to-top.php'; ?>

<!-- ========== JS 引入 ========== -->
<script src="<?php echo e(asset_url('js/script.js')); ?>" defer></script>
<script src="<?php echo e(asset_url('js/api.js')); ?>" defer></script>
<script src="<?php echo e(asset_url('js/lightbox.js')); ?>" defer></script>
<script src="<?php echo e(asset_url('js/detail.js')); ?>" defer></script>

</body>
</html>
