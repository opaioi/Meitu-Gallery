/**
 * 灯箱组件（Lightbox）
 * —— 首页和详情页共用
 * —— 独立模块，不依赖任何框架
 *
 * 用法：
 *   var lb = new Lightbox({
 *     container: document.getElementById('lightbox'),
 *     itemsSelector: '.waterfall-item',   // 选择器或元素数组
 *     items: [{ url: '...' }, ...],        // 或直接传数组
 *     // 以下是可选项：
 *     imageAttr: 'data-full',              // 大图 URL 在属性名（itemsSelector 模式下生效）
 *   });
 *   lb.open(0);
 */
(function(global) {
    'use strict';

    function Lightbox(opts) {
        if (!opts) throw new Error('Lightbox 缺少配置');

        this.container   = opts.container || document.getElementById('lightbox');
        this.imageAttr   = opts.imageAttr || 'data-full';
        this.items       = opts.items || [];    // [{ url, title, alt }]
        this.hoverLeft   = document.getElementById('hoverLeft');
        this.hoverRight  = document.getElementById('hoverRight');
        this.btnPrev     = document.getElementById('btnPrev');
        this.btnNext     = document.getElementById('btnNext');
        this.btnAuto     = document.getElementById('btnAutoplay');
        this.btnClose    = document.getElementById('btnClose');
        this.playIcon    = document.getElementById('playIcon');
        this.pauseIcon   = document.getElementById('pauseIcon');
        this.lightboxImg = document.getElementById('lightboxImg');
        this.pageInfo    = document.getElementById('pageInfo');
        this.loading     = document.getElementById('lightboxLoading');

        this.idx          = 0;
        this.autoplayTimer = null;
        this.isPlaying    = false;

        if (!this.container) return;
        this._bind();
    }

    /**
     * 绑定事件（只绑定一次）
     */
    Lightbox.prototype._bind = function() {
        var self = this;

        // 点击遮罩关闭
        this.container.addEventListener('click', function(e) {
            if (e.target === self.container) self.close();
        });

        // 工具栏按钮
        if (this.btnClose) this.btnClose.addEventListener('click', function(e) { e.stopPropagation(); self.close(); });
        if (this.btnPrev)  this.btnPrev.addEventListener('click',  function(e) { e.stopPropagation(); self.prev(); });
        if (this.btnNext)  this.btnNext.addEventListener('click',  function(e) { e.stopPropagation(); self.next(); });
        if (this.hoverLeft)  this.hoverLeft.addEventListener('click',  function(e) { e.stopPropagation(); self.prev(); });
        if (this.hoverRight) this.hoverRight.addEventListener('click', function(e) { e.stopPropagation(); self.next(); });
        if (this.btnAuto)  this.btnAuto.addEventListener('click',  function(e) { e.stopPropagation(); self.toggleAutoplay(); });

        // 键盘
        document.addEventListener('keydown', function(e) {
            if (!self.container.classList.contains('active')) return;
            switch (e.key) {
                case 'ArrowLeft': self.prev(); break;
                case 'ArrowRight': self.next(); break;
                case 'Escape': self.close(); break;
            }
        });
    };

    /**
     * 设置图片数据
     */
    Lightbox.prototype.setItems = function(items) {
        this.items = items || [];
    };

    /**
     * 打开灯箱，定位到第 index 张
     */
    Lightbox.prototype.open = function(index) {
        if (!this.items || this.items.length === 0) return;
        this.idx = Math.max(0, Math.min(index, this.items.length - 1));
        this.container.classList.add('active');
        document.body.style.overflow = 'hidden';
        this.show();
    };

    Lightbox.prototype.close = function() {
        this.container.classList.remove('active');
        document.body.style.overflow = '';
        this.stopAutoplay();
    };

    Lightbox.prototype.prev = function() {
        if (!this.items.length) return;
        this.idx = (this.idx - 1 + this.items.length) % this.items.length;
        this.show();
    };

    Lightbox.prototype.next = function() {
        if (!this.items.length) return;
        this.idx = (this.idx + 1) % this.items.length;
        this.show();
    };

    /**
     * 显示当前图片（带 loading 效果）
     */
    Lightbox.prototype.show = function() {
        var item = this.items[this.idx];
        if (!item) return;
        var url = item.url || item[this.imageAttr] || '';
        if (!url) return;

        var self = this;
        if (this.loading) this.loading.style.display = '';
        this.lightboxImg.style.opacity = '0';

        var tmp = new Image();
        tmp.onload = function() {
            self.lightboxImg.src = url;
            self.lightboxImg.style.opacity = '1';
            if (self.loading) self.loading.style.display = 'none';
            self._updatePageInfo();
        };
        tmp.onerror = function() {
            self.lightboxImg.src = url;
            self.lightboxImg.style.opacity = '1';
            if (self.loading) self.loading.style.display = 'none';
            self._updatePageInfo();
        };
        tmp.src = url;
    };

    Lightbox.prototype._updatePageInfo = function() {
        if (!this.pageInfo) return;
        this.pageInfo.textContent = (this.idx + 1) + ' / ' + this.items.length;
    };

    // ==== 自动播放 ====
    Lightbox.prototype.toggleAutoplay = function() {
        this.isPlaying ? this.stopAutoplay() : this.startAutoplay();
    };

    Lightbox.prototype.startAutoplay = function() {
        this.isPlaying = true;
        if (this.btnAuto) this.btnAuto.classList.add('playing');
        if (this.playIcon)  this.playIcon.hidden = true;
        if (this.pauseIcon) this.pauseIcon.hidden = false;
        var self = this;
        this.autoplayTimer = setInterval(function() { self.next(); }, 3000);
    };

    Lightbox.prototype.stopAutoplay = function() {
        this.isPlaying = false;
        if (this.btnAuto) this.btnAuto.classList.remove('playing');
        if (this.playIcon)  this.playIcon.hidden = false;
        if (this.pauseIcon) this.pauseIcon.hidden = true;
        if (this.autoplayTimer) {
            clearInterval(this.autoplayTimer);
            this.autoplayTimer = null;
        }
    };

    global.Lightbox = Lightbox;

})(window);
