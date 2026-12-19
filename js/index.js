/**
 * 首页渐进增强逻辑。
 *
 * 首屏图片由 PHP 直出，本文件不会在 API 返回后清空重绘，因此不会闪烁、
 * 重复卡片或让无 JS 的搜索引擎看不到内容。
 *
 * JS 只增强：通知日期、广告、分批加载、完整灯箱数据、移动布局切换。
 */
(function() {
    'use strict';

    var PAGE_SIZE = 20;

    var waterfallEl = document.getElementById('waterfall');
    var noticeEl    = document.getElementById('latestNotice');
    var bannerAdsEl = document.getElementById('bannerAds');
    var loadMoreEl  = document.getElementById('homeLoadMore');

    if (!waterfallEl) return;

    var siteBase = (document.body && document.body.getAttribute('data-site-base')) || '';
    var postId = parseInt(waterfallEl.getAttribute('data-post-id'), 10) || 0;
    var allImages = [];
    var renderedCount = 0;
    var lightbox = null;
    var loading = false;
    var insertAds = [];

    // 先以首屏 DOM 建立可点击数据，API 失败时仍能打开首屏灯箱。
    renderedCount = waterfallEl.querySelectorAll('.waterfall-item[data-full]').length;
    allImages = imagesFromDom();
    lightbox = createLightbox(allImages);
    initLayoutToggle();

    // 一次请求获取完整图集和广告；失败不影响首屏与“查看完整图集”链接。
    api.get('api/index.php').then(function(data) {
        renderNotice(data.latest_date);
        renderBannerAds(data.banner_ads || []);

        if (data.images && data.images.length) {
            allImages = data.images.map(normalizeImage);
        }
        syncIndexes();
        insertAds = data.insert_ads || [];
        renderWaterfallAds();
        updateLoadMoreButton();
    }).catch(function(err) {
        console.error('首页增强数据加载失败:', err);
        if (loadMoreEl) loadMoreEl.hidden = true;
    });

    if (loadMoreEl) {
        loadMoreEl.addEventListener('click', loadMore);
    }

    /** 每次追加一批图片；索引始终对应 allImages，供灯箱准确切换。 */
    function loadMore() {
        if (loading || renderedCount >= allImages.length) return;
        loading = true;
        loadMoreEl.disabled = true;
        loadMoreEl.textContent = '加载中…';

        // 让按钮有机会显示加载状态；数据已在本地，无需再请求一次 API。
        window.setTimeout(function() {
            var end = Math.min(renderedCount + PAGE_SIZE, allImages.length);
            var fragment = document.createDocumentFragment();

            for (var i = renderedCount; i < end; i++) {
                fragment.appendChild(createImageItem(allImages[i], i));
            }
            waterfallEl.appendChild(fragment);
            renderedCount = end;

            syncIndexes();
            renderWaterfallAds();
            lightbox.setItems(allImages);
            loading = false;
            updateLoadMoreButton();
        }, 0);
    }

    /** 有剩余图片时显示按钮；全部追加后隐藏，保留“查看完整图集”。 */
    function updateLoadMoreButton() {
        if (!loadMoreEl) return;
        var remaining = allImages.length - renderedCount;
        loadMoreEl.hidden = remaining <= 0;
        loadMoreEl.disabled = false;
        loadMoreEl.textContent = remaining > 0 ? '加载更多（剩余 ' + remaining + ' 张）' : '加载更多图片';
    }

    /** 创建一个瀑布流图片项，链接保留无 JS 时的详情入口。 */
    function createImageItem(image, index) {
        var item = document.createElement('div');
        item.className = 'waterfall-item';
        item.setAttribute('data-index', String(index));
        item.setAttribute('data-full', image.url);

        var link = document.createElement('a');
        link.className = 'waterfall-link';
        link.href = postId ? siteBase + '/detail/' + postId : image.url;
        link.title = '查看完整图集';

        var img = document.createElement('img');
        img.src = image.url;
        img.alt = image.alt || image.title || '';
        img.loading = 'lazy';

        link.appendChild(img);
        item.appendChild(link);
        return item;
    }

    /** 首屏卡片没有 data-index 时按 DOM 顺序补齐，并同步灯箱数据。 */
    function syncIndexes() {
        var items = waterfallEl.querySelectorAll('.waterfall-item[data-full]:not(.waterfall-ad)');
        for (var i = 0; i < items.length; i++) {
            items[i].setAttribute('data-index', String(i));
        }
        renderedCount = items.length;
        if (lightbox) lightbox.setItems(allImages);
    }

    /** 更新“最近更新”日期。 */
    function renderNotice(dateStr) {
        if (!dateStr || !noticeEl) return;
        noticeEl.textContent = dateStr;
    }

    /** 渲染顶部横幅广告；使用 DOM API，避免拼接 HTML 造成属性注入。 */
    function renderBannerAds(ads) {
        if (!bannerAdsEl) return;
        bannerAdsEl.innerHTML = '';

        ads.forEach(function(ad) {
            var href = safeLink(ad.ad_url);
            var src = safeImage(ad.ad_img);
            if (!href || !src) return;

            var box = document.createElement('div');
            box.className = 'ad-banner';

            var link = document.createElement('a');
            link.className = 'ad-link';
            link.href = href;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';

            var img = document.createElement('img');
            img.src = src;
            img.alt = '广告';
            img.loading = 'lazy';

            var badge = document.createElement('span');
            badge.className = 'ad-badge';
            badge.textContent = 'AD';

            link.appendChild(img);
            link.appendChild(badge);
            box.appendChild(link);
            bannerAdsEl.appendChild(box);
        });
    }

    /** 每 10 张普通图片后插入一个广告；已存在的广告不重复插入。 */
    function renderWaterfallAds() {
        if (!insertAds.length) return;

        var images = waterfallEl.querySelectorAll('.waterfall-item[data-full]:not(.waterfall-ad)');
        for (var i = 0; i < images.length; i++) {
            var position = i + 1;
            if (position % 10 !== 0) continue;
            if (images[i].nextElementSibling && images[i].nextElementSibling.classList.contains('waterfall-ad')) continue;

            var ad = insertAds[(Math.floor(position / 10) - 1) % insertAds.length];
            var href = safeLink(ad.ad_url);
            var src = safeImage(ad.ad_img);
            if (!href || !src) continue;

            var box = document.createElement('div');
            box.className = 'waterfall-item waterfall-ad';

            var link = document.createElement('a');
            link.className = 'waterfall-ad-link';
            link.href = href;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';

            var img = document.createElement('img');
            img.src = src;
            img.alt = '广告';
            img.loading = 'lazy';

            var badge = document.createElement('span');
            badge.className = 'ad-badge';
            badge.textContent = 'AD';

            link.appendChild(img);
            link.appendChild(badge);
            box.appendChild(link);
            waterfallEl.insertBefore(box, images[i].nextSibling);
        }
    }

    /** 灯箱只创建一次，后续通过 setItems 更新完整图集。 */
    function createLightbox(images) {
        var lb = new Lightbox({
            container: document.getElementById('lightbox'),
            items: images
        });

        waterfallEl.addEventListener('click', function(e) {
            var item = e.target.closest('.waterfall-item');
            if (!item || item.classList.contains('waterfall-ad')) return;

            e.preventDefault();
            var index = parseInt(item.getAttribute('data-index'), 10) || 0;
            lb.open(index);
        });
        return lb;
    }

    /** API 不可用时，从首屏 DOM 构造灯箱数据。 */
    function imagesFromDom() {
        var images = [];
        var items = waterfallEl.querySelectorAll('.waterfall-item[data-full]');
        items.forEach(function(item) {
            var img = item.querySelector('img');
            images.push(normalizeImage({
                url: item.getAttribute('data-full'),
                alt: img ? img.getAttribute('alt') || '' : '',
                title: img ? img.getAttribute('alt') || '' : ''
            }));
        });
        return images;
    }

    /** 统一 API 与 DOM 两种来源的字段。 */
    function normalizeImage(image) {
        image = image || {};
        var url = safeImage(image.url);
        return {
            url: url,
            alt: image.alt || image.title || '',
            title: image.title || image.alt || ''
        };
    }

    /** 移动端单栏 / 双栏切换。 */
    function initLayoutToggle() {
        var toggle = document.getElementById('layoutToggle');
        if (!toggle) return;

        var isSingleCol = false;
        toggle.addEventListener('click', function() {
            isSingleCol = !isSingleCol;
            var label = toggle.querySelector('.toggle-label');
            waterfallEl.classList.toggle('single-col', isSingleCol);
            if (label) label.textContent = isSingleCol ? '双栏模式' : '单栏模式';
        });
    }

    /** 广告链接仅允许 HTTP(S)、站内根相对地址和相对地址。 */
    function safeLink(value) {
        var url = String(value || '').trim();
        if (!url || /^(javascript|data|vbscript):/i.test(url)) return '';
        return api.url(url);
    }

    /** 图片地址允许 HTTP(S)、协议相对地址和站内相对路径。 */
    function safeImage(value) {
        var url = String(value || '').trim();
        if (!url || /^(javascript|data|vbscript):/i.test(url)) return '';
        return api.url(url);
    }

})();
