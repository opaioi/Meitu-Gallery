<?php
/**
 * 美图库 —— 首页
 *
 * 职责：
 *   1. PHP 输出完整 SEO 信息与首屏图片（搜索引擎不执行 JS 也能抓取）；
 *   2. JS 只负责广告、通知、灯箱和布局切换，不再清空重绘首屏；
 *   3. 所有 SQL 集中在 api/index.php 同款查询中，首屏限制数量。
 */

require_once __DIR__ . '/func/db.php';
require_once __DIR__ . '/func/functions.php';
require_once __DIR__ . '/func/seo.php';

maintenance_guard();

// 首屏直接输出全部图片；保持 loading="lazy" 让视口外图片延迟加载。
// 灯箱从这里就能拿到完整图集，不再需要额外的 JS 追加入口。
$home_limit = 50;
$home_post = db_fetch(
    "SELECT p.id, p.post_title,
            (SELECT COUNT(*) FROM meitu_images i WHERE i.post_id = p.id) AS image_count
     FROM meitu_posts p
     WHERE p.post_status = 1
     ORDER BY p.post_date DESC, p.id DESC LIMIT 1"
);

$home_images = array();
if ($home_post) {
    $home_rows = db_query(
        "SELECT img_url AS url, img_title AS title, img_alt AS alt
         FROM meitu_images WHERE post_id = ?
         ORDER BY img_sort ASC, id ASC LIMIT " . (int) $home_limit,
        array((int) $home_post['id'])
    );
    foreach ($home_rows as $row) {
        $home_images[] = array(
            'url'   => media_url($row['url']),
            'title' => (string) $row['title'],
            'alt'   => $row['alt'] !== '' ? $row['alt'] : ($row['title'] !== '' ? $row['title'] : $home_post['post_title']),
        );
    }
}

$site_title       = get_seo_title();
$site_description = get_seo_description();
if ($site_description === '') {
    $site_description = my_option('seo_description', '每天分享精选美图！');
}
$site_keywords    = get_seo_keywords();
$meta_title       = $site_title;
// 首页描述突出“最新图片”，与 /list 的图集导航描述区分。
$home_description = $site_description;
if (!empty($home_post)) {
    $home_description = '最新图集：' . $home_post['post_title'] . '，首屏精选 '
        . count($home_images) . ' 张图片，完整图集共 ' . (int) $home_post['image_count'] . ' 张。'
        . $home_description;
} else {
    $home_description = '浏览最新发布的精选美图与高清图片。' . $home_description;
}
$meta_desc        = seo_excerpt_text($home_description, 155);
$meta_keys        = $site_keywords;
$canonical        = seo_absolute_url('/');
$first_image      = isset($home_images[0]['url']) ? $home_images[0]['url'] : '';

// WebSite + Organization：不虚构 logo、评分或社交账号。
$website_schema = array(
    '@context' => 'https://schema.org',
    '@type'    => 'WebSite',
    'name'     => $site_title,
    'url'      => $canonical,
    'description' => $meta_desc,
    'inLanguage'  => 'zh-CN',
);
$org_schema = array(
    '@context' => 'https://schema.org',
    '@type'    => 'Organization',
    'name'     => $site_title,
    'url'      => $canonical,
);
if ($first_image !== '') {
    $org_schema['logo'] = seo_absolute_url('/image/favicon.png');
}

$seo_args = array(
    'canonical' => $canonical,
    'type'      => 'website',
    'image'     => $first_image,
    'image_alt' => isset($home_images[0]['alt']) ? $home_images[0]['alt'] : $site_title,
    'json_ld'   => array($website_schema, $org_schema),
);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<?php include __DIR__ . '/inc/site-meta.php'; ?>
</head>

<body data-site-base="<?php echo e(site_base_path()); ?>">

    <?php include __DIR__ . '/inc/site-header.php'; ?>

    <!-- ========== 最近更新通知 ========== -->
    <!-- 日期由 JS 渲染（API 返回），这里只放占位符 -->
    <div class="notice-bar">
        <span>最近更新</span>
        <span id="latestNotice">加载中...</span>
    </div>

    <!-- ========== 顶部横幅广告 ========== -->
    <!-- 由 JS 渲染，PHP 只管包裹容器 -->
    <div class="ad-container" id="bannerAds">
        <!-- JS 动态插入广告 HTML -->
    </div>
    <div class="ad-content-divider"></div>

    <!-- ========== 移动端布局切换 ========== -->
    <div class="layout-toggle-bar">
        <button class="layout-toggle-btn" id="layoutToggle">
            <span class="toggle-label">单栏模式</span>
        </button>
    </div>

    <!-- ========== 瀑布流（首屏由 PHP 直出，利于 SEO 与首屏速度） ========== -->
    <h1 class="screen-reader-text"><?php echo e($site_title); ?> · 最新精选美图</h1>
    <div class="waterfall-container" id="waterfall" data-post-id="<?php echo (int) ($home_post['id'] ?? 0); ?>">
        <?php if (empty($home_images)): ?>
        <div class="no-images-notice">
            <h3 class="notice-title">暂无图片</h3>
            <p class="notice-description">
                请先<?php if (!empty($_SESSION['admin_user_id'])): ?><a href="<?php echo e(site_url() . '/admin/'); ?>">进入仪表盘</a><?php else: ?><a href="<?php echo e(site_url() . '/admin/login.php'); ?>">登录后台</a><?php endif; ?>发布内容。
            </p>
        </div>
        <?php else: ?>
            <?php foreach ($home_images as $i => $image): ?>
            <div class="waterfall-item" data-index="<?php echo (int) $i; ?>" data-full="<?php echo e($image['url']); ?>">
                <a href="<?php echo e(post_url($home_post['id'])); ?>"
                   class="waterfall-link"
                   title="查看完整图集：<?php echo e($home_post['post_title']); ?>">
                    <img src="<?php echo e($image['url']); ?>"
                         alt="<?php echo e($image['alt']); ?>"
                         <?php echo $i < 4 ? 'loading="eager" fetchpriority="high"' : 'loading="lazy"'; ?>>
                </a>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- ========== 页脚 ========== -->
    <?php include __DIR__ . '/inc/site-footer.php'; ?>

    <!-- ========== 回到顶部 ========== -->
    <?php include __DIR__ . '/inc/back-to-top.php'; ?>

    <!-- ========== 灯箱 DOM（固定结构，JS 控制显隐） ========== -->
    <div class="lightbox-overlay" id="lightbox">
        <div class="lightbox-card">
            <!-- 工具栏：上一页 / 播放 / 下一页 | 全屏 / 关闭 -->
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

            <!-- 图片区域 -->
            <div class="lightbox-body">
                <div class="lightbox-image-area">
                    <div class="lightbox-loading" id="lightboxLoading"></div>
                    <img id="lightboxImg" src="" alt="">

                    <!-- 左侧悬浮箭头 -->
                    <div class="lightbox-hover-arrow left" id="hoverLeft">
                        <div class="arrow-btn">
                            <i class="iconfont icon-chevron-left"></i>
                        </div>
                    </div>
                    <!-- 右侧悬浮箭头 -->
                    <div class="lightbox-hover-arrow right" id="hoverRight">
                        <div class="arrow-btn">
                            <i class="iconfont icon-chevronright"></i>
                        </div>
                    </div>
                </div>

                <!-- 页脚：页码 -->
                <div class="lightbox-footer">
                    <span class="lightbox-page-info" id="pageInfo"></span>
                </div>
            </div>
        </div>
    </div>

    <!-- ========== JS 引入（按依赖顺序） ========== -->
    <!-- 全局工具函数：toggleFullscreen / backToTop -->
    <script src="<?php echo e(asset_url('js/script.js')); ?>" defer></script>
    <!-- API 封装 -->
    <script src="<?php echo e(asset_url('js/api.js')); ?>" defer></script>
    <!-- 灯箱组件 -->
    <script src="<?php echo e(asset_url('js/lightbox.js')); ?>" defer></script>
    <!-- 首页业务逻辑 -->
    <script src="<?php echo e(asset_url('js/index.js')); ?>" defer></script>

</body>
</html>
