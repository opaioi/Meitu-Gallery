/**
 * 详情页逻辑
 * —— fetch api/detail.php，渲染瀑布流 + 上下篇导航 + 灯箱
 */
(function() {
    'use strict';

    var waterfallEl  = document.getElementById('detailWaterfall');
    var headerEl     = document.getElementById('detailHeader');
    var navEl        = document.getElementById('detailNav');
    var notFoundEl   = document.getElementById('notFound');

    if (!waterfallEl) return;

    // 新路由 /detail/2 没有查询参数；优先从 body data-post-id 读取，
    // 同时兼容旧 detail.php?post=2 / ?id=2。
    var postId = parseInt(document.body.getAttribute('data-post-id'), 10);
    if (!postId) {
        var params = new URLSearchParams(window.location.search);
        postId = parseInt(params.get('post') || params.get('id'), 10);
    }
    if (!postId) return showError('缺少图集 ID');

    // ==== 1. fetch 数据 ====
    api.get('api/detail.php', { post: postId }).then(function(data) {
        if (!data.post) return showError('图集不存在或已删除');

        renderHeader(data.post);
        renderWaterfall(data.images, data.post.title);
        renderNav(data.prev, data.next);

        if (data.images && data.images.length > 0) {
            initLightbox(data.images);
        }
    }).catch(function(err) {
        console.error('详情加载失败:', err);
        if (err.message === '图集不存在') {
            showError('图集不存在或已删除');
        } else {
            showError('加载失败: ' + err.message);
        }
    });

    // ==== 2. 渲染：顶部标题 ====
    function renderHeader(post) {
        if (!headerEl) return;
        headerEl.innerHTML =
            '<h1>' + escapeHtml(post.title) + '</h1>' +
            '<div class="meta">' + escapeHtml(post.date) + ' · 共 ' + parseInt(post.img_count, 10) + ' 张</div>';
    }

    // ==== 3. 渲染：瀑布流 ====
    function renderWaterfall(images, postTitle) {
        if (!images || images.length === 0) {
            waterfallEl.innerHTML = '<div class="not-found detail-empty">暂无图片</div>';
            return;
        }

        waterfallEl.innerHTML = images.map(function(img, i) {
            var alt = img.alt || img.title || postTitle || '';
            return '<a href="' + escapeHtml(img.url) + '" class="waterfall-item" data-full="' + escapeHtml(img.url) + '" data-index="' + i + '" title="' + escapeHtml(img.title) + '">' +
                '<img src="' + escapeHtml(img.url) + '" alt="' + escapeHtml(alt) + '" loading="lazy">' +
                '</a>';
        }).join('');
    }

    // ==== 4. 渲染：上一篇 / 下一篇导航 ====
    function renderNav(prev, next) {
        if (!navEl) return;
        var siteBase = (document.body && document.body.getAttribute('data-site-base')) || '';

        var prevHtml = prev
            ? '<a href="' + siteBase + '/detail/' + parseInt(prev.id, 10) + '" class="prev">' +
                '<i class="iconfont icon-arrow-left nav-arrow"></i>' +
                '<span class="nav-text"><span class="label">上一篇</span><span class="nav-title">' + escapeHtml(prev.title) + '</span></span>' +
                '</a>'
            : '<div class="placeholder">‹ 已是第一篇</div>';

        var nextHtml = next
            ? '<a href="' + siteBase + '/detail/' + parseInt(next.id, 10) + '" class="next">' +
                '<span class="nav-text"><span class="label">下一篇</span><span class="nav-title">' + escapeHtml(next.title) + '</span></span>' +
                '<i class="iconfont icon-arrow-right nav-arrow"></i>' +
                '</a>'
            : '<div class="placeholder">已是最后一篇 ›</div>';

        navEl.innerHTML = prevHtml + nextHtml;
    }

    // ==== 5. 初始化灯箱 ====
    function initLightbox(images) {
        var lb = new Lightbox({
            container: document.getElementById('lightbox'),
            items: images
        });

        waterfallEl.addEventListener('click', function(e) {
            var item = e.target.closest('.waterfall-item');
            if (!item) return;
            e.preventDefault();
            var idx = parseInt(item.getAttribute('data-index'), 10) || 0;
            lb.open(idx);
        });
    }

    // ==== 6. 错误页 ====
    function showError(msg) {
        waterfallEl.innerHTML = '';
        if (headerEl) headerEl.innerHTML = '';
        if (navEl) navEl.innerHTML = '';
        if (notFoundEl) {
            notFoundEl.hidden = false;
            notFoundEl.innerHTML =
                '<div class="notfound-icon"><i class="iconfont icon-close"></i></div>' +
                '<p>' + escapeHtml(msg) + '</p>' +
                '<a href="' + ((document.body && document.body.getAttribute('data-site-base')) || '') + '/list" class="notfound-link">← 去全部图集</a>';
        }
    }

    // ==== 工具 ====
    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

})();
