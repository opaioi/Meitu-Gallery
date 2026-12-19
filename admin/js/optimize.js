/* ============================================================
   admin/optimize.js — 系统优化页前端逻辑
   扫描用 fetch JSON，清理用普通表单 POST
   optKeys 与 HTML id 必须一致（连字符，如 orphan-files）
   ============================================================ */

(function () {
    'use strict';

    var confirmMsg = {
        'tmp':            '确定清理 tmp 临时文件？',
        'drafts':         '确定清理空草稿？',
        'orphan-files':   '确定清理孤儿磁盘文件？这会永久删除磁盘上的文件',
        'orphan-records': '确定清理失效图片记录？',
        'db':             '确定执行 VACUUM？执行过程中请不要关闭页面'
    };

    // key 必须和 HTML id 后缀完全一致（连字符，不是下划线）
    var optKeys = ['tmp', 'drafts', 'orphan-files', 'orphan-records', 'db'];

    optKeys.forEach(function (key) {
        var scanBtn = document.getElementById('scan-' + key);
        var cleanBtn = document.getElementById('clean-' + key);
        if (scanBtn) scanBtn.addEventListener('click', function () { doScan(key); });
        if (cleanBtn) cleanBtn.addEventListener('click', function () { doClean(key); });
    });

    function doScan(item) {
        var loader    = document.getElementById('loader-' + item);
        var afterScan = document.getElementById('after-' + item);
        var result    = document.getElementById('result-' + item);
        var cleanBtn  = document.getElementById('clean-' + item);
        if (!loader || !afterScan || !result) return;

        loader.classList.add('show');
        afterScan.classList.remove('show');
        result.classList.remove('show');
        result.classList.remove('is-empty');

        var fd = new FormData();
        fd.append('action', 'scan_' + item);

        fetch('', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) {
                return r.text().then(function (txt) {
                    try { return JSON.parse(txt); }
                    catch (e) { throw new Error('非 JSON 响应'); }
                });
            })
            .then(function (d) {
                loader.classList.remove('show');

                var hasData = false;
                result.querySelectorAll('[data-field]').forEach(function (el) {
                    var field = el.getAttribute('data-field');
                    if (d[field] !== undefined) {
                        var val = d[field];
                        el.textContent = val;
                        if (parseInt(val, 10) > 0) hasData = true;
                    }
                });

                result.classList.add('show');
                afterScan.classList.add('show');

                if (hasData) {
                    result.classList.remove('is-empty');
                    if (cleanBtn) {
                        cleanBtn.disabled = false;
                        cleanBtn.innerHTML = '<i class="iconfont icon-trash"></i> 清理';
                    }
                } else {
                    result.classList.add('is-empty');
                    if (cleanBtn) {
                        cleanBtn.disabled = true;
                        cleanBtn.innerHTML = '<i class="iconfont icon-success"></i> 已清理干净';
                    }
                }
            })
            .catch(function (err) {
                loader.classList.remove('show');
                showAlert({ title: '扫描失败', msg: err.message || err, okText: '知道了' });
            });
    }

    function doClean(item) {
        showConfirm({
            title: '确定执行？',
            msg: confirmMsg[item],
            okText: '确认清理',
            cancelText: '取消',
            okType: 'danger',
            emoji: '⚠️',
            onOk: function(){
                var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
                var form = document.createElement('form');
                form.method = 'POST';
                form.action = '';
                form.innerHTML = '<input type="hidden" name="_token" value="' + token + '">'
                    + '<input type="hidden" name="action" value="clean_' + item + '">';

                if (item === 'tmp') {
                    var sel = document.querySelector('#opt-tmp .cutoff-select');
                    form.innerHTML += '<input type="hidden" name="cutoff" value="' + (sel ? sel.value : '0') + '">';
                }

                document.body.appendChild(form);
                form.submit();
            }
        });
    }
})();
