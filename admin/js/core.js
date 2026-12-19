/**
 * 后台公共脚本 core.js
 *
 * 注：原名为 admin-common.js，为避免被浏览器广告拦截器误伤路径片段
 * （ad 子串）而改名为 core.js。旧文件已删除。
 *
 * 1. 移动端 sidebar 开合（汉堡按钮 / 遮罩 / 点击外部）
 * 2. 为所有 AJAX 请求自动附加 CSRF token（jQuery 不存在时用 fetch 包装）
 */
(function () {
    'use strict';

    /* ========== 1. 移动端菜单 ========== */
    function initSidebar() {
        var toggle = document.getElementById('menuToggle');
        var sidebar = document.querySelector('.admin-sidebar');
        var backdrop = document.getElementById('sidebarBackdrop');
        if (!toggle || !sidebar || !backdrop) return;

        function openSidebar() {
            sidebar.classList.add('open');
            toggle.classList.add('active');
            backdrop.classList.add('show');
        }
        function closeSidebar() {
            sidebar.classList.remove('open');
            toggle.classList.remove('active');
            backdrop.classList.remove('show');
        }

        toggle.addEventListener('click', function (e) {
            e.stopPropagation();
            sidebar.classList.contains('open') ? closeSidebar() : openSidebar();
        });
        backdrop.addEventListener('click', closeSidebar);

        document.addEventListener('click', function (e) {
            if (sidebar.classList.contains('open') &&
                !sidebar.contains(e.target) &&
                !toggle.contains(e.target)) {
                closeSidebar();
            }
        });
    }

    /* ========== 2. 通用小交互 ========== */
    function initMisc() {
        // 统一的删除/危险操作确认：按钮上加 data-confirm="提示语"，
        // 不再在 HTML 中写 onclick，符合 CSP 与关注点分离。
        document.addEventListener('click', function (e) {
            var trigger = e.target.closest('[data-confirm]');
            if (!trigger) return;
            var message = trigger.getAttribute('data-confirm') || '确定执行此操作？';
            if (!window.confirm(message)) {
                e.preventDefault();
                e.stopPropagation();
            }
        });

        // 带 data-select-on-focus 的输入框首次聚焦时全选
        document.addEventListener('focusin', function (e) {
            if (e.target.matches && e.target.matches('[data-select-on-focus]')) {
                e.target.select();
            }
        });

        // Codestar 原版 switcher：点击 / 空格回车切换，同步 hidden value
        document.addEventListener('click', function (e) {
            var sw = e.target.closest('.csf--switcher');
            if (!sw) return;
            toggleCsfSwitch(sw);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key !== ' ' && e.key !== 'Enter') return;
            var sw = e.target.closest('.csf--switcher');
            if (!sw) return;
            e.preventDefault();
            toggleCsfSwitch(sw);
        });

        function toggleCsfSwitch(sw) {
            // 兼容两种结构：Codestar 原版 hidden + 新 checkbox
            var input = sw.querySelector('input[type="hidden"]');
            if (!input) input = sw.querySelector('input[type="checkbox"]');
            var active = sw.classList.toggle('csf--active');
            sw.setAttribute('aria-checked', active ? 'true' : 'false');
            if (input) {
                if (input.type === 'hidden') {
                    input.value = active ? '1' : '0';
                } else {
                    input.checked = active;
                }
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }

            var wrap = sw.closest('.csf-field-switcher');
            var label = wrap ? wrap.querySelector('.csf--label') : null;
            if (label) {
                var stateText = active
                    ? sw.getAttribute('data-label-on')
                    : sw.getAttribute('data-label-off');
                if (stateText) label.textContent = stateText;
            }

            // 列表中的开关：切换后立即提交所在表单
            if (sw.getAttribute('data-submit-on-change') === '1') {
                var form = sw.closest('form');
                if (form) form.submit();
            }
        }
    }

    /* ========== 3. CSRF：fetch 自动带 token ========== */
    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    // 包装原生 fetch：同源 POST 自动补 X-CSRF-Token
    if (window.fetch) {
        var originalFetch = window.fetch;
        window.fetch = function (input, init) {
            init = init || {};
            var method = (init.method || 'GET').toUpperCase();
            if (method !== 'GET' && method !== 'HEAD') {
                var headers = new Headers(init.headers || {});
                if (!headers.has('X-CSRF-Token')) {
                    headers.set('X-CSRF-Token', csrfToken());
                }
                init.headers = headers;
            }
            return originalFetch.call(this, input, init);
        };
    }

    // 兜底：XMLHttpRequest 自动带 token（老代码若用 XHR）
    var originalOpen = XMLHttpRequest.prototype.open;
    var originalSend = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.open = function (method) {
        this.__meituMethod = (method || 'GET').toUpperCase();
        return originalOpen.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function () {
        if (this.__meituMethod && this.__meituMethod !== 'GET' && this.__meituMethod !== 'HEAD') {
            try { this.setRequestHeader('X-CSRF-Token', csrfToken()); } catch (e) {}
        }
        return originalSend.apply(this, arguments);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initSidebar();
            initMisc();
        });
    } else {
        initSidebar();
        initMisc();
    }
})();
