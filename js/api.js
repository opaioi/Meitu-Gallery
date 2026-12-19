/**
 * API 请求封装
 * —— 统一 fetch 调用 + 错误处理
 *
 * 用法：
 *   api.get('api/index.php').then(function(res) { ... });
 */
(function(global) {
    'use strict';

    var api = {
        /**
         * 站点安装子目录（由前台 body[data-site-base] 注入）。
         * 根目录部署为空字符串，子目录部署形如 /50tu。
         */
        base: (document.body && document.body.getAttribute('data-site-base')) || '',

        /**
         * 把站内路径转换为带安装子目录的根相对路径（幂等）。
         * 外部 http(s) 与协议相对地址原样返回。
         */
        url: function(path) {
            path = String(path || '');
            if (/^https?:\/\//i.test(path) || path.indexOf('//') === 0) {
                return path;
            }
            if (path.charAt(0) !== '/') {
                path = '/' + path.replace(/^\.?\//, '');
            }
            if (this.base && (path === this.base || path.indexOf(this.base + '/') === 0)) {
                return path;
            }
            return this.base + path;
        },

        /**
         * GET 请求
         * @param {string} url 接口地址（相对站点根，例如 api/index.php）
         * @param {object} params 查询参数（可选）
         * @returns {Promise} resolve 业务 data，reject Error
         */
        get: function(url, params) {
            url = this.url(url);
            if (params) {
                var qs = Object.keys(params)
                    .filter(function(k) { return params[k] !== undefined && params[k] !== null && params[k] !== ''; })
                    .map(function(k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); })
                    .join('&');
                if (qs) url += (url.indexOf('?') >= 0 ? '&' : '?') + qs;
            }

            // 后台启用“仅本站页面调用”时，用于标识本站 JS 请求。
            // 同源请求不会触发 CORS 预检；跨站网页无法读取本接口响应。
            return fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'X-MT-API': '1' }
            })
                .then(function(res) {
                    return res.json().catch(function() { return {}; }).then(function(json) {
                        if (!res.ok || !json.success) {
                            throw new Error(json.message || ('请求失败 (' + res.status + ')'));
                        }
                        return json.data;
                    });
                });
        }
    };

    global.api = api;

})(window);
