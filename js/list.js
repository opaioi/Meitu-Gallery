/**
 * 列表页逻辑
 * —— fetch api/list.php，渲染卡片网格 + 无刷新分页
 */
(function() {
    'use strict';

    var gridEl     = document.getElementById('albumGrid');
    var pagerEl    = document.getElementById('pagination');
    var pageHintEl = document.getElementById('pageHint');
    var emptyEl    = document.getElementById('emptyList');

    if (!gridEl) return;

    // 初始页码以 PHP 渲染的 data-page 为准（新路由 /list/page/N 没有 ?page=）。
    var renderedPage = parseInt(gridEl.getAttribute('data-page'), 10);
    var currentPage = renderedPage || 1;
    var siteBase = (document.body && document.body.getAttribute('data-site-base')) || '';

    /** 生成与 PHP list_url() 一致的站内路径。 */
    function pageUrl(page) {
        return api.url(page > 1 ? '/list/page/' + page : '/list');
    }

    /** 生成与 PHP post_url() 一致的详情路径。 */
    function postUrl(id) {
        return api.url('/detail/' + parseInt(id, 10));
    }

    // ==== 1. 加载某一页（仅翻页时调用，首屏不重复请求） ====
    var requestSerial = 0;

    function loadPage(page) {
        // 连续快速点击时，只接受最后一次响应，避免旧响应覆盖新页码。
        var requestId = ++requestSerial;
        gridEl.setAttribute('aria-busy', 'true');

        return api.get('api/list.php', { page: page }).then(function(data) {
            if (requestId !== requestSerial) return;

            currentPage = data.page;
            gridEl.setAttribute('data-page', String(currentPage));
            gridEl.setAttribute('data-total-pages', String(data.total_pages));

            // 地址栏与内容同步；直接打开/刷新该地址时由 PHP 输出同一页。
            history.replaceState(null, '', pageUrl(currentPage));
            renderGrid(data.posts);
            renderPager(data);
            renderHint(data);
        }).catch(function(err) {
            if (requestId !== requestSerial) return;
            console.error('列表加载失败:', err);
            gridEl.innerHTML = '<div class="grid-status grid-status-error">加载失败: ' + escapeHtml(err.message) + '</div>';
        }).then(function() {
            if (requestId === requestSerial) gridEl.removeAttribute('aria-busy');
        });
    }

    // ==== 2. 渲染卡片网格 ====
    function renderGrid(posts) {
        if (!posts || posts.length === 0) {
            gridEl.innerHTML = '<div class="empty-list">暂无图集</div>';
            return;
        }

        gridEl.innerHTML = posts.map(function(p) {
            var cover = p.cover
                ? '<img src="' + escapeHtml(p.cover) + '" alt="' + escapeHtml(p.title) + '" loading="lazy">'
                : '<i class="iconfont icon-image"></i>';
            return '<a href="' + postUrl(p.id) + '" class="album-card">' +
                '<div class="album-cover">' + cover + '</div>' +
                '<div class="album-info">' +
                '<h3 class="album-title">' + escapeHtml(p.title) + '</h3>' +
                '<div class="album-meta">' +
                '<span class="count">' + p.img_count + ' 张</span>' +
                '<span>' + p.date + '</span>' +
                '</div></div></a>';
        }).join('');
    }

    // ==== 3. 渲染分页 ====
    // —— 复刻 WordPress paginate_links 风格（和 PHP 组件保持一致）
    function renderPager(data) {
        if (!pagerEl) return;
        if (data.total_pages <= 1) { pagerEl.innerHTML = ''; return; }

        var current   = data.page;
        var total     = data.total_pages;
        var midSize   = 1;  // 当前页前后各显示几页
        var endSize   = 1;  // 首尾各显示几页
        var links     = []; // 页码或 '...'
        var html      = '';

        // 生成页码窗口
        if (total <= 11) {
            for (var i = 1; i <= total; i++) links.push(i);
        } else {
            for (var i = 1; i <= endSize; i++) links.push(i);
            var leftW  = Math.max(1, current - midSize);
            var rightW = Math.min(total, current + midSize);
            if (leftW > endSize + 1) links.push('...');
            for (var j = leftW; j <= rightW; j++) links.push(j);
            if (rightW < total - endSize) links.push('...');
            for (var k = total - endSize + 1; k <= total; k++) links.push(k);
        }

        // 上一页
        if (current > 1) {
            html += '<a href="' + pageUrl(current - 1) + '" data-page="' + (current - 1) + '" class="prev">‹ 上一页</a>';
        } else {
            html += '<span class="prev disabled">‹ 上一页</span>';
        }

        // 页码
        links.forEach(function(n) {
            if (n === '...') {
                html += '<span class="dots">…</span>';
            } else if (n === current) {
                html += '<span class="current">' + n + '</span>';
            } else {
                html += '<a href="' + pageUrl(n) + '" data-page="' + n + '">' + n + '</a>';
            }
        });

        // 下一页
        if (current < total) {
            html += '<a href="' + pageUrl(current + 1) + '" data-page="' + (current + 1) + '" class="next">下一页 ›</a>';
        } else {
            html += '<span class="next disabled">下一页 ›</span>';
        }

        pagerEl.innerHTML = html;
    }

    // ==== 4. 渲染页码提示 ====
    function renderHint(data) {
        if (!pageHintEl) return;
        pageHintEl.textContent = '共 ' + data.total + ' 篇 · 第 ' + data.page + '/' + data.total_pages + ' 页';
    }

    // ==== 5. 事件委托：分页被 AJAX 重绘后无需重新绑定 ====
    if (pagerEl) {
        pagerEl.addEventListener('click', function(e) {
            var link = e.target.closest('a[data-page]');
            if (!link || !pagerEl.contains(link)) return;

            e.preventDefault();
            var page = parseInt(link.getAttribute('data-page'), 10);
            if (page && page !== currentPage) loadPage(page);
        });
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
